<?php

declare(strict_types=1);

namespace Apermo\FoodWithFriends\Tests\Unit;

use Apermo\FoodWithFriends\EventPostType;
use Apermo\FoodWithFriends\Main;
use Brain\Monkey;
use Brain\Monkey\Functions;
use Mockery;
use PHPUnit\Framework\TestCase;

/**
 * Tests for the Main class.
 */
class MainTest extends TestCase {

	/**
	 * Sets up Brain Monkey.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		parent::setUp();
		Monkey\setUp();
	}

	/**
	 * Tears down Brain Monkey.
	 *
	 * @return void
	 */
	protected function tearDown(): void {
		Monkey\tearDown();
		parent::tearDown();
	}

	/**
	 * Verifies init registers activation and deactivation hooks.
	 *
	 * @return void
	 */
	public function test_init_registers_hooks(): void {
		$file = '/tmp/plugin.php';

		Functions\expect( 'register_activation_hook' )
			->once()
			->with( $file, [ Main::class, 'activate' ] );

		Functions\expect( 'register_deactivation_hook' )
			->once()
			->with( $file, [ Main::class, 'deactivate' ] );

		Functions\expect( 'add_action' )
			->once()
			->with( 'plugins_loaded', [ Main::class, 'boot' ] );

		Main::init( $file );
	}

	/**
	 * Verifies init stores the plugin file path.
	 *
	 * @return void
	 */
	public function test_init_stores_file_path(): void {
		$file = '/tmp/plugin.php';

		Functions\stubs(
			[
				'register_activation_hook',
				'register_deactivation_hook',
				'add_action',
			],
		);

		Main::init( $file );

		$this->assertSame( $file, Main::file() );
	}

	/**
	 * Verifies activation makes the event URLs available.
	 *
	 * @return void
	 */
	public function test_activate_flushes_rewrite_rules(): void {
		Functions\stubs( [ '__' => null ] );
		Functions\expect( 'register_post_type' )->once()->with( EventPostType::NAME, Mockery::type( 'array' ) );
		Functions\expect( 'flush_rewrite_rules' )->once();

		Main::activate();
		$this->addToAssertionCount( 2 );
	}

	/**
	 * Verifies deactivation removes the event URLs.
	 *
	 * @return void
	 */
	public function test_deactivate_flushes_rewrite_rules(): void {
		Functions\expect( 'unregister_post_type' )->once()->with( EventPostType::NAME );
		Functions\expect( 'flush_rewrite_rules' )->once();

		Main::deactivate();
		$this->addToAssertionCount( 2 );
	}

	/**
	 * Verifies boot registers the post type.
	 *
	 * @return void
	 */
	public function test_boot_registers_post_type(): void {
		Main::boot();

		$this->assertNotFalse( has_action( 'init', [ EventPostType::class, 'register' ] ) );
	}
}
