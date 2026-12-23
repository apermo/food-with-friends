<?php

declare(strict_types=1);

namespace Apermo\FoodWithFriends\Tests\Integration;

/**
 * Tests for the REST API.
 */
class RestControllerTest extends RestTestCase {

	/**
	 * Verifies guests read items with responses and totals.
	 *
	 * @return void
	 */
	public function test_guest_reads_items(): void {
		$item_id = $this->create_item( $this->organizer );
		$this->items->set_want( $item_id, $this->guest );
		$this->items->set_bring( $item_id, $this->other_guest, 200.0 );

		$response = $this->send( $this->guest, 'GET', "/events/{$this->event_id}/items" );
		$item     = $response->get_data()['items'][0];

		$this->assertSame( 200, $response->get_status() );
		$this->assertSame( 'Cheese', $item['name'] );
		$this->assertSame( 800.0, $item['amount'] );
		$this->assertSame( 600.0, $item['missing'] );
		$this->assertFalse( $item['covered'] );
		$this->assertSame( [ $this->guest ], \array_column( $item['wants'], 'id' ) );
		$this->assertSame( get_userdata( $this->other_guest )->display_name, $item['brings'][0]['name'] );
		$this->assertSame( 200.0, $item['brings'][0]['amount'] );
		$this->assertSame( 200.0, $item['brings'][0]['share'] );
		$this->assertTrue( $item['i_want'] );
		$this->assertFalse( $item['i_bring'] );
		$this->assertFalse( $item['can_edit'] );
	}

	/**
	 * Verifies the response only contains the public name of users.
	 *
	 * @return void
	 */
	public function test_no_private_user_data_is_exposed(): void {
		$item_id = $this->create_item( $this->organizer );
		$this->items->set_want( $item_id, $this->other_guest );
		$data = $this->send( $this->guest, 'GET', "/events/{$this->event_id}/items" )->get_data();

		$this->assertSame( [ 'id', 'name' ], \array_keys( $data['items'][0]['wants'][0] ) );
	}

	/**
	 * Verifies logged-out visitors have no access to any route.
	 *
	 * @return void
	 */
	public function test_logged_out_visitors_are_rejected(): void {
		$item_id = $this->create_item( $this->organizer );
		$routes  = [
			[ 'GET', "/events/{$this->event_id}/items" ],
			[ 'POST', "/events/{$this->event_id}/items" ],
			[ 'PUT', "/items/{$item_id}" ],
			[ 'DELETE', "/items/{$item_id}" ],
			[ 'PUT', "/items/{$item_id}/want" ],
			[ 'DELETE', "/items/{$item_id}/want" ],
			[ 'PUT', "/items/{$item_id}/bring" ],
			[ 'DELETE', "/items/{$item_id}/bring" ],
		];

		foreach ( $routes as [ $method, $path ] ) {
			$this->assertSame( 401, $this->send( 0, $method, $path, [ 'name' => 'A' ] )->get_status(), "$method $path" );
		}
		$this->assertCount( 1, $this->items->all( $this->event_id ) );
	}

	/**
	 * Verifies unpublished events are only accessible to the organizer.
	 *
	 * @return void
	 */
	public function test_unpublished_events_are_hidden_from_guests(): void {
		wp_update_post(
			[
				'ID'          => $this->event_id,
				'post_status' => 'draft',
			],
		);
		$path = "/events/{$this->event_id}/items";

		$this->assertSame( 403, $this->send( $this->guest, 'GET', $path )->get_status() );
		$this->assertSame( 200, $this->send( $this->organizer, 'GET', $path )->get_status() );
	}

	/**
	 * Verifies unknown events and items and other posts are not found.
	 *
	 * @return void
	 */
	public function test_unknown_ids_are_not_found(): void {
		$post_id = self::factory()->post->create();

		$this->assertSame( 404, $this->send( $this->guest, 'GET', "/events/{$post_id}/items" )->get_status() );
		$this->assertSame( 404, $this->send( $this->guest, 'PUT', "/items/{$post_id}/want" )->get_status() );
		$this->assertSame( 404, $this->send( $this->guest, 'PUT', '/items/0/want' )->get_status() );
	}

	/**
	 * Verifies a guest requests an item and pledges it in one step.
	 *
	 * @return void
	 */
	public function test_guest_requests_and_pledges_in_one_step(): void {
		$response = $this->send(
			$this->guest,
			'POST',
			"/events/{$this->event_id}/items",
			[
				'name'  => 'Shrimps',
				'want'  => true,
				'bring' => true,
			],
		);
		$item     = $this->items->all( $this->event_id )[0];

		$this->assertSame( 201, $response->get_status() );
		$this->assertSame( 'Shrimps', $response->get_data()['items'][0]['name'] );
		$this->assertSame( $this->guest, $item->author_id );
		$this->assertSame( [ $this->guest ], $item->wants );
		$this->assertSame( [ $this->guest => null ], $item->brings );
	}

	/**
	 * Verifies an item can be added without a response.
	 *
	 * @return void
	 */
	public function test_item_is_added_without_response(): void {
		$this->send( $this->organizer, 'POST', "/events/{$this->event_id}/items", [ 'name' => 'Potatoes' ] );
		$item = $this->items->all( $this->event_id )[0];

		$this->assertSame( [], $item->wants );
		$this->assertSame( [], $item->brings );
	}

	/**
	 * Verifies invalid input is rejected and stores nothing.
	 *
	 * @return void
	 */
	public function test_invalid_input_is_rejected(): void {
		$path    = "/events/{$this->event_id}/items";
		$item_id = $this->create_item( $this->guest );

		$this->assertSame( 400, $this->send( $this->guest, 'POST', $path, [ 'name' => '' ] )->get_status() );
		$this->assertSame( 400, $this->send( $this->guest, 'PUT', "/items/$item_id", [ 'name' => '' ] )->get_status() );
		$this->assertSame( 400, $this->send( $this->guest, 'PUT', "/items/$item_id/bring", [ 'amount' => 0 ] )->get_status() );

		$this->assertCount( 1, $this->items->all( $this->event_id ) );
		$this->assertSame( [], $this->items->find( $item_id )?->brings );
	}

	/**
	 * Verifies loosely typed flags are understood and unusable ones are rejected.
	 *
	 * @return void
	 */
	public function test_flags_are_validated(): void {
		$path = "/events/{$this->event_id}/items";
		$body = [
			'name' => 'Shrimps',
			'want' => 'true',
		];

		$this->assertSame( 201, $this->send( $this->guest, 'POST', $path, $body )->get_status() );
		$this->assertSame( [ $this->guest ], $this->items->all( $this->event_id )[0]->wants );

		$body['want'] = 'maybe';
		$this->assertSame( 400, $this->send( $this->guest, 'POST', $path, $body )->get_status() );
		$this->assertCount( 1, $this->items->all( $this->event_id ) );
	}

	/**
	 * Verifies IDs in the body cannot replace the ones in the URL.
	 *
	 * @return void
	 */
	public function test_ids_are_only_read_from_url(): void {
		$own_id     = $this->create_item( $this->guest );
		$foreign_id = $this->create_item( $this->other_guest );

		$response = $this->send(
			$this->guest,
			'PUT',
			"/items/$own_id",
			[
				'item_id' => $foreign_id,
				'name'    => 'Changed',
			],
		);
		$this->assertSame( 200, $response->get_status() );
		$this->assertSame( 'Changed', $this->items->find( $own_id )?->data->name );
		$this->assertSame( 'Cheese', $this->items->find( $foreign_id )?->data->name );

		$this->assertSame( 403, $this->send( $this->guest, 'DELETE', "/items/$foreign_id", [ 'item_id' => $own_id ] )->get_status() );
		$this->assertNotNull( $this->items->find( $own_id ) );
	}

	/**
	 * Verifies a response always belongs to the current user, whatever the request claims.
	 *
	 * @return void
	 */
	public function test_user_only_changes_own_responses(): void {
		$item_id = $this->create_item( $this->organizer );
		$this->items->set_want( $item_id, $this->other_guest );
		$this->items->set_bring( $item_id, $this->other_guest, 100.0 );
		$fake = [
			'user_id' => $this->other_guest,
			'user'    => $this->other_guest,
			'amount'  => 300,
		];

		$this->assertSame( 200, $this->send( $this->guest, 'PUT', "/items/$item_id/want", $fake )->get_status() );
		$this->assertSame( 200, $this->send( $this->guest, 'PUT', "/items/$item_id/bring", $fake )->get_status() );
		$item = $this->items->find( $item_id );
		$this->assertEqualsCanonicalizing( [ $this->guest, $this->other_guest ], $item?->wants );
		$this->assertSame( 100.0, $item?->brings[ $this->other_guest ] );
		$this->assertSame( 300.0, $item?->brings[ $this->guest ] );

		$this->send( $this->organizer, 'DELETE', "/items/$item_id/want", $fake );
		$this->send( $this->guest, 'DELETE', "/items/$item_id/want", $fake );
		$this->send( $this->guest, 'DELETE', "/items/$item_id/bring", $fake );
		$item = $this->items->find( $item_id );
		$this->assertSame( [ $this->other_guest ], $item?->wants );
		$this->assertSame( [ $this->other_guest => 100.0 ], $item?->brings );
	}

	/**
	 * Verifies a guest edits and deletes an own item only until someone else responds.
	 *
	 * @return void
	 */
	public function test_guest_edits_own_item_until_others_respond(): void {
		$item_id = $this->create_item( $this->guest );
		$this->items->set_want( $item_id, $this->guest );

		$this->assertSame( 200, $this->send( $this->guest, 'PUT', "/items/$item_id", [ 'name' => 'Gouda' ] )->get_status() );
		$this->assertSame( 'Gouda', $this->items->find( $item_id )?->data->name );

		$this->items->set_bring( $item_id, $this->other_guest, null );
		$this->assertSame( 403, $this->send( $this->guest, 'PUT', "/items/$item_id", [ 'name' => 'Edam' ] )->get_status() );
		$this->assertSame( 403, $this->send( $this->guest, 'DELETE', "/items/$item_id" )->get_status() );

		$this->items->remove_bring( $item_id, $this->other_guest );
		$this->assertSame( 200, $this->send( $this->guest, 'DELETE', "/items/$item_id" )->get_status() );
		$this->assertNull( $this->items->find( $item_id ) );
	}

	/**
	 * Verifies the unit cannot change while pledges refer to it.
	 *
	 * @return void
	 */
	public function test_unit_is_locked_by_pledged_amounts(): void {
		$item_id = $this->create_item( $this->organizer );
		$path    = "/items/$item_id";
		$body    = [
			'name'   => 'Cheese',
			'amount' => 0.8,
			'unit'   => 'kg',
		];

		$this->items->set_bring( $item_id, $this->guest, 200.0 );
		$this->assertSame( 400, $this->send( $this->organizer, 'PUT', $path, $body )->get_status() );
		$this->assertSame( 200, $this->send( $this->organizer, 'PUT', $path, [ 'unit' => 'g' ] + $body )->get_status() );

		$this->items->set_bring( $item_id, $this->guest, null );
		$this->assertSame( 200, $this->send( $this->organizer, 'PUT', $path, $body )->get_status() );
	}

	/**
	 * Verifies a failed update is reported and changes nothing.
	 *
	 * @return void
	 */
	public function test_failed_update_is_reported(): void {
		$item_id = $this->create_item( $this->organizer );
		$body    = [
			'name'     => 'Gouda',
			'category' => 'Changed',
		];
		add_filter( 'wp_insert_post_empty_content', '__return_true' );

		$this->assertSame( 500, $this->send( $this->organizer, 'PUT', "/items/$item_id", $body )->get_status() );
		$this->assertSame( 'Cheese', $this->items->find( $item_id )?->data->name );
		$this->assertSame( 'Dairy', $this->items->find( $item_id )?->data->category );
	}

	/**
	 * Verifies guests cannot change items of others.
	 *
	 * @return void
	 */
	public function test_guest_cannot_edit_items_of_others(): void {
		$item_id = $this->create_item( $this->other_guest );

		$this->assertSame( 403, $this->send( $this->guest, 'PUT', "/items/$item_id", [ 'name' => 'A' ] )->get_status() );
		$this->assertSame( 403, $this->send( $this->guest, 'DELETE', "/items/$item_id" )->get_status() );
		$this->assertSame( 'Cheese', $this->items->find( $item_id )?->data->name );
	}

	/**
	 * Verifies the organizer manages all items, but only of own events.
	 *
	 * @return void
	 */
	public function test_organizer_manages_all_items(): void {
		$item_id = $this->create_item( $this->guest );
		$this->items->set_want( $item_id, $this->other_guest );
		$stranger = self::factory()->user->create( [ 'role' => 'author' ] );

		$this->assertSame( 403, $this->send( $stranger, 'DELETE', "/items/$item_id" )->get_status() );
		$this->assertSame( 200, $this->send( $this->organizer, 'PUT', "/items/$item_id", [ 'name' => 'A' ] )->get_status() );
		$this->assertSame( 200, $this->send( $this->organizer, 'DELETE', "/items/$item_id" )->get_status() );
	}

	/**
	 * Verifies the access rules of the event also protect its items.
	 *
	 * @return void
	 */
	public function test_items_of_trashed_events_are_not_accessible(): void {
		$item_id = $this->create_item( $this->guest );
		wp_trash_post( $this->event_id );

		$this->assertSame( 403, $this->send( $this->guest, 'PUT', "/items/$item_id/want" )->get_status() );
		$this->assertSame( 403, $this->send( $this->guest, 'DELETE', "/items/$item_id" )->get_status() );
	}
}
