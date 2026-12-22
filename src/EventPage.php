<?php

declare(strict_types=1);

namespace Apermo\FoodWithFriends;

use WP_Post;

/**
 * Adds the planner to the page of an event.
 */
final class EventPage {

	public const HANDLE = 'food-friends-event';

	/**
	 * Adds the hooks.
	 *
	 * @return void
	 */
	public static function init(): void {
		add_action( 'wp_enqueue_scripts', [ self::class, 'enqueue' ] );
		// Runs after wpautop() and do_blocks(), which would change the added markup.
		add_filter( 'the_content', [ self::class, 'filter_content' ], 20 );
		// Excerpts can be requested for an event while another post is the current one, so the_content is not enough.
		add_filter( 'get_the_excerpt', [ self::class, 'filter_excerpt' ], 20, 2 );
	}

	/**
	 * Loads script and styles on event pages the visitor may view.
	 *
	 * @return void
	 */
	public static function enqueue(): void {
		$event = is_singular( EventPostType::NAME ) ? Event::find( get_queried_object_id() ) : null;
		if ( $event === null || ! Access::can_view( $event, get_current_user_id() ) ) {
			return;
		}

		wp_enqueue_style( self::HANDLE, plugins_url( 'assets/event.css', Main::file() ), [], Main::VERSION );
		wp_enqueue_script(
			self::HANDLE,
			plugins_url( 'assets/event.js', Main::file() ),
			[ 'wp-i18n' ],
			Main::VERSION,
			[ 'in_footer' => true ],
		);
		wp_set_script_translations( self::HANDLE, 'food-with-friends' );

		$data = [
			'root'     => rest_url( RestController::REST_NAMESPACE ),
			'nonce'    => wp_create_nonce( 'wp_rest' ),
			'eventId'  => $event->id(),
			'loginUrl' => wp_login_url( (string) get_permalink( $event->id() ) ),
			'state'    => EventState::for_user( $event, ( new ItemRepository() )->all( $event->id() ), get_current_user_id() ),
		];
		wp_add_inline_script(
			self::HANDLE,
			'window.foodFriendsEvent = ' . wp_json_encode( $data, \JSON_HEX_TAG | \JSON_HEX_AMP | \JSON_UNESCAPED_UNICODE ) . ';',
			'before',
		);
	}

	/**
	 * Adds facts and planner to an event, or replaces its content for visitors without access.
	 *
	 * @param string $content Post content.
	 *
	 * @return string
	 */
	public static function filter_content( string $content ): string {
		// phpcs:ignore Apermo.WordPress.ImplicitPostFunction.NoPostParameter -- The filter does not pass the post.
		$event = Event::find( (int) get_the_ID() );
		if ( $event === null ) {
			return $content;
		}

		$user_id = get_current_user_id();
		if ( $user_id === 0 && ! Settings::is_public_view_enabled() ) {
			return self::login_link( $event );
		}

		if ( post_password_required( $event->post ) ) {
			// WordPress has already replaced the content with the password form.
			return $content;
		}

		// Excerpts, embeds and feeds run through the same filter, the planner only works on the page itself.
		$is_page = is_singular( EventPostType::NAME ) && in_the_loop() && ! is_feed() && ! is_embed();
		if ( ! $is_page || doing_filter( 'get_the_excerpt' ) || ! Access::can_view( $event, $user_id ) ) {
			return $content;
		}

		return self::facts( $event ) . $content . self::planner();
	}

	/**
	 * Replaces the excerpt of an event for visitors who have to log in first.
	 *
	 * @param string       $excerpt Excerpt.
	 * @param WP_Post|null $post    Post the excerpt belongs to.
	 *
	 * @return string
	 */
	public static function filter_excerpt( string $excerpt, ?WP_Post $post = null ): string {
		$is_hidden = $post !== null
			&& $post->post_type === EventPostType::NAME
			&& get_current_user_id() === 0
			&& ! Settings::is_public_view_enabled();

		return $is_hidden ? __( 'Please log in to see this event.', 'food-with-friends' ) : $excerpt;
	}

	/**
	 * Renders the link for visitors who have to log in first.
	 *
	 * @param Event $event Event.
	 *
	 * @return string
	 */
	private static function login_link( Event $event ): string {
		return \sprintf(
			'<p><a href="%s">%s</a></p>',
			esc_url( wp_login_url( (string) get_permalink( $event->id() ) ) ),
			esc_html__( 'Please log in to see this event.', 'food-with-friends' ),
		);
	}

	/**
	 * Renders date and number of people.
	 *
	 * @param Event $event Event.
	 *
	 * @return string
	 */
	private static function facts( Event $event ): string {
		$facts = [];
		if ( $event->date() > 0 ) {
			$facts[] = LocalDateTime::display( $event->date() );
		}
		if ( $event->people() > 0 ) {
			$facts[] = \sprintf(
				/* translators: %d: number of people */
				_n( '%d person', '%d people', $event->people(), 'food-with-friends' ),
				$event->people(),
			);
		}

		return $facts === [] ? '' : '<p class="food-friends-facts">' . esc_html( \implode( ' · ', $facts ) ) . '</p>';
	}

	/**
	 * Renders the element the script fills.
	 *
	 * @return string
	 */
	private static function planner(): string {
		return '<div id="food-friends" class="food-friends"><noscript>'
			. esc_html__( 'Please enable JavaScript to plan this event.', 'food-with-friends' )
			. '</noscript></div>';
	}
}
