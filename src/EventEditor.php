<?php

declare(strict_types=1);

namespace Apermo\FoodWithFriends;

use WP_Post;

/**
 * Adds the event fields to the edit screen.
 */
final class EventEditor {

	public const NONCE_ACTION = 'food_friends_save_event';

	private const NONCE_FIELD = 'food_friends_event_nonce';

	/**
	 * Adds the hooks.
	 *
	 * @return void
	 */
	public static function init(): void {
		add_action( 'add_meta_boxes_' . EventPostType::NAME, [ self::class, 'add_meta_box' ] );
		add_action( 'save_post_' . EventPostType::NAME, [ self::class, 'save' ] );
	}

	/**
	 * Adds the meta box.
	 *
	 * @return void
	 */
	public static function add_meta_box(): void {
		add_meta_box(
			'food-friends-event',
			__( 'Event details', 'food-with-friends' ),
			[ self::class, 'render' ],
			EventPostType::NAME,
			'side',
			'high',
		);
	}

	/**
	 * Renders the meta box.
	 *
	 * @param WP_Post $post Event post.
	 *
	 * @return void
	 */
	public static function render( WP_Post $post ): void {
		$event = Event::find( $post->ID );
		if ( $event === null ) {
			return;
		}

		wp_nonce_field( self::NONCE_ACTION . $post->ID, self::NONCE_FIELD );
		?>
		<p>
			<label for="food-friends-date"><?php esc_html_e( 'Date and time', 'food-with-friends' ); ?></label>
			<input type="datetime-local" class="widefat" id="food-friends-date" name="food_friends_date"
				value="<?php echo esc_attr( LocalDateTime::format( $event->date() ) ); ?>">
		</p>
		<p>
			<label for="food-friends-people"><?php esc_html_e( 'Number of people', 'food-with-friends' ); ?></label>
			<input type="number" class="widefat" id="food-friends-people" name="food_friends_people" min="0" step="1"
				value="<?php echo esc_attr( (string) $event->people() ); ?>">
		</p>
		<p>
			<label for="food-friends-closes-at"><?php esc_html_e( 'Requests and pledges close at', 'food-with-friends' ); ?></label>
			<input type="datetime-local" class="widefat" id="food-friends-closes-at" name="food_friends_closes_at"
				aria-describedby="food-friends-closes-at-help"
				value="<?php echo esc_attr( LocalDateTime::format( $event->closes_at() ) ); ?>">
			<span class="description" id="food-friends-closes-at-help">
				<?php esc_html_e( 'Leave empty to close manually.', 'food-with-friends' ); ?>
			</span>
		</p>
		<?php
	}

	/**
	 * Saves the submitted fields.
	 *
	 * @param int $event_id Event ID.
	 *
	 * @return void
	 */
	public static function save( int $event_id ): void {
		$nonce = sanitize_text_field( wp_unslash( $_POST[ self::NONCE_FIELD ] ?? '' ) );

		if (
			wp_verify_nonce( $nonce, self::NONCE_ACTION . $event_id ) === false
			|| wp_is_post_autosave( $event_id ) !== false
			|| ! current_user_can( 'edit_post', $event_id )
		) {
			return;
		}

		$date      = sanitize_text_field( wp_unslash( $_POST['food_friends_date'] ?? '' ) );
		$closes_at = sanitize_text_field( wp_unslash( $_POST['food_friends_closes_at'] ?? '' ) );
		$people    = (int) sanitize_text_field( wp_unslash( $_POST['food_friends_people'] ?? '' ) );

		// An unreadable date keeps the stored one, an empty one clears it.
		if ( $date === '' || LocalDateTime::parse( $date ) !== 0 ) {
			update_post_meta( $event_id, Event::META_DATE, LocalDateTime::parse( $date ) );
		}
		if ( $closes_at === '' || LocalDateTime::parse( $closes_at ) !== 0 ) {
			Event::find( $event_id )?->set_closes_at( LocalDateTime::parse( $closes_at ) );
		}
		update_post_meta( $event_id, Event::META_PEOPLE, \max( 0, $people ) );
	}
}
