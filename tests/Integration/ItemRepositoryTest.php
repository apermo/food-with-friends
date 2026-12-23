<?php

declare(strict_types=1);

namespace Apermo\FoodWithFriends\Tests\Integration;

use Apermo\FoodWithFriends\EventPostType;
use Apermo\FoodWithFriends\Item;
use Apermo\FoodWithFriends\ItemData;
use Apermo\FoodWithFriends\ItemRepository;
use WP_UnitTestCase;

/**
 * Tests for storing items and responses.
 */
class ItemRepositoryTest extends WP_UnitTestCase {

	/**
	 * Repository under test.
	 *
	 * @var ItemRepository
	 */
	private ItemRepository $items;

	/**
	 * Event the items belong to.
	 *
	 * @var int
	 */
	private int $event_id;

	/**
	 * Creates an event.
	 *
	 * @return void
	 */
	public function set_up(): void {
		parent::set_up();
		$this->items    = new ItemRepository();
		$this->event_id = self::factory()->post->create( [ 'post_type' => EventPostType::NAME ] );
	}

	/**
	 * Verifies an item is stored with all fields.
	 *
	 * @return void
	 */
	public function test_creates_and_finds_item(): void {
		$author = self::factory()->user->create();
		$id     = $this->items->create( $this->event_id, new ItemData( 'Cheese', 'Dairy', 0.5, 'kg' ), $author );
		$item   = $this->items->find( $id );

		$this->assertInstanceOf( Item::class, $item );
		$this->assertSame( $this->event_id, $item->event_id );
		$this->assertSame( 'Cheese', $item->data->name );
		$this->assertSame( 'Dairy', $item->data->category );
		$this->assertSame( 0.5, $item->data->amount );
		$this->assertSame( 'kg', $item->data->unit );
		$this->assertSame( $author, $item->author_id );
		$this->assertSame( [], $item->wants );
		$this->assertSame( [], $item->brings );
	}

	/**
	 * Verifies special characters survive, also for users without unfiltered HTML.
	 *
	 * @return void
	 */
	public function test_special_characters_are_kept(): void {
		wp_set_current_user( self::factory()->user->create( [ 'role' => 'subscriber' ] ) );
		kses_init();
		$id   = $this->items->create( $this->event_id, new ItemData( 'Salt & "Pepper" \\ Käse', 'A & B \\', null, '' ), 1 );
		$item = $this->items->find( $id );
		kses_remove_filters();

		$this->assertSame( 'Salt & "Pepper" \\ Käse', $item?->data->name );
		$this->assertSame( 'A & B \\', $item?->data->category );
	}

	/**
	 * Verifies a less-than sign survives sanitizing and storing in every text field.
	 *
	 * @return void
	 */
	public function test_less_than_sign_is_kept(): void {
		$input = [
			'name'     => 'Eggs < 5 min',
			'category' => 'Cooked < 5 min',
			'unit'     => '< kg',
		];
		$item  = $this->items->find( $this->items->create( $this->event_id, ItemData::from_input( $input ), 1 ) );

		$this->assertSame( 'Eggs < 5 min', $item?->data->name );
		$this->assertSame( 'Cooked < 5 min', $item?->data->category );
		$this->assertSame( '< kg', $item?->data->unit );
	}

	/**
	 * Verifies the latest pledge counts if simultaneous requests stored two.
	 *
	 * @return void
	 */
	public function test_latest_duplicate_pledge_counts(): void {
		$id = $this->create_item();
		add_post_meta( $id, '_food_friends_bring_5', '100' );
		add_post_meta( $id, '_food_friends_bring_5', '250' );

		$this->assertSame( [ 5 => 250.0 ], $this->items->find( $id )?->brings );
	}

	/**
	 * Verifies items and responses of others stay when a user is deleted from the network.
	 *
	 * @group ms-required
	 *
	 * @return void
	 */
	public function test_items_survive_network_user_deletion(): void {
		if ( ! is_multisite() ) {
			$this->markTestSkipped( 'Multisite only.' );
		}

		$user_id = self::factory()->user->create();
		$id      = $this->items->create( $this->event_id, new ItemData( 'Cheese', '', 400.0, 'g' ), $user_id );
		$this->items->set_bring( $id, $user_id, 200.0 );
		$this->items->set_bring( $id, 1, 100.0 );

		wpmu_delete_user( $user_id );
		$item = $this->items->find( $id );

		$this->assertSame( [ 1 => 100.0 ], $item?->brings );
		$this->assertSame( 0, $item?->author_id );
	}

	/**
	 * Verifies an update replaces fields but keeps responses.
	 *
	 * @return void
	 */
	public function test_update_keeps_responses(): void {
		$id = $this->create_item();
		$this->items->set_want( $id, 5 );
		$this->items->update( $id, new ItemData( 'Shrimps', '', null, '' ) );
		$item = $this->items->find( $id );

		$this->assertSame( 'Shrimps', $item?->data->name );
		$this->assertNull( $item?->data->amount );
		$this->assertSame( [ 5 ], $item?->wants );
	}

	/**
	 * Verifies responses of different users do not affect each other.
	 *
	 * @return void
	 */
	public function test_responses_are_independent(): void {
		$id = $this->create_item();
		$this->items->set_want( $id, 5 );
		$this->items->set_want( $id, 6 );
		$this->items->set_bring( $id, 5, 200.0 );
		$this->items->set_bring( $id, 6, null );
		$this->items->remove_want( $id, 5 );
		$item = $this->items->find( $id );

		$this->assertSame( [ 6 ], $item?->wants );
		$this->assertSame(
			[
				5 => 200.0,
				6 => null,
			],
			$item?->brings,
		);

		$this->items->remove_bring( $id, 5 );
		$this->assertSame( [ 6 => null ], $this->items->find( $id )?->brings );
	}

	/**
	 * Verifies a repeated response replaces the earlier one.
	 *
	 * @return void
	 */
	public function test_user_responds_once_per_type(): void {
		$id = $this->create_item();
		$this->items->set_want( $id, 5 );
		$this->items->set_want( $id, 5 );
		$this->items->set_bring( $id, 5, 100.0 );
		$this->items->set_bring( $id, 5, 250.0 );
		$item = $this->items->find( $id );

		$this->assertSame( [ 5 ], $item?->wants );
		$this->assertSame( [ 5 => 250.0 ], $item?->brings );
	}

	/**
	 * Verifies only the items of the given event are listed.
	 *
	 * @return void
	 */
	public function test_lists_items_of_event(): void {
		$other = self::factory()->post->create( [ 'post_type' => EventPostType::NAME ] );
		$first = $this->create_item();
		$this->items->create( $other, new ItemData( 'Other', '', null, '' ), 1 );
		$second = $this->create_item();

		$ids = \array_map( static fn ( Item $item ): int => $item->id, $this->items->all( $this->event_id ) );

		$this->assertSame( [ $first, $second ], $ids );
	}

	/**
	 * Verifies an item can be deleted and other posts cannot.
	 *
	 * @return void
	 */
	public function test_deletes_only_items(): void {
		$id = $this->create_item();

		$this->items->delete( $id );
		$this->items->delete( $this->event_id );

		$this->assertNull( $this->items->find( $id ) );
		$this->assertNotNull( get_post( $this->event_id ) );
		$this->assertNull( $this->items->find( $this->event_id ) );
	}

	/**
	 * Verifies items are kept in the trash and removed with the event.
	 *
	 * @return void
	 */
	public function test_items_are_deleted_with_event(): void {
		$id = $this->create_item();

		wp_trash_post( $this->event_id );
		$this->assertNotNull( $this->items->find( $id ) );

		wp_delete_post( $this->event_id, true );
		$this->assertNull( $this->items->find( $id ) );
	}

	/**
	 * Verifies pledges of deleted users are removed while their items stay.
	 *
	 * @return void
	 */
	public function test_responses_are_deleted_with_user(): void {
		$user_id = self::factory()->user->create();
		$id      = $this->items->create( $this->event_id, new ItemData( 'Cheese', '', 400.0, 'g' ), $user_id );
		$this->items->set_want( $id, $user_id );
		$this->items->set_bring( $id, $user_id, 200.0 );
		$this->items->set_bring( $id, 1, 100.0 );

		if ( is_multisite() ) {
			remove_user_from_blog( $user_id );
		} else {
			wp_delete_user( $user_id );
		}
		$item = $this->items->find( $id );

		$this->assertSame( [], $item?->wants );
		$this->assertSame( [ 1 => 100.0 ], $item?->brings );
	}

	/**
	 * Creates an item.
	 *
	 * @return int
	 */
	private function create_item(): int {
		return $this->items->create( $this->event_id, new ItemData( 'Cheese', 'Dairy', 800.0, 'g' ), 1 );
	}
}
