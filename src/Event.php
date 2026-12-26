<?php

declare(strict_types=1);

namespace Apermo\FoodWithFriends;

use WP_Post;

/**
 * Represents a single event.
 */
final class Event {

	public const META_DATE      = '_food_friends_date';
	public const META_CLOSES_AT = '_food_friends_closes_at';
	public const META_PEOPLE    = '_food_friends_people';

	/**
	 * Holds the manual state, "1" for closed and "0" for reopened. Not set while the closing time decides.
	 */
	private const META_CLOSED = '_food_friends_closed';

	/**
	 * Precedes the user ID, the value is the name of the plus one or empty.
	 */
	private const PREFIX_PLUS_ONE = '_food_friends_plus_one_';

	/**
	 * Wraps an event post.
	 *
	 * @param WP_Post $post Event post.
	 */
	private function __construct( public readonly WP_Post $post ) {
	}

	/**
	 * Finds an event by its post ID.
	 *
	 * @param int $event_id Post ID.
	 *
	 * @return self|null
	 */
	public static function find( int $event_id ): ?self {
		// get_post( 0 ) would return the current global post.
		$post = $event_id > 0 ? get_post( $event_id ) : null;

		if ( ! $post instanceof WP_Post || $post->post_type !== EventPostType::NAME ) {
			return null;
		}

		return new self( $post );
	}

	/**
	 * Deletes the plus ones of a removed user in all events.
	 *
	 * @param int $user_id User ID.
	 *
	 * @return void
	 */
	public static function delete_plus_ones_of_user( int $user_id ): void {
		delete_post_meta_by_key( self::PREFIX_PLUS_ONE . $user_id );
	}

	/**
	 * Returns the post ID.
	 *
	 * @return int
	 */
	public function id(): int {
		return $this->post->ID;
	}

	/**
	 * Returns when the event takes place.
	 *
	 * @return int Unix timestamp, 0 if not set.
	 */
	public function date(): int {
		return $this->int_meta( self::META_DATE );
	}

	/**
	 * Returns when requests and pledges close.
	 *
	 * @return int Unix timestamp, 0 if not set.
	 */
	public function closes_at(): int {
		return $this->int_meta( self::META_CLOSES_AT );
	}

	/**
	 * Returns the number of people.
	 *
	 * @return int 0 if not set.
	 */
	public function people(): int {
		return $this->int_meta( self::META_PEOPLE );
	}

	/**
	 * Checks whether requests and pledges are closed.
	 *
	 * @param int|null $timestamp Unix timestamp to check for, defaults to the current time.
	 *
	 * @return bool
	 */
	public function is_closed( ?int $timestamp = null ): bool {
		$manual = get_post_meta( $this->post->ID, self::META_CLOSED, true );
		if ( $manual !== '' ) {
			return $manual === '1';
		}

		return $this->closes_at() > 0 && ( $timestamp ?? \time() ) >= $this->closes_at();
	}

	/**
	 * Closes or reopens the event regardless of the closing time.
	 *
	 * @param bool $closed Whether the event is closed.
	 *
	 * @return void
	 */
	public function set_closed( bool $closed ): void {
		// Reopened before the closing time, the event still closes automatically.
		if ( ! $closed && ( $this->closes_at() === 0 || $this->closes_at() > \time() ) ) {
			delete_post_meta( $this->post->ID, self::META_CLOSED );
			return;
		}

		update_post_meta( $this->post->ID, self::META_CLOSED, $closed ? '1' : '0' );
	}

	/**
	 * Changes the closing time, a new one replaces a manual state.
	 *
	 * @param int $timestamp Unix timestamp, 0 for none.
	 *
	 * @return void
	 */
	public function set_closes_at( int $timestamp ): void {
		if ( $timestamp !== $this->closes_at() ) {
			delete_post_meta( $this->post->ID, self::META_CLOSED );
		}
		update_post_meta( $this->post->ID, self::META_CLOSES_AT, $timestamp );
	}

	/**
	 * Returns the people without an account that guests bring along.
	 *
	 * @return array<int, string> Names by ID of the guest, empty for plus ones without a name.
	 */
	public function plus_ones(): array {
		$plus_ones = [];
		foreach ( get_post_meta( $this->post->ID ) as $key => $values ) {
			if ( \str_starts_with( $key, self::PREFIX_PLUS_ONE ) ) {
				$plus_ones[ (int) \substr( $key, \strlen( self::PREFIX_PLUS_ONE ) ) ] = (string) \end( $values );
			}
		}

		return $plus_ones;
	}

	/**
	 * Saves that a guest brings a plus one, or changes their name.
	 *
	 * @param int    $user_id User ID of the guest.
	 * @param string $name    Name of the plus one, empty for none.
	 *
	 * @return void
	 */
	public function set_plus_one( int $user_id, string $name ): void {
		update_post_meta( $this->post->ID, self::PREFIX_PLUS_ONE . $user_id, wp_slash( $name ) );
	}

	/**
	 * Removes the plus one of a guest. Their requests are stored with the items.
	 *
	 * @param int $user_id User ID of the guest.
	 *
	 * @return void
	 */
	public function remove_plus_one( int $user_id ): void {
		delete_post_meta( $this->post->ID, self::PREFIX_PLUS_ONE . $user_id );
	}

	/**
	 * Reads an integer from the post meta.
	 *
	 * @param string $key Meta key.
	 *
	 * @return int
	 */
	private function int_meta( string $key ): int {
		return (int) get_post_meta( $this->post->ID, $key, true );
	}
}
