<?php

declare(strict_types=1);

namespace Apermo\FoodWithFriends\Tests\Unit;

use Apermo\FoodWithFriends\LocalDateTime;
use Brain\Monkey;
use Brain\Monkey\Functions;
use DateTimeZone;
use PHPUnit\Framework\TestCase;

/**
 * Tests for the LocalDateTime class.
 */
class LocalDateTimeTest extends TestCase {

	/**
	 * Sets up Brain Monkey with a site timezone.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		parent::setUp();
		Monkey\setUp();
		Functions\when( 'wp_timezone' )->justReturn( new DateTimeZone( 'Europe/Berlin' ) );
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
	 * Verifies local input is read in the site timezone.
	 *
	 * @return void
	 */
	public function test_parses_input_in_site_timezone(): void {
		$this->assertSame( \gmmktime( 18, 0, 0, 12, 31, 2026 ), LocalDateTime::parse( '2026-12-31T19:00' ) );
	}

	/**
	 * Verifies a parsed value is formatted back to the same input.
	 *
	 * @return void
	 */
	public function test_format_reverses_parse(): void {
		$this->assertSame( '2026-07-01T19:30', LocalDateTime::format( LocalDateTime::parse( '2026-07-01T19:30' ) ) );
		$this->assertSame( '', LocalDateTime::format( 0 ) );
	}

	/**
	 * Verifies unusable input is treated as not set.
	 *
	 * @return void
	 */
	public function test_rejects_invalid_input(): void {
		foreach ( [ '', 'tomorrow', '2026-02-31T10:00', '2026-12-31', '2026-12-31T25:00' ] as $input ) {
			$this->assertSame( 0, LocalDateTime::parse( $input ), $input );
		}
	}

	/**
	 * Verifies a time skipped by the switch to summer time moves forward instead of being lost.
	 *
	 * @return void
	 */
	public function test_skipped_hour_moves_forward(): void {
		$this->assertSame( '2027-03-28T03:30', LocalDateTime::format( LocalDateTime::parse( '2027-03-28T02:30' ) ) );
	}
}
