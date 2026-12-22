<?php

declare(strict_types=1);

namespace Apermo\FoodWithFriends;

/**
 * Represents a stored item with its responses.
 */
final class Item {

	/**
	 * Collects the stored values.
	 *
	 * @param int                    $id        Item ID.
	 * @param int                    $event_id  Event ID.
	 * @param int                    $author_id ID of the user who added the item.
	 * @param ItemData               $data      Editable fields.
	 * @param array<int, int>        $wants     IDs of the users who want the item.
	 * @param array<int, float|null> $brings    Pledged amounts by user ID, null without a specific amount.
	 */
	public function __construct(
		public readonly int $id,
		public readonly int $event_id,
		public readonly int $author_id,
		public readonly ItemData $data,
		public readonly array $wants,
		public readonly array $brings,
	) {
	}
}
