<?php

declare(strict_types=1);

namespace Apermo\FoodWithFriends;

use WP_Post;

/**
 * Decides what a user may do with an event. All access rules of the plugin live here.
 */
final class Access {

	/**
	 * Adds the hooks.
	 *
	 * @return void
	 */
	public static function init(): void {
		add_filter( 'post_password_required', [ self::class, 'skip_password_for_organizer' ], 10, 2 );
	}

	/**
	 * Lets the organizer open an event without entering the password they set.
	 *
	 * @param bool         $required Whether the password is required.
	 * @param WP_Post|null $post     Post, null if it does not exist.
	 *
	 * @return bool
	 */
	public static function skip_password_for_organizer( bool $required, ?WP_Post $post ): bool {
		if ( ! $required || $post === null || $post->post_type !== EventPostType::NAME ) {
			return $required;
		}

		return ! current_user_can( 'edit_post', $post->ID );
	}

	/**
	 * Checks whether a user organizes an event.
	 *
	 * @param Event $event   Event.
	 * @param int   $user_id User ID.
	 *
	 * @return bool
	 */
	public static function is_organizer( Event $event, int $user_id ): bool {
		return user_can( $user_id, 'edit_post', $event->id() );
	}

	/**
	 * Checks whether a user may see an event with its items.
	 *
	 * @param Event $event   Event.
	 * @param int   $user_id User ID, 0 for logged-out visitors.
	 *
	 * @return bool
	 */
	public static function can_view( Event $event, int $user_id ): bool {
		// The password is checked for the current visitor, WordPress stores it in a cookie.
		if ( $event->post->post_status === 'trash' || post_password_required( $event->post ) ) {
			return false;
		}

		if ( $event->post->post_status !== 'publish' ) {
			return self::is_organizer( $event, $user_id );
		}

		return $user_id > 0 || Settings::is_public_view_enabled();
	}

	/**
	 * Checks whether a user may read and write comments. This always requires an account.
	 *
	 * @param Event $event   Event.
	 * @param int   $user_id User ID, 0 for logged-out visitors.
	 *
	 * @return bool
	 */
	public static function can_comment( Event $event, int $user_id ): bool {
		return $user_id > 0 && self::can_view( $event, $user_id );
	}

	/**
	 * Checks whether a user may add items and respond to them.
	 *
	 * The organizer can still correct a closed event.
	 *
	 * @param Event $event   Event.
	 * @param int   $user_id User ID.
	 *
	 * @return bool
	 */
	public static function can_participate( Event $event, int $user_id ): bool {
		return $user_id > 0
			&& self::can_view( $event, $user_id )
			&& ( ! $event->is_closed() || self::is_organizer( $event, $user_id ) );
	}

	/**
	 * Checks whether a user may edit and delete an item.
	 *
	 * @param Event $event   Event of the item.
	 * @param Item  $item    Item.
	 * @param int   $user_id User ID.
	 *
	 * @return bool
	 */
	public static function can_edit_item( Event $event, Item $item, int $user_id ): bool {
		if ( ! self::can_participate( $event, $user_id ) ) {
			return false;
		}

		return self::is_organizer( $event, $user_id )
			|| ( $item->author_id === $user_id && ! $item->has_responses_of_others( $user_id, \array_keys( $event->plus_ones() ) ) );
	}
}
