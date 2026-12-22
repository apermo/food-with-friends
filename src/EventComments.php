<?php

declare(strict_types=1);

namespace Apermo\FoodWithFriends;

use WP_Comment_Query;
use WP_Post;

/**
 * Limits comments on events to logged-in users who may view the event.
 */
final class EventComments {

	/**
	 * Adds the hooks.
	 *
	 * @return void
	 */
	public static function init(): void {
		add_filter( 'comments_open', [ self::class, 'restrict_commenting' ], 10, 2 );
		add_action( 'pre_get_comments', [ self::class, 'hide_from_queries' ] );
		add_filter( 'comment_feed_where', [ self::class, 'hide_from_feeds' ] );
	}

	/**
	 * Closes comments for users who may not comment.
	 *
	 * @param bool $open    Whether comments are open.
	 * @param int  $post_id Post ID.
	 *
	 * @return bool
	 */
	public static function restrict_commenting( bool $open, int $post_id ): bool {
		$event = Event::find( $post_id );

		return $open && ( $event === null || Access::can_comment( $event, get_current_user_id() ) );
	}

	/**
	 * Excludes hidden events from comment queries, e.g. the event page and lists of recent comments.
	 *
	 * @param WP_Comment_Query $query Comment query.
	 *
	 * @return void
	 */
	public static function hide_from_queries( WP_Comment_Query $query ): void {
		// WP-CLI runs without a user but with full access to the site.
		if ( \defined( 'WP_CLI' ) && \WP_CLI ) {
			return;
		}

		$query->query_vars['post__not_in'] = [
			...wp_parse_id_list( $query->query_vars['post__not_in'] ?? [] ),
			...self::hidden_event_ids(),
		];
	}

	/**
	 * Excludes hidden events from comment feeds, which do not use WP_Comment_Query.
	 *
	 * @param string $where WHERE clause.
	 *
	 * @return string
	 */
	public static function hide_from_feeds( string $where ): string {
		$event_ids = self::hidden_event_ids();

		return $event_ids === [] ? $where : $where . ' AND comment_post_ID NOT IN (' . \implode( ',', $event_ids ) . ')';
	}

	/**
	 * Returns the events whose comments the current user may not read.
	 *
	 * @return array<int, int>
	 */
	private static function hidden_event_ids(): array {
		$posts = get_posts(
			[
				'post_type'   => EventPostType::NAME,
				'post_status' => \array_values( get_post_stati() ),
				'numberposts' => -1,
			],
		);
		$hidden = \array_filter(
			$posts,
			static function ( WP_Post $post ): bool {
				$event = Event::find( $post->ID );

				return $event === null || ! Access::can_comment( $event, get_current_user_id() );
			},
		);

		return \array_values( wp_list_pluck( $hidden, 'ID' ) );
	}
}
