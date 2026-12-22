<?php

declare(strict_types=1);

namespace Apermo\FoodWithFriends;

/**
 * Decides what a user may do with an event. All access rules of the plugin live here.
 */
final class Access {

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
		if ( $user_id === 0 || $event->post->post_status === 'trash' ) {
			return false;
		}

		return $event->post->post_status === 'publish' || self::is_organizer( $event, $user_id );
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
			|| ( $item->author_id === $user_id && ! $item->has_responses_of_others( $user_id ) );
	}
}
