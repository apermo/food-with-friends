<?php

declare(strict_types=1);

namespace Apermo\FoodWithFriends\Tests\Integration;

use Apermo\FoodWithFriends\Event;
use Apermo\FoodWithFriends\Item;

/**
 * Tests for the import endpoints.
 */
class ImportTest extends RestTestCase {

	private const JSON = '{"items":[{"name":"Cheese","amount":500,"unit":"g"},{"name":"Onions <b>red</b>"}]}';

	/**
	 * Verifies the preview flags existing items and saves nothing.
	 *
	 * @return void
	 */
	public function test_preview_flags_duplicates_and_saves_nothing(): void {
		$this->create_item( $this->organizer );
		$response = $this->send( $this->organizer, 'POST', $this->path( '/preview' ), [ 'json' => self::JSON ] );
		$items    = $response->get_data()['items'];

		$this->assertSame( 200, $response->get_status() );
		$this->assertSame( [ true, false ], \array_column( $items, 'duplicate' ) );
		$this->assertSame( 'Onions red', $items[1]['name'] );
		$this->assertCount( 1, $this->items->all( $this->event_id ) );
	}

	/**
	 * Verifies the import skips existing items by default.
	 *
	 * @return void
	 */
	public function test_import_skips_duplicates(): void {
		$this->create_item( $this->organizer );
		$response = $this->send( $this->organizer, 'POST', $this->path(), [ 'json' => self::JSON ] );

		$this->assertSame( 201, $response->get_status() );
		$this->assertSame( [ 'Cheese', 'Onions red' ], $this->names() );
		$this->assertCount( 2, $response->get_data()['items'] );
	}

	/**
	 * Verifies existing items can be imported on request.
	 *
	 * @return void
	 */
	public function test_import_includes_duplicates_on_request(): void {
		$this->create_item( $this->organizer );
		$body = [
			'json'               => self::JSON,
			'include_duplicates' => true,
		];
		$this->send( $this->organizer, 'POST', $this->path(), $body );

		$this->assertSame( [ 'Cheese', 'Cheese', 'Onions red' ], $this->names() );
	}

	/**
	 * Verifies one invalid entry prevents the whole import.
	 *
	 * @return void
	 */
	public function test_partly_invalid_import_saves_nothing(): void {
		$body = [ 'json' => '{"items":[{"name":"Cheese"},{"amount":1}]}' ];

		$this->assertSame( 400, $this->send( $this->organizer, 'POST', $this->path(), $body )->get_status() );
		$this->assertSame( 400, $this->send( $this->organizer, 'POST', $this->path( '/preview' ), $body )->get_status() );
		$this->assertSame( 400, $this->send( $this->organizer, 'POST', $this->path(), [ 'json' => [ 1 ] ] )->get_status() );
		$this->assertSame( [], $this->names() );
	}

	/**
	 * Verifies nothing is left behind if an item cannot be saved.
	 *
	 * @return void
	 */
	public function test_failed_import_is_rolled_back(): void {
		add_filter(
			'wp_insert_post_empty_content',
			static fn ( bool $is_empty, array $post ): bool => $is_empty || $post['post_title'] === 'Onions red',
			10,
			2,
		);

		$this->assertSame( 500, $this->send( $this->organizer, 'POST', $this->path(), [ 'json' => self::JSON ] )->get_status() );
		$this->assertSame( [], $this->names() );
	}

	/**
	 * Verifies only the organizer can import.
	 *
	 * @return void
	 */
	public function test_import_is_protected(): void {
		$body = [ 'json' => self::JSON ];

		foreach ( [ '', '/preview' ] as $suffix ) {
			$this->assertSame( 403, $this->send( $this->guest, 'POST', $this->path( $suffix ), $body )->get_status() );
			$this->assertSame( 401, $this->send( 0, 'POST', $this->path( $suffix ), $body )->get_status() );
		}
		$this->assertSame( [], $this->names() );
	}

	/**
	 * Verifies only the organizer gets the prompt, with the number of people and the format.
	 *
	 * @return void
	 */
	public function test_prompt_describes_event(): void {
		update_post_meta( $this->event_id, Event::META_PEOPLE, 4 );
		$path = "/events/{$this->event_id}/items";

		$prompt = $this->send( $this->organizer, 'GET', $path )->get_data()['event']['import_prompt'];
		$this->assertStringContainsString( get_the_title( $this->event_id ), $prompt );
		$this->assertStringContainsString( '4 people', $prompt );
		$this->assertStringContainsString( '"items"', $prompt );

		$this->assertArrayNotHasKey( 'import_prompt', $this->send( $this->guest, 'GET', $path )->get_data()['event'] );
	}

	/**
	 * Returns the import path.
	 *
	 * @param string $suffix Path suffix.
	 *
	 * @return string
	 */
	private function path( string $suffix = '' ): string {
		return "/events/{$this->event_id}/import$suffix";
	}

	/**
	 * Returns the names of all items.
	 *
	 * @return array<int, string>
	 */
	private function names(): array {
		return \array_map( static fn ( Item $item ): string => $item->data->name, $this->items->all( $this->event_id ) );
	}
}
