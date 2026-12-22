<?php

declare(strict_types=1);

namespace Apermo\FoodWithFriends;

/**
 * Registers the event post type.
 */
final class EventPostType {

	public const NAME = 'food_friends_event';

	/**
	 * Adds the hooks.
	 *
	 * @return void
	 */
	public static function init(): void {
		add_action( 'init', [ self::class, 'register' ] );
		add_filter( 'get_default_comment_status', [ self::class, 'open_comments' ], 10, 3 );
	}

	/**
	 * Registers the post type.
	 *
	 * @return void
	 */
	public static function register(): void {
		register_post_type(
			self::NAME,
			[
				'labels'              => [
					'name'               => __( 'Food events', 'food-with-friends' ),
					'singular_name'      => __( 'Food event', 'food-with-friends' ),
					'add_new_item'       => __( 'Add food event', 'food-with-friends' ),
					'edit_item'          => __( 'Edit food event', 'food-with-friends' ),
					'new_item'           => __( 'New food event', 'food-with-friends' ),
					'view_item'          => __( 'View food event', 'food-with-friends' ),
					'search_items'       => __( 'Search food events', 'food-with-friends' ),
					'not_found'          => __( 'No food events found.', 'food-with-friends' ),
					'not_found_in_trash' => __( 'No food events found in Trash.', 'food-with-friends' ),
				],
				'public'              => true,
				'exclude_from_search' => true,
				// Core REST routes would expose events and their comments without our access checks.
				'show_in_rest'        => false,
				'has_archive'         => false,
				'menu_icon'           => 'dashicons-food',
				'supports'            => [ 'title', 'editor', 'author', 'thumbnail', 'comments' ],
				'rewrite'             => [ 'slug' => 'food-with-friends' ],
				'map_meta_cap'        => true,
			],
		);
	}

	/**
	 * Opens comments for new events regardless of the site default.
	 *
	 * @param string $status       Default status.
	 * @param string $post_type    Post type.
	 * @param string $comment_type Comment type, pingbacks keep the site default.
	 *
	 * @return string
	 */
	public static function open_comments( string $status, string $post_type, string $comment_type ): string {
		return $post_type === self::NAME && $comment_type === 'comment' ? 'open' : $status;
	}
}
