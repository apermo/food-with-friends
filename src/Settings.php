<?php

declare(strict_types=1);

namespace Apermo\FoodWithFriends;

/**
 * Provides the settings page.
 */
final class Settings {

	public const PUBLIC_VIEW = 'food_friends_public_view';

	private const PAGE = 'food-friends-settings';

	/**
	 * Adds the hooks.
	 *
	 * @return void
	 */
	public static function init(): void {
		add_action( 'admin_init', [ self::class, 'register' ] );
		add_action( 'admin_menu', [ self::class, 'add_page' ] );
	}

	/**
	 * Checks whether logged-out visitors may view events.
	 *
	 * @return bool
	 */
	public static function is_public_view_enabled(): bool {
		return (bool) get_option( self::PUBLIC_VIEW, false );
	}

	/**
	 * Registers the setting and its field.
	 *
	 * @return void
	 */
	public static function register(): void {
		register_setting(
			self::PAGE,
			self::PUBLIC_VIEW,
			[
				'type'              => 'boolean',
				'sanitize_callback' => 'rest_sanitize_boolean',
				'default'           => false,
			],
		);
		add_settings_section( 'default', '', '__return_empty_string', self::PAGE );
		add_settings_field(
			self::PUBLIC_VIEW,
			__( 'Logged-out visitors', 'food-with-friends' ),
			[ self::class, 'render_field' ],
			self::PAGE,
		);
	}

	/**
	 * Adds the page below the events menu.
	 *
	 * @return void
	 */
	public static function add_page(): void {
		add_submenu_page(
			'edit.php?post_type=' . EventPostType::NAME,
			__( 'Food with Friends settings', 'food-with-friends' ),
			__( 'Settings', 'food-with-friends' ),
			'manage_options',
			self::PAGE,
			[ self::class, 'render_page' ],
		);
	}

	/**
	 * Renders the page.
	 *
	 * @return void
	 */
	public static function render_page(): void {
		?>
		<div class="wrap">
			<h1><?php echo esc_html( get_admin_page_title() ); ?></h1>
			<?php settings_errors(); ?>
			<form method="post" action="options.php">
				<?php
				settings_fields( self::PAGE );
				do_settings_sections( self::PAGE );
				submit_button();
				?>
			</form>
		</div>
		<?php
	}

	/**
	 * Renders the field for logged-out visitors.
	 *
	 * @return void
	 */
	public static function render_field(): void {
		?>
		<label>
			<input type="checkbox" name="<?php echo esc_attr( self::PUBLIC_VIEW ); ?>" value="1"
				aria-describedby="food-friends-public-view-help" <?php checked( self::is_public_view_enabled() ); ?>>
			<?php esc_html_e( 'Allow visitors to view events without logging in', 'food-with-friends' ); ?>
		</label>
		<p class="description" id="food-friends-public-view-help">
			<?php
			esc_html_e(
				'They see the event with its items and the names of the guests, but no comments. Requests, pledges and comments always require an account.',
				'food-with-friends',
			);
			?>
		</p>
		<?php
	}
}
