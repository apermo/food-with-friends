<?php

declare(strict_types=1);

defined( 'WP_UNINSTALL_PLUGIN' ) || exit();

/**
 * Deletes all plugin data of the current site.
 *
 * @return void
 */
function food_friends_uninstall_site(): void {
	$food_friends_ids = get_posts(
		[
			// The post types are not registered during uninstall, "any" would skip them.
			'post_type'   => [ 'food_friends_item', 'food_friends_event' ],
			'post_status' => [ 'publish', 'future', 'draft', 'pending', 'private', 'trash', 'auto-draft', 'inherit' ],
			'nopaging'    => true,
			'fields'      => 'ids',
		],
	);

	foreach ( $food_friends_ids as $food_friends_id ) {
		wp_delete_post( $food_friends_id, true );
	}

	delete_option( 'food_friends_public_view' );
}

if ( is_multisite() ) {
	foreach ( get_sites(
		[
			'fields' => 'ids',
			'number' => 0,
		],
	) as $food_friends_site_id ) {
		switch_to_blog( $food_friends_site_id );
		food_friends_uninstall_site();
		restore_current_blog();
	}
} else {
	food_friends_uninstall_site();
}
