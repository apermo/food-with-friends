<?php

declare(strict_types=1);

namespace Apermo\FoodWithFriends\Tests\Integration;

use Apermo\FoodWithFriends\Event;
use Apermo\FoodWithFriends\EventPage;
use Apermo\FoodWithFriends\Settings;

/**
 * Tests for the event page.
 */
class EventPageTest extends RestTestCase {

	/**
	 * Adds a description to the event.
	 *
	 * @return void
	 */
	public function set_up(): void {
		parent::set_up();
		wp_update_post(
			[
				'ID'           => $this->event_id,
				'post_content' => 'Bring your own pan.',
				// The test factory sets an excerpt, which real events do not have.
				'post_excerpt' => '',
			],
		);
	}

	/**
	 * Removes the assets.
	 *
	 * @return void
	 */
	public function tear_down(): void {
		wp_dequeue_script( EventPage::HANDLE );
		wp_deregister_script( EventPage::HANDLE );
		parent::tear_down();
	}

	/**
	 * Verifies guests see the description, the facts and the planner with its data.
	 *
	 * @return void
	 */
	public function test_guest_sees_event(): void {
		update_post_meta( $this->event_id, Event::META_PEOPLE, 4 );
		update_post_meta( $this->event_id, Event::META_DATE, \time() );
		$this->create_item( $this->organizer );
		$content = $this->visit( $this->guest );

		$this->assertStringContainsString( 'Bring your own pan.', $content );
		$this->assertStringContainsString( '4 people', $content );
		$this->assertStringContainsString( 'id="food-friends"', $content );
		$this->assertTrue( wp_script_is( EventPage::HANDLE ) );
		$this->assertStringContainsString( '"name":"Cheese"', $this->script_data() );
	}

	/**
	 * Verifies names cannot break out of the script element.
	 *
	 * @return void
	 */
	public function test_script_data_is_escaped(): void {
		wp_update_user(
			[
				'ID'           => $this->guest,
				'display_name' => '</script><b>Eve',
			],
		);
		$this->items->set_want( $this->create_item( $this->organizer ), $this->guest );
		$this->visit( $this->guest );

		$this->assertStringNotContainsString( '</script>', $this->script_data() );
	}

	/**
	 * Verifies logged-out visitors only get a login link.
	 *
	 * @return void
	 */
	public function test_visitor_sees_login_link(): void {
		$content = $this->visit( 0 );

		$this->assertStringNotContainsString( 'Bring your own pan.', $content );
		$this->assertStringNotContainsString( 'id="food-friends"', $content );
		$this->assertStringContainsString( 'wp-login.php?redirect_to=', $content );
		$this->assertFalse( wp_script_is( EventPage::HANDLE ) );
	}

	/**
	 * Verifies logged-out visitors see the event if the setting allows it.
	 *
	 * @return void
	 */
	public function test_visitor_sees_public_event(): void {
		update_option( Settings::PUBLIC_VIEW, true, false );

		$this->assertStringContainsString( 'id="food-friends"', $this->visit( 0 ) );
	}

	/**
	 * Verifies the password form replaces everything until the password is entered.
	 *
	 * @return void
	 */
	public function test_password_form_replaces_event(): void {
		wp_update_post(
			[
				'ID'            => $this->event_id,
				'post_password' => 'raclette',
			],
		);
		$content = $this->visit( $this->guest );

		$this->assertStringContainsString( 'post_password', $content );
		$this->assertStringNotContainsString( 'id="food-friends"', $content );
		$this->assertFalse( wp_script_is( EventPage::HANDLE ) );

		$this->assertStringNotContainsString( 'type="password"', $this->visit( 0 ) );
		$this->assertStringContainsString( 'id="food-friends"', $this->visit( $this->organizer ) );
	}

	/**
	 * Verifies excerpts and feeds do not reveal the description to visitors.
	 *
	 * @return void
	 */
	public function test_description_is_hidden_outside_of_page(): void {
		wp_set_current_user( 0 );
		$this->go_to( '/' );

		$this->assertStringNotContainsString( 'Bring your own pan.', get_the_excerpt( $this->event_id ) );

		$this->go_to( '/?post_type=food_friends_event&feed=rss2' );
		the_post();
		$this->assertStringNotContainsString( 'Bring your own pan.', get_the_content_feed( 'rss2' ) );
	}

	/**
	 * Verifies an excerpt requested for the event is protected, whatever the current post is.
	 *
	 * @return void
	 */
	public function test_excerpt_is_hidden_next_to_other_posts(): void {
		wp_set_current_user( 0 );
		$this->go_to( (string) get_permalink( self::factory()->post->create() ) );
		the_post();

		$this->assertStringNotContainsString( 'Bring your own pan.', get_the_excerpt( $this->event_id ) );

		wp_set_current_user( $this->guest );
		$this->assertStringContainsString( 'Bring your own pan.', get_the_excerpt( $this->event_id ) );
	}

	/**
	 * Verifies excerpts on the event page do not contain texts of the planner.
	 *
	 * @return void
	 */
	public function test_excerpt_does_not_contain_planner(): void {
		$this->visit( $this->guest );

		$this->assertSame( 'Bring your own pan.', get_the_excerpt( $this->event_id ) );
	}

	/**
	 * Verifies a closing time in the past is not announced, e.g. after reopening.
	 *
	 * @return void
	 */
	public function test_past_closing_time_is_not_shown(): void {
		$path = "/events/{$this->event_id}/items";

		update_post_meta( $this->event_id, Event::META_CLOSES_AT, \time() + 3600 );
		$this->assertNotSame( '', $this->send( $this->guest, 'GET', $path )->get_data()['event']['closes_at'] );
		update_post_meta( $this->event_id, Event::META_CLOSES_AT, \time() - 3600 );
		$this->assertSame( '', $this->send( $this->guest, 'GET', $path )->get_data()['event']['closes_at'] );
	}

	/**
	 * Verifies other content is not changed.
	 *
	 * @return void
	 */
	public function test_other_posts_are_unchanged(): void {
		wp_set_current_user( 0 );
		$post_id = self::factory()->post->create( [ 'post_content' => 'Regular post' ] );
		$this->go_to( (string) get_permalink( $post_id ) );
		the_post();

		$this->assertSame( "<p>Regular post</p>\n", get_echo( 'the_content' ) );
	}

	/**
	 * Opens the event page.
	 *
	 * @param int $user_id User ID, 0 for logged out.
	 *
	 * @return string Rendered content.
	 */
	private function visit( int $user_id ): string {
		wp_set_current_user( $user_id );
		$this->go_to( (string) get_permalink( $this->event_id ) );
		wp_enqueue_scripts();
		the_post();

		return get_echo( 'the_content' );
	}

	/**
	 * Returns the data passed to the script.
	 *
	 * @return string
	 */
	private function script_data(): string {
		return \implode( '', \array_filter( (array) wp_scripts()->get_data( EventPage::HANDLE, 'before' ) ) );
	}
}
