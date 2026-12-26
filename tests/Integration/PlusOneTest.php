<?php

declare(strict_types=1);

namespace Apermo\FoodWithFriends\Tests\Integration;

use Apermo\FoodWithFriends\Event;
use Apermo\FoodWithFriends\Settings;

/**
 * Tests for guests who make requests for a second person.
 */
class PlusOneTest extends RestTestCase {

	/**
	 * Verifies a guest adds, renames and removes their plus one.
	 *
	 * @return void
	 */
	public function test_guest_manages_plus_one(): void {
		$path = "/events/{$this->event_id}/plus-one";

		$this->assertNull( $this->event_state( $this->guest )['plus_one'] );

		$added = $this->send( $this->guest, 'PUT', $path, [ 'name' => ' Ben ' ] );
		$this->assertSame( 200, $added->get_status() );
		$this->assertSame( [ 'name' => 'Ben' ], $added->get_data()['event']['plus_one'] );

		$renamed = $this->send( $this->guest, 'PUT', $path, [ 'name' => 'Clara' ] );
		$this->assertSame( [ 'name' => 'Clara' ], $renamed->get_data()['event']['plus_one'] );

		$removed = $this->send( $this->guest, 'DELETE', $path );
		$this->assertSame( 200, $removed->get_status() );
		$this->assertNull( $removed->get_data()['event']['plus_one'] );
	}

	/**
	 * Verifies the name is optional.
	 *
	 * @return void
	 */
	public function test_plus_one_without_name(): void {
		$response = $this->send( $this->guest, 'PUT', "/events/{$this->event_id}/plus-one" );

		$this->assertSame( [ 'name' => '' ], $response->get_data()['event']['plus_one'] );
	}

	/**
	 * Verifies special characters in the name survive the database.
	 *
	 * @return void
	 */
	public function test_name_is_stored_as_entered(): void {
		$name     = 'Zoë "Z" O\'Neil \\ & <3';
		$response = $this->send( $this->guest, 'PUT', "/events/{$this->event_id}/plus-one", [ 'name' => $name ] );

		$this->assertSame( $name, $response->get_data()['event']['plus_one']['name'] );
	}

	/**
	 * Verifies unusable names are rejected and keep the previous one.
	 *
	 * @return void
	 */
	public function test_unusable_names_are_rejected(): void {
		$path = "/events/{$this->event_id}/plus-one";
		$this->send( $this->guest, 'PUT', $path, [ 'name' => 'Ben' ] );

		foreach ( [ \str_repeat( 'a', 101 ), [ 'Ben' ], 5 ] as $name ) {
			$this->assertSame( 400, $this->send( $this->guest, 'PUT', $path, [ 'name' => $name ] )->get_status() );
		}
		$this->assertSame( [ 'name' => 'Ben' ], $this->event_state( $this->guest )['plus_one'] );
	}

	/**
	 * Verifies a guest requests items for themselves, their plus one or both, independently of each other.
	 *
	 * @return void
	 */
	public function test_requests_for_guest_and_plus_one_are_independent(): void {
		$item_id = $this->create_item( $this->organizer );
		$path    = "/items/$item_id/want";
		$this->add_plus_one( $this->guest, 'Ben' );

		$item = $this->send( $this->guest, 'PUT', $path, [ 'plus_one' => true ] )->get_data()['items'][0];
		$this->assertFalse( $item['i_want'] );
		$this->assertTrue( $item['my_plus_one_wants'] );
		$this->assertSame( [], $item['wants'] );
		$this->assertSame(
			[
				[
					'id'       => $this->guest,
					'name'     => get_userdata( $this->guest )->display_name,
					'plus_one' => 'Ben',
				],
			],
			$item['plus_one_wants'],
		);

		$item = $this->send( $this->guest, 'PUT', $path )->get_data()['items'][0];
		$this->assertTrue( $item['i_want'] );
		$this->assertTrue( $item['my_plus_one_wants'] );

		$item = $this->send( $this->guest, 'DELETE', $path, [ 'plus_one' => true ] )->get_data()['items'][0];
		$this->assertTrue( $item['i_want'] );
		$this->assertFalse( $item['my_plus_one_wants'] );

		$this->send( $this->guest, 'PUT', $path, [ 'plus_one' => true ] );
		$item = $this->send( $this->guest, 'DELETE', $path )->get_data()['items'][0];
		$this->assertFalse( $item['i_want'] );
		$this->assertTrue( $item['my_plus_one_wants'] );
	}

	/**
	 * Verifies other guests see the plus one, but not as their own.
	 *
	 * @return void
	 */
	public function test_others_see_the_plus_one(): void {
		$item_id = $this->create_item( $this->organizer );
		$this->add_plus_one( $this->guest, 'Ben' );
		$this->send( $this->guest, 'PUT', "/items/$item_id/want", [ 'plus_one' => true ] );

		$state = $this->send( $this->other_guest, 'GET', "/events/{$this->event_id}/items" )->get_data();

		$this->assertNull( $state['event']['plus_one'] );
		$this->assertSame( 'Ben', $state['items'][0]['plus_one_wants'][0]['plus_one'] );
		$this->assertFalse( $state['items'][0]['my_plus_one_wants'] );
	}

	/**
	 * Verifies logged-out visitors do not get the name of a person who has no account.
	 *
	 * @return void
	 */
	public function test_name_is_hidden_from_logged_out_visitors(): void {
		update_option( Settings::PUBLIC_VIEW, true, false );
		$item_id = $this->create_item( $this->organizer );
		$this->add_plus_one( $this->guest, 'Ben' );
		$this->send( $this->guest, 'PUT', "/items/$item_id/want", [ 'plus_one' => true ] );

		$response = $this->send( 0, 'GET', "/events/{$this->event_id}/items" );

		$this->assertSame( 200, $response->get_status() );
		$this->assertSame( '', $response->get_data()['items'][0]['plus_one_wants'][0]['plus_one'] );
		$this->assertStringNotContainsString( 'Ben', (string) wp_json_encode( $response->get_data() ) );
	}

	/**
	 * Verifies requests for a plus one need a plus one in the same event.
	 *
	 * @return void
	 */
	public function test_request_without_plus_one_is_rejected(): void {
		$item_id = $this->create_item( $this->organizer );
		$other   = self::factory()->post->create(
			[
				'post_type'   => 'food_friends_event',
				'post_author' => $this->organizer,
			],
		);
		$this->send( $this->guest, 'PUT', "/events/$other/plus-one", [ 'name' => 'Ben' ] );
		$this->add_plus_one( $this->other_guest, 'Clara' );

		$response = $this->send( $this->guest, 'PUT', "/items/$item_id/want", [ 'plus_one' => true ] );

		$this->assertSame( 409, $response->get_status() );
		$this->assertSame( [], $this->items->find( $item_id )?->plus_one_wants );
		$this->assertSame( [], $this->items->find( $item_id )?->wants );
	}

	/**
	 * Verifies an item is added with a request for the plus one, and not added at all without a plus one.
	 *
	 * @return void
	 */
	public function test_new_item_for_plus_one(): void {
		$path = "/events/{$this->event_id}/items";
		$body = [
			'name'          => 'Tofu',
			'want'          => false,
			'want_plus_one' => true,
		];

		$this->assertSame( 409, $this->send( $this->guest, 'POST', $path, $body )->get_status() );
		$this->assertCount( 0, $this->items->all( $this->event_id ) );

		$this->add_plus_one( $this->guest, 'Ben' );
		$this->assertSame( 201, $this->send( $this->guest, 'POST', $path, $body )->get_status() );
		$item = $this->items->all( $this->event_id )[0];
		$this->assertSame( [], $item->wants );
		$this->assertSame( [ $this->guest ], $item->plus_one_wants );
	}

	/**
	 * Verifies removing the plus one removes only their requests of this event.
	 *
	 * @return void
	 */
	public function test_removing_plus_one_keeps_all_other_requests(): void {
		$item_id = $this->create_item( $this->organizer );
		$this->add_plus_one( $this->guest, 'Ben' );
		$this->add_plus_one( $this->other_guest, 'Clara' );
		foreach ( [ $this->guest, $this->other_guest ] as $user_id ) {
			$this->send( $user_id, 'PUT', "/items/$item_id/want" );
			$this->send( $user_id, 'PUT', "/items/$item_id/want", [ 'plus_one' => true ] );
		}
		$other_item = $this->items->create( 0, $this->items->find( $item_id )->data, $this->guest );
		$this->items->set_plus_one_want( $other_item, $this->guest );

		$this->send( $this->guest, 'DELETE', "/events/{$this->event_id}/plus-one" );

		$item = $this->items->find( $item_id );
		$this->assertSame( [ $this->guest, $this->other_guest ], $item?->wants );
		$this->assertSame( [ $this->other_guest ], $item?->plus_one_wants );
		$this->assertSame( [ $this->guest ], $this->items->find( $other_item )?->plus_one_wants );

		// A new plus one starts without the requests of the previous one.
		$this->add_plus_one( $this->guest, 'Dora' );
		$this->assertSame( [ $this->other_guest ], $this->items->find( $item_id )?->plus_one_wants );
	}

	/**
	 * Verifies an item cannot be edited anymore once the plus one of someone else wants it.
	 *
	 * @return void
	 */
	public function test_plus_one_of_others_locks_the_item(): void {
		$item_id = $this->create_item( $this->guest );
		$this->add_plus_one( $this->guest, 'Ben' );
		$this->send( $this->guest, 'PUT', "/items/$item_id/want", [ 'plus_one' => true ] );
		$this->assertSame( 200, $this->send( $this->guest, 'PUT', "/items/$item_id", [ 'name' => 'Gouda' ] )->get_status() );

		$this->add_plus_one( $this->other_guest, 'Clara' );
		$this->send( $this->other_guest, 'PUT', "/items/$item_id/want", [ 'plus_one' => true ] );
		$this->assertSame( 403, $this->send( $this->guest, 'DELETE', "/items/$item_id" )->get_status() );
	}

	/**
	 * Verifies a closed event accepts changes from the organizer only.
	 *
	 * @return void
	 */
	public function test_closed_event_rejects_changes(): void {
		$item_id = $this->create_item( $this->organizer );
		$this->add_plus_one( $this->guest, 'Ben' );
		Event::find( $this->event_id )?->set_closed( true );

		$path = "/events/{$this->event_id}/plus-one";
		$this->assertSame( 403, $this->send( $this->guest, 'PUT', $path, [ 'name' => 'Clara' ] )->get_status() );
		$this->assertSame( 403, $this->send( $this->guest, 'DELETE', $path )->get_status() );
		$this->assertSame( 403, $this->send( $this->guest, 'PUT', "/items/$item_id/want", [ 'plus_one' => true ] )->get_status() );
		$this->assertSame( 403, $this->send( $this->guest, 'DELETE', "/items/$item_id/want", [ 'plus_one' => true ] )->get_status() );
		$new_item = [
			'name'          => 'Tofu',
			'want_plus_one' => true,
		];
		$this->assertSame( 403, $this->send( $this->guest, 'POST', "/events/{$this->event_id}/items", $new_item )->get_status() );
		$this->assertSame( [ 'name' => 'Ben' ], $this->event_state( $this->guest )['plus_one'] );
		$this->assertSame( 200, $this->send( $this->organizer, 'PUT', $path, [ 'name' => 'Eva' ] )->get_status() );
	}

	/**
	 * Verifies the routes need access to an existing event.
	 *
	 * @return void
	 */
	public function test_routes_require_access(): void {
		update_option( Settings::PUBLIC_VIEW, true, false );
		$path = "/events/{$this->event_id}/plus-one";
		$this->assertSame( 401, $this->send( 0, 'PUT', $path )->get_status() );
		$this->assertSame( 401, $this->send( 0, 'DELETE', $path )->get_status() );
		$this->assertSame( 404, $this->send( $this->guest, 'PUT', '/events/999999/plus-one' )->get_status() );

		wp_update_post(
			[
				'ID'            => $this->event_id,
				'post_password' => 'cheese',
			],
		);
		$this->assertSame( 403, $this->send( $this->guest, 'PUT', $path )->get_status() );
	}

	/**
	 * Verifies the name and the requests are deleted together with the account.
	 *
	 * @return void
	 */
	public function test_deleted_account_removes_plus_one(): void {
		$item_id = $this->create_item( $this->organizer );
		foreach ( [ $this->guest, $this->other_guest ] as $user_id ) {
			$this->add_plus_one( $user_id, 'Ben' );
			$this->send( $user_id, 'PUT', "/items/$item_id/want", [ 'plus_one' => true ] );
		}

		is_multisite() ? remove_user_from_blog( $this->guest, get_current_blog_id() ) : wp_delete_user( $this->guest );

		$this->assertSame( [ $this->other_guest => 'Ben' ], Event::find( $this->event_id )?->plus_ones() );
		$this->assertSame( [ $this->other_guest ], $this->items->find( $item_id )?->plus_one_wants );
	}

	/**
	 * Verifies network users without a role on the site do not leave the name of their plus one behind.
	 *
	 * @return void
	 */
	public function test_deleted_network_user_removes_plus_one_on_all_sites(): void {
		if ( ! is_multisite() ) {
			$this->markTestSkipped( 'Requires multisite.' );
		}

		$item_id = $this->create_item( $this->organizer );
		remove_user_from_blog( $this->guest, get_current_blog_id() );
		$this->add_plus_one( $this->guest, 'Ben' );
		$this->send( $this->guest, 'PUT', "/items/$item_id/want", [ 'plus_one' => true ] );
		$this->assertSame( [ $this->guest => 'Ben' ], Event::find( $this->event_id )?->plus_ones() );

		$site_id = self::factory()->blog->create();
		$event_site = get_current_blog_id();
		switch_to_blog( $site_id );
		wpmu_delete_user( $this->guest );
		restore_current_blog();

		$this->assertSame( $event_site, get_current_blog_id() );
		$this->assertSame( [], Event::find( $this->event_id )?->plus_ones() );
		$this->assertSame( [], $this->items->find( $item_id )?->plus_one_wants );
	}

	/**
	 * Verifies a request that arrived while the plus one was removed is hidden and not passed on to the next one.
	 *
	 * @return void
	 */
	public function test_late_request_does_not_belong_to_the_next_plus_one(): void {
		$item_id = $this->create_item( $this->organizer );
		$this->items->set_plus_one_want( $item_id, $this->guest );

		$state = $this->send( $this->guest, 'GET', "/events/{$this->event_id}/items" )->get_data();
		$this->assertSame( [], $state['items'][0]['plus_one_wants'] );
		$this->assertFalse( $state['items'][0]['my_plus_one_wants'] );

		// Nobody sees the request, so it must not lock the item either.
		$own_item = $this->create_item( $this->other_guest );
		$this->items->set_plus_one_want( $own_item, $this->guest );
		$this->assertSame( 200, $this->send( $this->other_guest, 'DELETE', "/items/$own_item" )->get_status() );

		$this->add_plus_one( $this->guest, 'Ben' );
		$this->assertSame( [], $this->items->find( $item_id )?->plus_one_wants );

		// A new name is still the same person.
		$this->items->set_plus_one_want( $item_id, $this->guest );
		$this->add_plus_one( $this->guest, 'Benjamin' );
		$this->assertSame( [ $this->guest ], $this->items->find( $item_id )?->plus_one_wants );
	}

	/**
	 * Verifies requests saved by version 0.1.0 still belong to the account holder only.
	 *
	 * @return void
	 */
	public function test_existing_requests_keep_their_meaning(): void {
		$item_id = $this->create_item( $this->organizer );
		update_post_meta( $item_id, '_food_friends_want_' . $this->guest, '1' );
		$this->add_plus_one( $this->guest, 'Ben' );

		$item = $this->items->find( $item_id );

		$this->assertSame( [ $this->guest ], $item?->wants );
		$this->assertSame( [], $item?->plus_one_wants );
	}

	/**
	 * Adds a plus one to the event.
	 *
	 * @param int    $user_id User ID.
	 * @param string $name    Name of the plus one.
	 *
	 * @return void
	 */
	private function add_plus_one( int $user_id, string $name ): void {
		$this->send( $user_id, 'PUT', "/events/{$this->event_id}/plus-one", [ 'name' => $name ] );
	}

	/**
	 * Returns the event as a user sees it.
	 *
	 * @param int $user_id User ID.
	 *
	 * @return array<string, mixed>
	 */
	private function event_state( int $user_id ): array {
		return $this->send( $user_id, 'GET', "/events/{$this->event_id}/items" )->get_data()['event'];
	}
}
