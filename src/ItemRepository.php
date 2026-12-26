<?php

declare(strict_types=1);

namespace Apermo\FoodWithFriends;

use WP_Post;

/**
 * Stores items as posts below their event and responses as post meta.
 *
 * Every user has their own meta key per response type. Simultaneous responses therefore never overwrite each other.
 */
final class ItemRepository {

	public const POST_TYPE = 'food_friends_item';

	private const META_CATEGORY = '_food_friends_category';
	private const META_AMOUNT   = '_food_friends_amount';
	private const META_UNIT     = '_food_friends_unit';
	private const PREFIX_WANT   = '_food_friends_want_';
	private const PREFIX_BRING  = '_food_friends_bring_';

	/**
	 * Precedes the ID of the user whose plus one wants the item.
	 */
	private const PREFIX_PLUS_ONE_WANT = '_food_friends_plus_one_want_';

	/**
	 * Adds the hooks.
	 *
	 * @return void
	 */
	public static function init(): void {
		add_action( 'init', [ self::class, 'register' ] );
		add_action( 'before_delete_post', [ self::class, 'delete_items_of_event' ] );
		add_action( 'deleted_user', [ self::class, 'delete_responses_of_user' ] );
		add_action( 'wpmu_delete_user', [ self::class, 'detach_items_of_user' ] );
		add_action( 'wpmu_delete_user', [ self::class, 'delete_responses_on_all_sites' ] );
		add_action( 'remove_user_from_blog', [ self::class, 'delete_responses_of_user' ] );
	}

	/**
	 * Registers the internal post type.
	 *
	 * @return void
	 */
	public static function register(): void {
		register_post_type(
			self::POST_TYPE,
			[
				'public'           => false,
				'supports'         => [ 'title', 'author' ],
				// An item stays on the list when the user who added it is deleted.
				'delete_with_user' => false,
			],
		);
	}

	/**
	 * Deletes all items of an event that is deleted permanently.
	 *
	 * @param int $post_id ID of the deleted post.
	 *
	 * @return void
	 */
	public static function delete_items_of_event( int $post_id ): void {
		if ( get_post_type( $post_id ) !== EventPostType::NAME ) {
			return;
		}

		$repository = new self();
		foreach ( $repository->all( $post_id ) as $item ) {
			$repository->delete( $item->id );
		}
	}

	/**
	 * Deletes the responses and plus ones of a removed user, their pledges can no longer be counted on.
	 *
	 * @param int $user_id User ID.
	 *
	 * @return void
	 */
	public static function delete_responses_of_user( int $user_id ): void {
		delete_post_meta_by_key( self::PREFIX_WANT . $user_id );
		delete_post_meta_by_key( self::PREFIX_BRING . $user_id );
		delete_post_meta_by_key( self::PREFIX_PLUS_ONE_WANT . $user_id );
		Event::delete_plus_ones_of_user( $user_id );
	}

	/**
	 * Deletes the responses of a user who is deleted from the network.
	 *
	 * Network users can take part without a role on the site. WordPress only reports the sites they have a role on.
	 *
	 * @param int $user_id User ID.
	 *
	 * @return void
	 */
	public static function delete_responses_on_all_sites( int $user_id ): void {
		$site_ids = get_sites(
			[
				'fields' => 'ids',
				'number' => 0,
			],
		);
		foreach ( $site_ids as $site_id ) {
			switch_to_blog( $site_id );
			self::delete_responses_of_user( $user_id );
			restore_current_blog();
		}
	}

	/**
	 * Converts a stored amount.
	 *
	 * @param string $value Meta value.
	 *
	 * @return float|null
	 */
	private static function to_amount( string $value ): ?float {
		return $value === '' ? null : (float) $value;
	}

	/**
	 * Removes a user as author of their items before the user is deleted from the network.
	 *
	 * WordPress deletes all posts of the user in this case and ignores `delete_with_user`.
	 *
	 * @param int $user_id User ID.
	 *
	 * @return void
	 */
	public static function detach_items_of_user( int $user_id ): void {
		foreach ( get_blogs_of_user( $user_id, true ) as $site ) {
			switch_to_blog( $site->userblog_id );

			$item_ids = get_posts(
				[
					'post_type' => self::POST_TYPE,
					'author'    => $user_id,
					'nopaging'  => true,
					'fields'    => 'ids',
				],
			);
			foreach ( $item_ids as $item_id ) {
				wp_update_post(
					[
						'ID'          => $item_id,
						'post_author' => 0,
					],
				);
			}

			restore_current_blog();
		}
	}

	/**
	 * Returns all items of an event in the order they were added.
	 *
	 * @param int $event_id Event ID.
	 *
	 * @return array<int, Item>
	 */
	public function all( int $event_id ): array {
		$posts = get_posts(
			[
				'post_type'   => self::POST_TYPE,
				'post_parent' => $event_id,
				'nopaging'    => true,
				'orderby'     => 'ID',
				'order'       => 'ASC',
			],
		);

		return \array_map( fn ( WP_Post $post ): Item => $this->to_item( $post ), $posts );
	}

	/**
	 * Finds an item.
	 *
	 * @param int $item_id Item ID.
	 *
	 * @return Item|null
	 */
	public function find( int $item_id ): ?Item {
		// get_post( 0 ) would return the current global post.
		$post = $item_id > 0 ? get_post( $item_id ) : null;

		return $post instanceof WP_Post && $post->post_type === self::POST_TYPE ? $this->to_item( $post ) : null;
	}

	/**
	 * Creates an item.
	 *
	 * @param int      $event_id  Event ID.
	 * @param ItemData $data      Item fields.
	 * @param int      $author_id ID of the user who adds the item.
	 *
	 * @return int Item ID, 0 on failure.
	 */
	public function create( int $event_id, ItemData $data, int $author_id ): int {
		$item_id = wp_insert_post(
			[
				'post_type'   => self::POST_TYPE,
				'post_status' => 'publish',
				'post_parent' => $event_id,
				'post_author' => $author_id,
				'post_title'  => wp_slash( $data->name ),
			],
			true,
		);

		if ( is_wp_error( $item_id ) ) {
			return 0;
		}

		$this->save_meta( $item_id, $data );

		return $item_id;
	}

	/**
	 * Replaces the fields of an item and keeps its responses.
	 *
	 * @param int      $item_id Item ID.
	 * @param ItemData $data    Item fields.
	 *
	 * @return bool Whether the item was saved.
	 */
	public function update( int $item_id, ItemData $data ): bool {
		$result = wp_update_post(
			[
				'ID'         => $item_id,
				'post_title' => wp_slash( $data->name ),
			],
			true,
		);

		if ( is_wp_error( $result ) ) {
			return false;
		}

		$this->save_meta( $item_id, $data );

		return true;
	}

	/**
	 * Deletes an item with its responses.
	 *
	 * @param int $item_id Item ID.
	 *
	 * @return void
	 */
	public function delete( int $item_id ): void {
		if ( get_post_type( $item_id ) === self::POST_TYPE ) {
			wp_delete_post( $item_id, true );
		}
	}

	/**
	 * Saves that a user wants an item.
	 *
	 * @param int $item_id Item ID.
	 * @param int $user_id User ID.
	 *
	 * @return void
	 */
	public function set_want( int $item_id, int $user_id ): void {
		update_post_meta( $item_id, self::PREFIX_WANT . $user_id, '1' );
	}

	/**
	 * Removes that a user wants an item.
	 *
	 * @param int $item_id Item ID.
	 * @param int $user_id User ID.
	 *
	 * @return void
	 */
	public function remove_want( int $item_id, int $user_id ): void {
		delete_post_meta( $item_id, self::PREFIX_WANT . $user_id );
	}

	/**
	 * Saves that the plus one of a user wants an item.
	 *
	 * @param int $item_id Item ID.
	 * @param int $user_id User ID.
	 *
	 * @return void
	 */
	public function set_plus_one_want( int $item_id, int $user_id ): void {
		update_post_meta( $item_id, self::PREFIX_PLUS_ONE_WANT . $user_id, '1' );
	}

	/**
	 * Removes that the plus one of a user wants an item.
	 *
	 * @param int $item_id Item ID.
	 * @param int $user_id User ID.
	 *
	 * @return void
	 */
	public function remove_plus_one_want( int $item_id, int $user_id ): void {
		delete_post_meta( $item_id, self::PREFIX_PLUS_ONE_WANT . $user_id );
	}

	/**
	 * Removes all requests of a user's plus one in an event.
	 *
	 * @param int $event_id Event ID.
	 * @param int $user_id  User ID.
	 *
	 * @return void
	 */
	public function remove_plus_one_wants( int $event_id, int $user_id ): void {
		foreach ( $this->all( $event_id ) as $item ) {
			$this->remove_plus_one_want( $item->id, $user_id );
		}
	}

	/**
	 * Saves that a user brings an item.
	 *
	 * @param int        $item_id Item ID.
	 * @param int        $user_id User ID.
	 * @param float|null $amount  Amount in the unit of the item, null without a specific amount.
	 *
	 * @return void
	 */
	public function set_bring( int $item_id, int $user_id, ?float $amount ): void {
		update_post_meta( $item_id, self::PREFIX_BRING . $user_id, (string) $amount );
	}

	/**
	 * Removes that a user brings an item.
	 *
	 * @param int $item_id Item ID.
	 * @param int $user_id User ID.
	 *
	 * @return void
	 */
	public function remove_bring( int $item_id, int $user_id ): void {
		delete_post_meta( $item_id, self::PREFIX_BRING . $user_id );
	}

	/**
	 * Saves the fields that are not part of the post.
	 *
	 * @param int      $item_id Item ID.
	 * @param ItemData $data    Item fields.
	 *
	 * @return void
	 */
	private function save_meta( int $item_id, ItemData $data ): void {
		update_post_meta( $item_id, self::META_CATEGORY, wp_slash( $data->category ) );
		update_post_meta( $item_id, self::META_AMOUNT, (string) $data->amount );
		update_post_meta( $item_id, self::META_UNIT, wp_slash( $data->unit ) );
	}

	/**
	 * Builds an item from its post.
	 *
	 * @param WP_Post $post Item post.
	 *
	 * @return Item
	 */
	private function to_item( WP_Post $post ): Item {
		$wants          = [];
		$brings         = [];
		$plus_one_wants = [];

		foreach ( get_post_meta( $post->ID ) as $key => $values ) {
			if ( \str_starts_with( $key, self::PREFIX_WANT ) ) {
				$wants[] = (int) \substr( $key, \strlen( self::PREFIX_WANT ) );
			} elseif ( \str_starts_with( $key, self::PREFIX_BRING ) ) {
				$brings[ (int) \substr( $key, \strlen( self::PREFIX_BRING ) ) ] = self::to_amount( \end( $values ) );
			} elseif ( \str_starts_with( $key, self::PREFIX_PLUS_ONE_WANT ) ) {
				$plus_one_wants[] = (int) \substr( $key, \strlen( self::PREFIX_PLUS_ONE_WANT ) );
			}
		}

		return new Item(
			$post->ID,
			$post->post_parent,
			(int) $post->post_author,
			new ItemData(
				// WordPress encodes "&" in titles saved by users without the unfiltered_html capability.
				wp_specialchars_decode( $post->post_title, \ENT_QUOTES ),
				(string) get_post_meta( $post->ID, self::META_CATEGORY, true ),
				self::to_amount( (string) get_post_meta( $post->ID, self::META_AMOUNT, true ) ),
				(string) get_post_meta( $post->ID, self::META_UNIT, true ),
			),
			$wants,
			$brings,
			$plus_one_wants,
		);
	}
}
