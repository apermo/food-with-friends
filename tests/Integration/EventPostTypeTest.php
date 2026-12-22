<?php

declare(strict_types=1);

namespace Apermo\FoodWithFriends\Tests\Integration;

use Apermo\FoodWithFriends\Event;
use Apermo\FoodWithFriends\EventEditor;
use Apermo\FoodWithFriends\EventPostType;
use WP_UnitTestCase;

/**
 * Tests for the event post type and its fields.
 */
class EventPostTypeTest extends WP_UnitTestCase {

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
	 * Verifies the post type has a page but stays out of core REST and search.
	 *
	 * @return void
	 */
	public function test_post_type_is_registered(): void {
		$type = get_post_type_object( EventPostType::NAME );

		$this->assertNotNull( $type );
		$this->assertTrue( $type->publicly_queryable );
		$this->assertTrue( $type->exclude_from_search );
		$this->assertFalse( $type->show_in_rest );
		$this->assertTrue( post_type_supports( EventPostType::NAME, 'comments' ) );
	}

	/**
	 * Verifies new events accept comments even if the site default is closed.
	 *
	 * @return void
	 */
	public function test_new_events_are_open_for_comments(): void {
		update_option( 'default_comment_status', 'closed', false );

		$event_id = self::factory()->post->create( [ 'post_type' => EventPostType::NAME ] );
		$post_id  = self::factory()->post->create();

		$this->assertTrue( comments_open( $event_id ) );
		$this->assertFalse( comments_open( $post_id ) );
	}

	/**
	 * Verifies the organizer can save all fields.
	 *
	 * @return void
	 */
	public function test_organizer_saves_fields(): void {
		update_option( 'timezone_string', 'Europe/Berlin', false );
		$event_id = $this->create_event_as( 'author' );
		$this->submit( $event_id );

		$event = Event::find( $event_id );

		$this->assertNotNull( $event );
		$this->assertSame( \gmmktime( 18, 0, 0, 12, 31, 2026 ), $event->date() );
		$this->assertSame( \gmmktime( 11, 0, 0, 12, 30, 2026 ), $event->closes_at() );
		$this->assertSame( 4, $event->people() );
	}

	/**
	 * Verifies a negative number of people is not turned into a positive one.
	 *
	 * @return void
	 */
	public function test_negative_people_is_clamped(): void {
		$event_id = $this->create_event_as( 'author' );
		$this->submit( $event_id, [ 'food_friends_people' => '-4' ] );

		$this->assertSame( 0, Event::find( $event_id )?->people() );
	}

	/**
	 * Verifies other users and missing nonces cannot change the fields.
	 *
	 * @return void
	 */
	public function test_fields_are_protected(): void {
		$event_id = $this->create_event_as( 'author' );
		$this->submit( $event_id, [ 'food_friends_event_nonce' => 'invalid' ] );
		$this->assertSame( 0, Event::find( $event_id )?->people() );

		wp_set_current_user( self::factory()->user->create( [ 'role' => 'author' ] ) );
		$this->submit( $event_id );
		$this->assertSame( 0, Event::find( $event_id )?->people() );
	}

	/**
	 * Verifies only events can be found.
	 *
	 * @return void
	 */
	public function test_find_ignores_other_post_types(): void {
		$this->assertNull( Event::find( self::factory()->post->create() ) );
		$this->assertNull( Event::find( 0 ) );
	}

	/**
	 * Creates an event owned by a new user, who becomes the current user.
	 *
	 * @param string $role User role.
	 *
	 * @return int
	 */
	private function create_event_as( string $role ): int {
		$user_id = self::factory()->user->create( [ 'role' => $role ] );
		wp_set_current_user( $user_id );

		return self::factory()->post->create(
			[
				'post_type'   => EventPostType::NAME,
				'post_author' => $user_id,
			],
		);
	}

	/**
	 * Submits the event form for the current user.
	 *
	 * @param int                   $event_id  Event ID.
	 * @param array<string, string> $overrides Changed fields.
	 *
	 * @return void
	 */
	private function submit( int $event_id, array $overrides = [] ): void {
		$_POST = \array_merge(
			[
				'food_friends_event_nonce' => wp_create_nonce( EventEditor::NONCE_ACTION ),
				'food_friends_date'        => '2026-12-31T19:00',
				'food_friends_closes_at'   => '2026-12-30T12:00',
				'food_friends_people'      => '4',
			],
			$overrides,
		);
		wp_update_post( [ 'ID' => $event_id ] );
	}
}
