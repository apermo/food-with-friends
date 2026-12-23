<?php

declare(strict_types=1);

namespace Apermo\FoodWithFriends;

use function Required\Traduttore_Registry\add_project;

/**
 * Registers the plugin with the self-hosted Traduttore Registry, so installs receive translations from the GlotPress
 * server at translate.chrdm.de.
 *
 * WordPress loads the translations just in time, no call of load_plugin_textdomain() is needed.
 */
final class I18n {

	private const PROJECT_TYPE = 'plugin';

	private const SLUG = 'food-with-friends';

	/**
	 * GlotPress endpoint of this project. The trailing slash is significant.
	 */
	private const API_URL = 'https://translate.chrdm.de/glotpress/api/translations/food-with-friends/';

	/**
	 * Registers the hooks.
	 *
	 * @return void
	 */
	public static function init(): void {
		add_action( 'init', [ self::class, 'add_project' ] );
	}

	/**
	 * Registers the project, does nothing if the library is missing.
	 *
	 * @return void
	 */
	public static function add_project(): void {
		if ( \function_exists( 'Required\Traduttore_Registry\add_project' ) ) {
			add_project( self::PROJECT_TYPE, self::SLUG, self::API_URL );
		}
	}
}
