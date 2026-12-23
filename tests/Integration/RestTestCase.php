<?php

declare(strict_types=1);

namespace Apermo\FoodWithFriends\Tests\Integration;

use Apermo\FoodWithFriends\EventPostType;
use Apermo\FoodWithFriends\ItemData;
use Apermo\FoodWithFriends\ItemRepository;
use WP_REST_Request;
use WP_REST_Response;
use WP_UnitTestCase;

/**
 * Provides an event with an organizer and guests for tests of the REST API.
 */
abstract class RestTestCase extends WP_UnitTestCase {

	/**
	 * Item repository.
	 *
	 * @var ItemRepository
	 */
	protected ItemRepository $items;

	/**
	 * User who owns the event.
	 *
	 * @var int
	 */
	protected int $organizer;

	/**
	 * User without any editing capabilities.
	 *
	 * @var int
	 */
	protected int $guest;

	/**
	 * Another user without any editing capabilities.
	 *
	 * @var int
	 */
	protected int $other_guest;

	/**
	 * Event ID.
	 *
	 * @var int
	 */
	protected int $event_id;

	/**
	 * Creates the event and its users.
	 *
	 * @return void
	 */
	public function set_up(): void {
		parent::set_up();
		$this->items       = new ItemRepository();
		$this->organizer   = self::factory()->user->create( [ 'role' => 'author' ] );
		$this->guest       = self::factory()->user->create( [ 'role' => 'subscriber' ] );
		$this->other_guest = self::factory()->user->create( [ 'role' => 'subscriber' ] );
		$this->event_id    = self::factory()->post->create(
			[
				'post_type'   => EventPostType::NAME,
				'post_author' => $this->organizer,
			],
		);
	}

	/**
	 * Sends a request as the given user.
	 *
	 * @param int                  $user_id User ID, 0 for logged out.
	 * @param string               $method  HTTP method.
	 * @param string               $path    Path below the plugin namespace.
	 * @param array<string, mixed> $body    JSON body.
	 *
	 * @return WP_REST_Response
	 */
	protected function send( int $user_id, string $method, string $path, array $body = [] ): WP_REST_Response {
		wp_set_current_user( $user_id );
		$request = new WP_REST_Request( $method, '/food-with-friends/v1' . $path );
		$request->set_header( 'Content-Type', 'application/json' );
		$request->set_body( $body === [] ? '{}' : (string) wp_json_encode( $body ) );

		return rest_do_request( $request );
	}

	/**
	 * Creates an item without going through the API.
	 *
	 * @param int        $author_id User who adds the item.
	 * @param float|null $amount    Needed amount.
	 *
	 * @return int
	 */
	protected function create_item( int $author_id, ?float $amount = 800.0 ): int {
		return $this->items->create( $this->event_id, new ItemData( 'Cheese', 'Dairy', $amount, 'g' ), $author_id );
	}
}
