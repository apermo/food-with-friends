<?php

declare(strict_types=1);

namespace Apermo\FoodWithFriends;

use WP_User;

/**
 * Describes an event and its items from the perspective of one user, for the REST API and the event page.
 */
final class EventState {

	/**
	 * Builds the state.
	 *
	 * @param Event            $event   Event.
	 * @param array<int, Item> $items   Items of the event.
	 * @param int              $user_id User ID.
	 *
	 * @return array{event: array<string, mixed>, items: array<int, array<string, mixed>>}
	 */
	public static function for_user( Event $event, array $items, int $user_id ): array {
		$user_ids = [];
		foreach ( $items as $item ) {
			$user_ids = [ ...$user_ids, ...$item->wants, ...$item->plus_one_wants, ...\array_keys( $item->brings ) ];
		}
		// Loads all users with one query instead of one per response.
		cache_users( \array_unique( $user_ids ) );

		$is_organizer = Access::is_organizer( $event, $user_id );
		$plus_ones    = $event->plus_ones();
		$my_plus_one  = $plus_ones[ $user_id ] ?? null;
		if ( $user_id === 0 ) {
			// The names belong to people without an account, they are not meant for the public.
			$plus_ones = \array_fill_keys( \array_keys( $plus_ones ), '' );
		}

		return [
			'event' => [
				'closed'          => $event->is_closed(),
				// A past closing time does not apply anymore, the event was reopened.
				'closes_at'       => $event->closes_at() > \time() ? LocalDateTime::display( $event->closes_at() ) : '',
				'user_id'         => $user_id,
				'can_participate' => Access::can_participate( $event, $user_id ),
				'is_organizer'    => $is_organizer,
				'plus_one'        => $my_plus_one === null ? null : [ 'name' => $my_plus_one ],
				...( $is_organizer ? [ 'import_prompt' => ItemImport::prompt( $event ) ] : [] ),
			],
			'items' => \array_map( static fn ( Item $item ): array => self::item( $event, $item, $user_id, $plus_ones ), $items ),
		];
	}

	/**
	 * Describes an item.
	 *
	 * @param Event              $event     Event.
	 * @param Item               $item      Item.
	 * @param int                $user_id   User ID.
	 * @param array<int, string> $plus_ones Names of the plus ones by ID of the guest.
	 *
	 * @return array<string, mixed>
	 */
	private static function item( Event $event, Item $item, int $user_id, array $plus_ones ): array {
		$brings = [];
		foreach ( $item->brings as $bringing_id => $amount ) {
			$brings[] = [
				...self::user( $bringing_id ),
				'amount' => $amount,
				'share'  => $item->share( $bringing_id ),
			];
		}

		$plus_one_wants = [];
		foreach ( $item->plus_one_wants as $host_id ) {
			// Skips a request that was sent while the plus one was removed.
			if ( isset( $plus_ones[ $host_id ] ) ) {
				$plus_one_wants[] = self::user( $host_id ) + [ 'plus_one' => $plus_ones[ $host_id ] ];
			}
		}

		return [
			...\get_object_vars( $item->data ),
			'id'                => $item->id,
			'missing'           => $item->missing(),
			'covered'           => $item->is_covered(),
			'wants'             => \array_map( [ self::class, 'user' ], $item->wants ),
			'plus_one_wants'    => $plus_one_wants,
			'brings'            => $brings,
			'i_want'            => \in_array( $user_id, $item->wants, true ),
			'my_plus_one_wants' => \in_array( $user_id, \array_column( $plus_one_wants, 'id' ), true ),
			'i_bring'           => \array_key_exists( $user_id, $item->brings ),
			'can_edit'          => Access::can_edit_item( $event, $item, $user_id ),
		];
	}

	/**
	 * Describes a user with public data only.
	 *
	 * @param int $user_id User ID.
	 *
	 * @return array{id: int, name: string}
	 */
	private static function user( int $user_id ): array {
		$user = get_userdata( $user_id );

		return [
			'id'   => $user_id,
			'name' => $user instanceof WP_User ? $user->display_name : __( 'Unknown', 'food-with-friends' ),
		];
	}
}
