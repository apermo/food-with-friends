<?php
/*
 * Plugin Name: Food with Friends
 * Description: Plan a meal with friends: collect requests and pledges, then get the shopping list.
 * Version:     0.2.0
 * Author:      Christoph Daum
 * Author URI:  https://apermo.de
 * License:     GPL-2.0-or-later
 * Text Domain: food-with-friends
 * Domain Path: /languages
 * Requires at least: 6.4
 * Requires PHP: 8.1
 */

declare(strict_types=1);

namespace Apermo\FoodWithFriends;

\defined( 'ABSPATH' ) || exit();

if ( \file_exists( __DIR__ . '/vendor/autoload.php' ) ) {
	require_once __DIR__ . '/vendor/autoload.php';
}

// Reached when neither a local vendor/autoload.php nor a parent project's
// autoloader (Bedrock and similar) has registered the plugin's PSR-4 namespace.
if ( ! \class_exists( Main::class ) ) {
	add_action(
		'admin_notices',
		// phpcs:ignore Universal.FunctionDeclarations.NoLongClosures.ExceedsMaximum
		static function (): void {
			wp_admin_notice(
				wp_kses(
					\sprintf(
						/* translators: %s: composer install command */
						__( 'Please run %s to install the required dependencies.', 'food-with-friends' ),
						'<code>composer install</code>',
					),
					[ 'code' => [] ],
				),
				[ 'type' => 'error' ],
			);
		},
	);
	return;
}

Main::init( __FILE__ );
