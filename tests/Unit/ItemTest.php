<?php

declare(strict_types=1);

namespace Apermo\FoodWithFriends\Tests\Unit;

use Apermo\FoodWithFriends\Item;
use Apermo\FoodWithFriends\ItemData;
use PHPUnit\Framework\TestCase;

/**
 * Tests for the calculated values of an item.
 */
class ItemTest extends TestCase {

	/**
	 * Verifies pledges reduce the missing amount but never below zero.
	 *
	 * @return void
	 */
	public function test_missing_amount(): void {
		$this->assertSame( 800.0, $this->item( 800.0, [] )->missing() );
		$this->assertSame(
			550.0,
			$this->item(
				800.0,
				[
					1 => 200.0,
					2 => 50.0,
				],
			)->missing(),
		);
		$this->assertSame( 0.0, $this->item( 800.0, [ 1 => 900.0 ] )->missing() );
	}

	/**
	 * Verifies fractions do not leave a rounding rest.
	 *
	 * @return void
	 */
	public function test_missing_amount_has_no_rounding_rest(): void {
		$this->assertSame(
			0.0,
			$this->item(
				0.3,
				[
					1 => 0.1,
					2 => 0.2,
				],
			)->missing(),
		);
		$this->assertSame( 0.1, $this->item( 0.3, [ 1 => 0.2 ] )->missing() );
	}

	/**
	 * Verifies a pledge without an amount covers the whole item.
	 *
	 * @return void
	 */
	public function test_pledge_without_amount_covers_item(): void {
		$this->assertSame( 0.0, $this->item( 800.0, [ 1 => null ] )->missing() );
		$this->assertTrue( $this->item( 800.0, [ 1 => null ] )->is_covered() );
	}

	/**
	 * Verifies a pledge without an amount stands for everything others do not bring.
	 *
	 * @return void
	 */
	public function test_share_of_pledge_without_amount(): void {
		$this->assertSame( 800.0, $this->item( 800.0, [ 1 => null ] )->share( 1 ) );

		$shared = $this->item(
			800.0,
			[
				1 => null,
				2 => 200.0,
			],
		);
		$this->assertSame( 600.0, $shared->share( 1 ) );
		$this->assertSame( 200.0, $shared->share( 2 ) );

		$surplus = $this->item(
			800.0,
			[
				1 => null,
				2 => 900.0,
			],
		);
		$this->assertSame( 0.0, $surplus->share( 1 ) );
		$this->assertNull( $this->item( null, [ 1 => null ] )->share( 1 ) );
		$this->assertSame( 200.0, $this->item( null, [ 1 => 200.0 ] )->share( 1 ) );
	}

	/**
	 * Verifies an item without a needed amount is covered as soon as someone brings it.
	 *
	 * @return void
	 */
	public function test_item_without_amount(): void {
		$this->assertNull( $this->item( null, [] )->missing() );
		$this->assertFalse( $this->item( null, [] )->is_covered() );
		$this->assertTrue( $this->item( null, [ 1 => 200.0 ] )->is_covered() );
	}

	/**
	 * Verifies partial pledges do not cover an item.
	 *
	 * @return void
	 */
	public function test_partly_pledged_item_is_not_covered(): void {
		$this->assertFalse( $this->item( 800.0, [ 1 => 200.0 ] )->is_covered() );
		$this->assertTrue( $this->item( 800.0, [ 1 => 800.0 ] )->is_covered() );
	}

	/**
	 * Verifies only responses of other accounts and their plus ones count as responses of others.
	 *
	 * @return void
	 */
	public function test_responses_of_others_include_their_plus_ones(): void {
		$data = new ItemData( 'Cheese', '', null, '' );

		$this->assertFalse( ( new Item( 1, 1, 1, $data, [], [], [] ) )->has_responses_of_others( 1, [] ) );
		$this->assertFalse( ( new Item( 1, 1, 1, $data, [ 1 ], [ 1 => null ], [ 1 ] ) )->has_responses_of_others( 1, [ 1 ] ) );
		$this->assertTrue( ( new Item( 1, 1, 1, $data, [ 1 ], [], [ 1, 2 ] ) )->has_responses_of_others( 1, [ 1, 2 ] ) );
		$this->assertFalse( ( new Item( 1, 1, 1, $data, [ 1 ], [], [ 1, 2 ] ) )->has_responses_of_others( 1, [ 1 ] ) );
		$this->assertTrue( ( new Item( 1, 1, 1, $data, [ 2 ], [], [] ) )->has_responses_of_others( 1, [] ) );
	}

	/**
	 * Verifies a request of a plus one does not change what is missing.
	 *
	 * @return void
	 */
	public function test_plus_one_does_not_change_the_needed_amount(): void {
		$item = new Item( 1, 1, 1, new ItemData( 'Cheese', '', 800.0, 'g' ), [ 1 ], [ 1 => 200.0 ], [ 1 ] );

		$this->assertSame( 600.0, $item->missing() );
		$this->assertFalse( $item->is_covered() );
	}

	/**
	 * Builds an item.
	 *
	 * @param float|null             $amount Needed amount.
	 * @param array<int, float|null> $brings Pledges.
	 *
	 * @return Item
	 */
	private function item( ?float $amount, array $brings ): Item {
		return new Item( 1, 1, 1, new ItemData( 'Cheese', '', $amount, 'g' ), [], $brings );
	}
}
