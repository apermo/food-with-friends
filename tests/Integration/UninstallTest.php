<?php

declare(strict_types=1);

namespace Apermo\FoodWithFriends\Tests\Integration;

use Apermo\FoodWithFriends\Event;
use Apermo\FoodWithFriends\EventPostType;
use Apermo\FoodWithFriends\ItemData;
use Apermo\FoodWithFriends\ItemRepository;
use Apermo\FoodWithFriends\Settings;
use WP_UnitTestCase;

/**
 * Tests for the uninstall script.
 */
class UninstallTest extends WP_UnitTestCase {

	/**
	 * Verifies all plugin data is removed and other content stays.
	 *
	 * @return void
	 */
	public function test_uninstall_removes_only_plugin_data(): void {
		$post_id  = self::factory()->post->create();
		$event_id = self::factory()->post->create( [ 'post_type' => EventPostType::NAME ] );
		$trash_id = self::factory()->post->create( [ 'post_type' => EventPostType::NAME ] );
		$item_id  = ( new ItemRepository() )->create( $event_id, new ItemData( 'Cheese', '', null, '' ), 1 );
		Event::find( $event_id )?->set_plus_one( 1, 'Ben' );
		wp_trash_post( $trash_id );
		update_option( Settings::PUBLIC_VIEW, true, false );
		unregister_post_type( EventPostType::NAME );
		unregister_post_type( ItemRepository::POST_TYPE );

		// phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedConstantFound -- Defined by core.
		\defined( 'WP_UNINSTALL_PLUGIN' ) || \define( 'WP_UNINSTALL_PLUGIN', 'food-with-friends/plugin.php' );
		require \dirname( __DIR__, 2 ) . '/uninstall.php';

		EventPostType::register();
		ItemRepository::register();

		$this->assertFalse( get_option( Settings::PUBLIC_VIEW, false ) );
		$this->assertNotNull( get_post( $post_id ) );
		$this->assertNull( get_post( $event_id ) );
		$this->assertNull( get_post( $trash_id ) );
		$this->assertSame( [], get_post_meta( $event_id ) );
		$this->assertNull( get_post( $item_id ) );
	}
}
