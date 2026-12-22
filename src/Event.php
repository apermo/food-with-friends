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
