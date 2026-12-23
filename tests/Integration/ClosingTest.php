<?php

declare(strict_types=1);

namespace Apermo\FoodWithFriends\Tests\Integration;

use Apermo\FoodWithFriends\Event;
use Apermo\FoodWithFriends\EventEditor;
use Apermo\FoodWithFriends\LocalDateTime;

/**
 * Tests for closing requests and pledges.
 */
class ClosingTest extends RestTestCase {

	/**
	 * Resets the request after each test.
	 *
	 * @return void
	 */
	public function tear_down(): void {
		$_POST = [];
		parent::tear_down();
	}

	/**
	 * Verifies an event closes exactly at its closing time.
	 *
	 * @return void
	 */
	public function test_closes_at_closing_time(): void {
		update_post_meta( $this->event_id, Event::META_CLOSES_AT, 1000 );

		$this->assertFalse( $this->event()->is_closed( 999 ) );
		$this->assertTrue( $this->event()->is_closed( 1000 ) );
		$this->assertTrue( $this->event()->is_closed( 1001 ) );
	}

	/**
	 * Verifies an event without closing time stays open.
	 *
	 * @return void
	 */
	public function test_stays_open_without_closing_time(): void {
		$this->assertFalse( $this->event()->is_closed() );
	}

	/**
	 * Verifies the organizer closes early and reopens after the closing time.
	 *
	 * @return void
	 */
	public function test_organizer_closes_and_reopens(): void {
		$path = "/events/{$this->event_id}/closed";
		update_post_meta( $this->event_id, Event::META_CLOSES_AT, \time() + 3600 );

		$response = $this->send( $this->organizer, 'PUT', $path, [ 'closed' => true ] );
		$this->assertTrue( $response->get_data()['event']['closed'] );
		$this->assertTrue( $this->event()->is_closed() );

		update_post_meta( $this->event_id, Event::META_CLOSES_AT, \time() - 3600 );
		$response = $this->send( $this->organizer, 'PUT', $path, [ 'closed' => false ] );
		$this->assertFalse( $response->get_data()['event']['closed'] );
		$this->assertFalse( $this->event()->is_closed() );
	}

	/**
	 * Verifies an event that is reopened early still closes at its closing time.
	 *
	 * @return void
	 */
	public function test_reopened_event_closes_at_closing_time(): void {
		$closes_at = \time() + 3600;
		update_post_meta( $this->event_id, Event::META_CLOSES_AT, $closes_at );
		$this->event()->set_closed( true );
		$this->event()->set_closed( false );

		$this->assertFalse( $this->event()->is_closed() );
		$this->assertTrue( $this->event()->is_closed( $closes_at ) );
	}

	/**
	 * Verifies guests cannot close or reopen, and the value has to be a boolean.
	 *
	 * @return void
	 */
	public function test_closing_is_protected(): void {
		$path = "/events/{$this->event_id}/closed";

		$this->assertSame( 403, $this->send( $this->guest, 'PUT', $path, [ 'closed' => true ] )->get_status() );
		$this->assertSame( 401, $this->send( 0, 'PUT', $path, [ 'closed' => true ] )->get_status() );
		$this->assertSame( 400, $this->send( $this->organizer, 'PUT', $path )->get_status() );
		$this->assertFalse( $this->event()->is_closed() );
	}

	/**
	 * Verifies guests can read but not change anything once closed.
	 *
	 * @return void
	 */
	public function test_guests_cannot_change_closed_events(): void {
		$item_id = $this->create_item( $this->guest );
		$this->event()->set_closed( true );
		$requests = [
			[ 'POST', "/events/{$this->event_id}/items" ],
			[ 'PUT', "/items/$item_id" ],
			[ 'DELETE', "/items/$item_id" ],
			[ 'PUT', "/items/$item_id/want" ],
			[ 'DELETE', "/items/$item_id/want" ],
			[ 'PUT', "/items/$item_id/bring" ],
			[ 'DELETE', "/items/$item_id/bring" ],
		];

		foreach ( $requests as [ $method, $path ] ) {
			$response = $this->send( $this->guest, $method, $path, [ 'name' => 'A' ] );
			$this->assertSame( 403, $response->get_status(), "$method $path" );
			$this->assertSame( 'food_friends_closed', $response->get_data()['code'], "$method $path" );
		}

		$response = $this->send( $this->guest, 'GET', "/events/{$this->event_id}/items" );
		$this->assertSame( 200, $response->get_status() );
		$this->assertFalse( $response->get_data()['event']['can_participate'] );
	}

	/**
	 * Verifies the organizer still corrects items of a closed event.
	 *
	 * @return void
	 */
	public function test_organizer_corrects_closed_event(): void {
		$item_id = $this->create_item( $this->guest );
		$this->event()->set_closed( true );

		$this->assertSame( 200, $this->send( $this->organizer, 'PUT', "/items/$item_id", [ 'name' => 'A' ] )->get_status() );
		$this->assertSame( 200, $this->send( $this->organizer, 'PUT', "/items/$item_id/bring" )->get_status() );
	}

	/**
	 * Verifies a new closing time replaces the manual state, saving the same one does not.
	 *
	 * @return void
	 */
	public function test_new_closing_time_replaces_manual_state(): void {
		$tomorrow = LocalDateTime::format( \time() + \DAY_IN_SECONDS );
		$this->submit_closing_time( $tomorrow );
		$this->event()->set_closed( true );

		$this->submit_closing_time( $tomorrow );
		$this->assertTrue( $this->event()->is_closed() );

		$this->submit_closing_time( LocalDateTime::format( \time() + 2 * \DAY_IN_SECONDS ) );
		$this->assertFalse( $this->event()->is_closed() );
	}

	/**
	 * Submits the event form as organizer.
	 *
	 * @param string $closes_at Closing time.
	 *
	 * @return void
	 */
	private function submit_closing_time( string $closes_at ): void {
		wp_set_current_user( $this->organizer );
		$_POST = [
			'food_friends_event_nonce' => wp_create_nonce( EventEditor::NONCE_ACTION . $this->event_id ),
			'food_friends_closes_at'   => $closes_at,
		];
		wp_update_post( [ 'ID' => $this->event_id ] );
	}

	/**
	 * Returns the event.
	 *
	 * @return Event
	 */
	private function event(): Event {
		$event = Event::find( $this->event_id );
		$this->assertInstanceOf( Event::class, $event );

		return $event;
	}
}
