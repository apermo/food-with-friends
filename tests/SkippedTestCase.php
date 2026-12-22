<?php

declare(strict_types=1);

namespace Apermo\FoodWithFriends\Tests;

use PHPUnit\Framework\TestCase;

/**
 * Replaces WP_UnitTestCase to skip integration tests when the WordPress test suite is not available.
 */
abstract class SkippedTestCase extends TestCase {

	/**
	 * Skips the test.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		$this->markTestSkipped( 'WordPress test suite not available, see CLAUDE.md.' );
	}
}
