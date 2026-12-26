<?php

declare(strict_types=1);

namespace Apermo\FoodWithFriends;

/**
 * Bootstraps the plugin.
 */
class Main {

	public const VERSION = '0.2.0';

	/**
	 * Holds the main plugin file path.
	 *
	 * @var string
	 */
	private static string $file = '';

	/**
	 * Initializes the plugin.
	 *
	 * @param string $file Main plugin file path.
	 *
	 * @return void
	 */
	public static function init( string $file ): void {
		self::$file = $file;

		register_activation_hook( $file, [ self::class, 'activate' ] );
		register_deactivation_hook( $file, [ self::class, 'deactivate' ] );
		add_action( 'plugins_loaded', [ self::class, 'boot' ] );
	}

	/**
	 * Returns the main plugin file path.
	 *
	 * @return string
	 */
	public static function file(): string {
		return self::$file;
	}

	/**
	 * Activates the plugin.
	 *
	 * @param bool $network_wide Whether the plugin is activated for all sites of a network.
	 *
	 * @return void
	 */
	public static function activate( bool $network_wide = false ): void {
		self::reset_rewrite_rules( $network_wide );
	}

	/**
	 * Deactivates the plugin.
	 *
	 * @param bool $network_wide Whether the plugin is deactivated for all sites of a network.
	 *
	 * @return void
	 */
	public static function deactivate( bool $network_wide = false ): void {
		self::reset_rewrite_rules( $network_wide );
	}

	/**
	 * Boots the plugin after all plugins are loaded.
	 *
	 * @return void
	 */
	public static function boot(): void {
		Access::init();
		EventComments::init();
		EventPage::init();
		EventPostType::init();
		EventEditor::init();
		I18n::init();
		ItemRepository::init();
		RestController::init();
		Settings::init();
	}

	/**
	 * Deletes the stored rewrite rules, WordPress rebuilds them on the next request of each site.
	 *
	 * @param bool $network_wide Whether to include all sites of the network.
	 *
	 * @return void
	 */
	private static function reset_rewrite_rules( bool $network_wide ): void {
		if ( ! $network_wide ) {
			delete_option( 'rewrite_rules' );
			return;
		}

		$site_ids = get_sites(
			[
				'fields' => 'ids',
				'number' => 0,
			],
		);
		foreach ( $site_ids as $site_id ) {
			delete_blog_option( $site_id, 'rewrite_rules' );
		}
	}
}
