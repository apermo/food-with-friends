<?php

declare(strict_types=1);

namespace Apermo\FoodWithFriends\Tests\Integration;

use Apermo\FoodWithFriends\EventComments;
use Apermo\FoodWithFriends\Settings;
use PasswordHash;
use WP_Comment_Query;
use WP_Error;
use WP_Query;

/**
 * Tests for the event password, the setting for logged-out visitors and the visibility of comments.
 */
class AccessTest extends RestTestCase {

	/**
	 * Provides all combinations of setting, password and login with the expected access.
	 *
	 * @return iterable<string, array{bool, bool, bool, bool, bool}>
	 */
	public static function provide_combinations(): iterable {
		// Public view enabled, event has a password, password entered, logged in, event visible.
		yield 'members only, password none, visitor' => [ false, false, false, false, false ];
		yield 'members only, password none, guest' => [ false, false, false, true, true ];
		yield 'members only, password missing, visitor' => [ false, true, false, false, false ];
		yield 'members only, password missing, guest' => [ false, true, false, true, false ];
		yield 'members only, password entered, visitor' => [ false, true, true, false, false ];
		yield 'members only, password entered, guest' => [ false, true, true, true, true ];
		yield 'public, password none, visitor' => [ true, false, false, false, true ];
		yield 'public, password none, guest' => [ true, false, false, true, true ];
		yield 'public, password missing, visitor' => [ true, true, false, false, false ];
		yield 'public, password missing, guest' => [ true, true, false, true, false ];
		yield 'public, password entered, visitor' => [ true, true, true, false, true ];
		yield 'public, password entered, guest' => [ true, true, true, true, true ];
	}

	/**
	 * Removes the entered password.
	 *
	 * @return void
	 */
	public function tear_down(): void {
		unset( $_COOKIE[ 'wp-postpass_' . \COOKIEHASH ] );
		parent::tear_down();
	}

	/**
	 * Verifies reading, responding and commenting for every combination.
	 *
	 * @dataProvider provide_combinations
	 *
	 * @param bool $is_public    Whether logged-out visitors may view events.
	 * @param bool $has_password Whether the event has a password.
	 * @param bool $is_entered   Whether the password was entered.
	 * @param bool $logged_in Whether the user is logged in.
	 * @param bool $can_view  Whether the event is expected to be visible.
	 *
	 * @return void
	 */
	public function test_access_combinations( bool $is_public, bool $has_password, bool $is_entered, bool $logged_in, bool $can_view ): void {
		$item_id    = $this->create_item( $this->organizer );
		$comment_id = self::factory()->comment->create( [ 'comment_post_ID' => $this->event_id ] );
		$other_id   = self::factory()->comment->create( [ 'comment_post_ID' => self::factory()->post->create() ] );
		update_option( Settings::PUBLIC_VIEW, $is_public, false );
		if ( $has_password ) {
			$this->protect_event();
		}
		if ( $is_entered ) {
			$this->enter_password();
		}
		$user_id    = $logged_in ? $this->guest : 0;
		$can_change = $can_view && $logged_in;
		$denied     = $logged_in ? 403 : 401;

		$read = $this->send( $user_id, 'GET', "/events/{$this->event_id}/items" );
		$this->assertSame( $can_view ? 200 : $denied, $read->get_status() );
		$this->assertSame( $can_view, isset( $read->get_data()['items'] ) );

		$want = $this->send( $user_id, 'PUT', "/items/$item_id/want" );
		$this->assertSame( $can_change ? 200 : $denied, $want->get_status() );

		$this->assertSame( $can_change, comments_open( $this->event_id ) );
		$visible = ( new WP_Comment_Query() )->query( [ 'fields' => 'ids' ] );
		$this->assertSame( $can_change, \in_array( $comment_id, $visible, true ) );
		$this->assertContains( $other_id, $visible );
		$this->assertSame(
			$can_change ? 1 : 0,
			(int) get_comments(
				[
					'post_id' => $this->event_id,
					'count' => true,
				],
			),
		);
	}

	/**
	 * Verifies a wrong password does not open the event.
	 *
	 * @return void
	 */
	public function test_wrong_password_is_rejected(): void {
		$this->protect_event();
		$this->enter_password( 'wrong' );

		$this->assertSame( 403, $this->send( $this->guest, 'GET', "/events/{$this->event_id}/items" )->get_status() );
	}

	/**
	 * Verifies the organizer does not need the password, authors of other events do.
	 *
	 * @return void
	 */
	public function test_organizer_does_not_need_password(): void {
		$this->protect_event();
		$stranger = self::factory()->user->create( [ 'role' => 'author' ] );
		$path     = "/events/{$this->event_id}/items";

		$this->assertSame( 200, $this->send( $this->organizer, 'GET', $path )->get_status() );
		$this->assertSame( 403, $this->send( $stranger, 'GET', $path )->get_status() );
	}

	/**
	 * Verifies the password of regular posts is not affected.
	 *
	 * @return void
	 */
	public function test_other_posts_keep_their_password(): void {
		$post_id = self::factory()->post->create(
			[
				'post_author'   => $this->organizer,
				'post_password' => 'secret',
			],
		);
		wp_set_current_user( $this->organizer );

		$this->assertTrue( post_password_required( $post_id ) );
	}

	/**
	 * Verifies a missing post does not cause an error, WordPress checks it for comments of deleted posts.
	 *
	 * @return void
	 */
	public function test_password_check_accepts_missing_post(): void {
		unset( $GLOBALS['post'] );

		$this->assertFalse( post_password_required( \PHP_INT_MAX ) );
	}

	/**
	 * Verifies the number of comments is only visible with access.
	 *
	 * @return void
	 */
	public function test_comment_count_is_hidden(): void {
		self::factory()->comment->create( [ 'comment_post_ID' => $this->event_id ] );

		wp_set_current_user( 0 );
		$this->assertSame( 0, (int) get_comments_number( $this->event_id ) );
		wp_set_current_user( $this->guest );
		$this->assertSame( 1, (int) get_comments_number( $this->event_id ) );
	}

	/**
	 * Verifies a theme that limits all post queries does not make comments visible.
	 *
	 * @return void
	 */
	public function test_comments_stay_hidden_with_limited_queries(): void {
		self::factory()->comment->create( [ 'comment_post_ID' => $this->event_id ] );
		self::factory()->post->create(
			[
				'post_type' => 'food_friends_event',
				'post_date' => '2030-01-01 00:00:00',
			],
		);
		add_action( 'pre_get_posts', static fn ( WP_Query $query ) => $query->set( 'posts_per_page', 1 ) );
		wp_set_current_user( 0 );

		$this->assertSame( [], ( new WP_Comment_Query() )->query( [ 'fields' => 'ids' ] ) );
	}

	/**
	 * Verifies drafts stay hidden even if events are public.
	 *
	 * @return void
	 */
	public function test_drafts_are_never_public(): void {
		update_option( Settings::PUBLIC_VIEW, true, false );
		wp_update_post(
			[
				'ID'          => $this->event_id,
				'post_status' => 'draft',
			],
		);

		$this->assertSame( 401, $this->send( 0, 'GET', "/events/{$this->event_id}/items" )->get_status() );
	}

	/**
	 * Verifies logged-out visitors cannot submit comments even if events are public.
	 *
	 * @return void
	 */
	public function test_visitors_cannot_submit_comments(): void {
		update_option( Settings::PUBLIC_VIEW, true, false );
		wp_set_current_user( 0 );

		$result = wp_handle_comment_submission(
			[
				'comment_post_ID' => $this->event_id,
				'author'          => 'Visitor',
				'email'           => 'visitor@example.tld',
				'comment'         => 'Hello',
			],
		);

		$this->assertInstanceOf( WP_Error::class, $result );
	}

	/**
	 * Verifies comments of guests are visible at once, while spam and other posts are still moderated.
	 *
	 * @return void
	 */
	public function test_guest_comments_need_no_approval(): void {
		update_option( 'comment_moderation', '1', false );
		wp_set_current_user( $this->guest );
		$comment = [ 'comment_post_ID' => $this->event_id ];

		$this->assertSame( 1, EventComments::approve( 0, $comment ) );
		$this->assertSame( 'spam', EventComments::approve( 'spam', $comment ) );
		$this->assertSame( 0, EventComments::approve( 0, [ 'comment_post_ID' => self::factory()->post->create() ] ) );
	}

	/**
	 * Verifies comments on events are not part of the public comment feeds.
	 *
	 * @return void
	 */
	public function test_comments_are_hidden_in_feeds(): void {
		$post_id = self::factory()->post->create();
		self::factory()->comment->create( [ 'comment_post_ID' => $this->event_id ] );
		self::factory()->comment->create( [ 'comment_post_ID' => $post_id ] );
		wp_set_current_user( 0 );

		$this->go_to( '/?feed=comments-rss2' );
		$this->assertSame( [ $post_id ], \array_map( 'intval', wp_list_pluck( $GLOBALS['wp_query']->comments, 'comment_post_ID' ) ) );

		$this->go_to( "/?p={$this->event_id}&post_type=food_friends_event&feed=rss2" );
		$this->assertSame( 0, $GLOBALS['wp_query']->comment_count );
	}

	/**
	 * Verifies the setting is off by default and stored as a boolean.
	 *
	 * @return void
	 */
	public function test_setting_is_off_by_default(): void {
		delete_option( Settings::PUBLIC_VIEW );
		$this->assertFalse( Settings::is_public_view_enabled() );

		Settings::register();
		update_option( Settings::PUBLIC_VIEW, '1', false );
		$this->assertTrue( Settings::is_public_view_enabled() );
		update_option( Settings::PUBLIC_VIEW, '', false );
		$this->assertFalse( Settings::is_public_view_enabled() );
	}

	/**
	 * Verifies only administrators see the settings page.
	 *
	 * @return void
	 */
	public function test_settings_page_requires_administrator(): void {
		global $submenu;
		$parent = 'edit.php?post_type=food_friends_event';

		wp_set_current_user( self::factory()->user->create( [ 'role' => 'editor' ] ) );
		Settings::add_page();
		$this->assertEmpty( $submenu[ $parent ] ?? [] );

		wp_set_current_user( self::factory()->user->create( [ 'role' => 'administrator' ] ) );
		Settings::add_page();
		$this->assertCount( 1, $submenu[ $parent ] ?? [] );
	}

	/**
	 * Sets a password for the event.
	 *
	 * @return void
	 */
	private function protect_event(): void {
		wp_update_post(
			[
				'ID'            => $this->event_id,
				'post_password' => 'raclette',
			],
		);
	}

	/**
	 * Stores a password like the password form of WordPress does.
	 *
	 * @param string $password Entered password.
	 *
	 * @return void
	 */
	private function enter_password( string $password = 'raclette' ): void {
		require_once \ABSPATH . \WPINC . '/class-phpass.php';
		$_COOKIE[ 'wp-postpass_' . \COOKIEHASH ] = ( new PasswordHash( 8, true ) )->HashPassword( $password );
	}
}
