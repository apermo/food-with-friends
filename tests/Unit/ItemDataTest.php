<?php

declare(strict_types=1);

namespace Apermo\FoodWithFriends\Tests\Unit;

use Apermo\FoodWithFriends\InvalidInput;
use Apermo\FoodWithFriends\ItemData;
use Brain\Monkey;
use Brain\Monkey\Functions;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * Tests for the ItemData class.
 */
class ItemDataTest extends TestCase {

	/**
	 * Provides unusable items.
	 *
	 * @return iterable<string, array{array<string, mixed>}>
	 */
	public static function provide_invalid_input(): iterable {
		yield 'no name' => [ [ 'amount' => 1 ] ];
		yield 'blank name' => [ [ 'name' => '  ' ] ];
		yield 'only markup' => [ [ 'name' => '<b></b>' ] ];
		yield 'name is a list' => [ [ 'name' => [ 'Cheese' ] ] ];
		yield 'name too long' => [ [ 'name' => \str_repeat( 'ä', 101 ) ] ];
		yield 'category is a list' => [ [ 'name' => 'Cheese' ] + [ 'category' => [] ] ];
	}

	/**
	 * Provides unusable amounts.
	 *
	 * @return iterable<string, array{mixed}>
	 */
	public static function provide_invalid_amounts(): iterable {
		yield 'zero' => [ 0 ];
		yield 'negative' => [ -1 ];
		yield 'rounded to zero' => [ 0.0004 ];
		yield 'text' => [ 'some' ];
		yield 'infinite' => [ '1e999' ];
		yield 'thousands separator' => [ '1.000,5' ];
		yield 'one thousand in English' => [ '1,000' ];
		yield 'one thousand in German' => [ '1.000' ];
		yield 'ambiguous' => [ '1.250' ];
		yield 'ambiguous with zero before separator' => [ '10.500' ];
		yield 'boolean' => [ true ];
	}

	/**
	 * Sets up Brain Monkey.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		parent::setUp();
		Monkey\setUp();
		Functions\stubs(
			[
				'__'                  => null,
				'sanitize_text_field' => static fn ( string $text ): string => \trim( (string) \preg_replace( '/<[^>]*>/', '', $text ) ),
			],
		);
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
	 * Verifies all fields are read and sanitized.
	 *
	 * @return void
	 */
	public function test_reads_all_fields(): void {
		$data = ItemData::from_input(
			[
				'name'     => ' <b>Raclette cheese</b> ',
				'category' => 'Cheese',
				'amount'   => 800,
				'unit'     => 'g',
			],
		);

		$this->assertEquals( new ItemData( 'Raclette cheese', 'Cheese', 800.0, 'g' ), $data );
	}

	/**
	 * Verifies only the name is required.
	 *
	 * @return void
	 */
	public function test_optional_fields_can_be_missing(): void {
		$this->assertEquals( new ItemData( 'Onions', '', null, '' ), ItemData::from_input( [ 'name' => 'Onions' ] ) );
	}

	/**
	 * Verifies empty values and null mean the same as missing.
	 *
	 * @return void
	 */
	public function test_empty_optional_fields_are_accepted(): void {
		$data = ItemData::from_input(
			[
				'name'     => 'Onions',
				'category' => null,
				'amount'   => '',
				'unit'     => null,
			],
		);

		$this->assertEquals( new ItemData( 'Onions', '', null, '' ), $data );
	}

	/**
	 * Verifies a decimal comma is accepted.
	 *
	 * @return void
	 */
	public function test_amount_accepts_decimal_comma(): void {
		$this->assertSame( 0.5, ItemData::parse_amount( '0,5' ) );
		$this->assertSame( 1.25, ItemData::parse_amount( '1.25' ) );
		$this->assertSame( 1.125, ItemData::parse_amount( '1.125' ) );
		$this->assertSame( 1000.0, ItemData::parse_amount( '1000' ) );
		$this->assertSame( 0.5, ItemData::parse_amount( '0.500' ) );
		$this->assertSame( 0.5, ItemData::parse_amount( '0,500' ) );
		$this->assertSame( 0.01, ItemData::parse_amount( '0.010' ) );
		$this->assertSame( 0.333, ItemData::parse_amount( 0.33333 ) );
	}

	/**
	 * Verifies unusable items are rejected.
	 *
	 * @param array<string, mixed> $input Item input.
	 *
	 * @return void
	 */
	#[DataProvider( 'provide_invalid_input' )]
	public function test_rejects_invalid_input( array $input ): void {
		$this->expectException( InvalidInput::class );
		ItemData::from_input( $input );
	}

	/**
	 * Verifies unusable amounts are rejected.
	 *
	 * @param mixed $amount Raw amount.
	 *
	 * @return void
	 */
	#[DataProvider( 'provide_invalid_amounts' )]
	public function test_rejects_invalid_amounts( mixed $amount ): void {
		$this->expectException( InvalidInput::class );
		ItemData::parse_amount( $amount );
	}
}
