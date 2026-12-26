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
	 * @param int                    $id             Item ID.
	 * @param int                    $event_id       Event ID.
	 * @param int                    $author_id      ID of the user who added the item.
	 * @param ItemData               $data           Editable fields.
	 * @param array<int, int>        $wants          IDs of the users who want the item.
	 * @param array<int, float|null> $brings         Pledged amounts by user ID, null without a specific amount.
	 * @param array<int, int>        $plus_one_wants IDs of the users whose plus one wants the item.
	 */
	public function __construct( // phpcs:ignore Apermo.CodeQuality.ExcessiveParameterCount.TooMany -- Plain value object.
		public readonly int $id,
		public readonly int $event_id,
		public readonly int $author_id,
		public readonly ItemData $data,
		public readonly array $wants,
		public readonly array $brings,
		public readonly array $plus_one_wants = [],
	) {
	}

	/**
	 * Returns the amount nobody brings yet.
	 *
	 * @return float|null Null if the item has no needed amount.
	 */
	public function missing(): ?float {
		if ( $this->data->amount === null ) {
			return null;
		}

		// A pledge without an amount means "I take care of it".
		if ( \in_array( null, $this->brings, true ) ) {
			return 0.0;
		}

		return \max( 0.0, \round( $this->data->amount - \array_sum( $this->brings ), 3 ) );
	}

	/**
	 * Returns the amount a user brings. A pledge without an amount stands for everything others do not bring.
	 *
	 * @param int $user_id ID of a user who brings the item.
	 *
	 * @return float|null Null if neither the pledge nor the item has an amount.
	 */
	public function share( int $user_id ): ?float {
		$pledged = $this->brings[ $user_id ] ?? null;
		if ( $pledged !== null || $this->data->amount === null ) {
			return $pledged;
		}

		return \max( 0.0, \round( $this->data->amount - \array_sum( $this->brings ), 3 ) );
	}

	/**
	 * Checks whether nothing has to be bought.
	 *
	 * @return bool
	 */
	public function is_covered(): bool {
		return $this->data->amount === null ? $this->brings !== [] : $this->missing() === 0.0;
	}

	/**
	 * Checks whether anyone except the given user and their plus one wants or brings the item.
	 *
	 * @param int             $user_id  User ID.
	 * @param array<int, int> $host_ids IDs of the users who have a plus one. Requests left by removed ones do not count.
	 *
	 * @return bool
	 */
	public function has_responses_of_others( int $user_id, array $host_ids ): bool {
		$plus_one_wants = \array_intersect( $this->plus_one_wants, $host_ids );
		$user_ids       = [ ...$this->wants, ...$plus_one_wants, ...\array_keys( $this->brings ) ];

		return \array_diff( $user_ids, [ $user_id ] ) !== [];
	}
}
