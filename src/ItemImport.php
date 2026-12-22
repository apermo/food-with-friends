<?php

declare(strict_types=1);

namespace Apermo\FoodWithFriends;

/**
 * Reads item lists created by an AI assistant.
 */
final class ItemImport {

	private const MAX_ITEMS = 200;

	/**
	 * Reads all items, or none if one of them is not usable.
	 *
	 * @param string $text Pasted answer, may contain text around the JSON.
	 *
	 * @return array<int, ItemData>
	 *
	 * @throws InvalidInput If the text contains no usable list.
	 */
	public static function parse( string $text ): array {
		$decoded = self::decode( $text );
		$entries = \array_is_list( $decoded ) ? $decoded : ( $decoded['items'] ?? null );

		if ( ! \is_array( $entries ) || $entries === [] ) {
			throw new InvalidInput( __( 'The JSON contains no items.', 'food-with-friends' ) );
		}

		if ( \count( $entries ) > self::MAX_ITEMS ) {
			throw new InvalidInput(
				/* translators: %d: maximum number of items */
				\sprintf( __( 'Please import at most %d items at once.', 'food-with-friends' ), self::MAX_ITEMS ),
			);
		}

		$items = [];
		foreach ( \array_values( $entries ) as $index => $entry ) {
			$items[] = self::parse_entry( $entry, $index + 1 );
		}

		return $items;
	}

	/**
	 * Finds items that already exist or are repeated within the list.
	 *
	 * @param array<int, ItemData> $items    Imported items.
	 * @param array<int, string>   $existing Names of the existing items.
	 *
	 * @return array<int, bool> Whether the item at the same position is a duplicate.
	 */
	public static function find_duplicates( array $items, array $existing ): array {
		$known      = \array_map( [ self::class, 'normalize' ], $existing );
		$duplicates = [];

		foreach ( $items as $item ) {
			$name         = self::normalize( $item->name );
			$duplicates[] = \in_array( $name, $known, true );
			$known[]      = $name;
		}

		return $duplicates;
	}

	/**
	 * Creates the prompt that makes an AI assistant answer in the expected format.
	 *
	 * @param Event $event Event to plan for.
	 *
	 * @return string
	 */
	public static function prompt( Event $event ): string {
		$people = \max( 1, $event->people() );
		$format = <<<'JSON'
{
  "items": [
    { "name": "Raclette cheese", "category": "Cheese", "amount": 800, "unit": "g" },
    { "name": "Pickled onions", "category": "Sides" }
  ]
}
JSON;

		return \implode(
			"\n\n",
			[
				\sprintf(
					/* translators: 1: event title, 2: number of people */
					_n(
						'Create a shopping list with the basic items for "%1$s" for %2$d person.',
						'Create a shopping list with the basic items for "%1$s" for %2$d people.',
						$people,
						'food-with-friends',
					),
					wp_specialchars_decode( $event->post->post_title, \ENT_QUOTES ),
					$people,
				),
				__( 'Answer only with JSON in exactly this format:', 'food-with-friends' ),
				$format,
				__( 'Rules: "name" is required. "category", "amount" and "unit" are optional. "amount" is the total for everyone, as a number greater than zero. Use g, kg, ml or l as unit and leave it out for pieces. List every item only once.', 'food-with-friends' ),
			],
		);
	}

	/**
	 * Finds and decodes the JSON in a text.
	 *
	 * @param string $text Pasted answer.
	 *
	 * @return array<mixed>
	 *
	 * @throws InvalidInput If there is no valid JSON.
	 */
	private static function decode( string $text ): array {
		$candidates = [ \trim( $text ) ];
		if ( \preg_match( '/```\w*\s*(.*?)```/s', $text, $matches ) === 1 ) {
			$candidates[] = $matches[1];
		}
		if ( \preg_match( '/\{.*\}|\[.*\]/s', $text, $matches ) === 1 ) {
			$candidates[] = $matches[0];
		}

		foreach ( $candidates as $candidate ) {
			$decoded = \json_decode( $candidate, true );
			if ( \is_array( $decoded ) ) {
				return $decoded;
			}
		}

		throw new InvalidInput(
			__( 'No valid JSON found. Please copy the complete answer of the AI.', 'food-with-friends' ),
		);
	}

	/**
	 * Reads one entry and names it in case of an error.
	 *
	 * @param mixed $entry    Decoded entry.
	 * @param int   $position Position in the list, starting at 1.
	 *
	 * @return ItemData
	 *
	 * @throws InvalidInput If the entry is not usable.
	 */
	private static function parse_entry( mixed $entry, int $position ): ItemData {
		try {
			if ( ! \is_array( $entry ) ) {
				throw new InvalidInput( __( 'The name is missing.', 'food-with-friends' ) );
			}

			return ItemData::from_input( $entry );
		} catch ( InvalidInput $exception ) {
			$name  = \is_array( $entry ) ? ( $entry['name'] ?? '' ) : '';
			$label = \is_string( $name ) && $name !== '' ? "$position ($name)" : (string) $position;

			throw new InvalidInput(
				/* translators: 1: position and name of the entry, 2: error message */
				\sprintf( __( 'Entry %1$s: %2$s', 'food-with-friends' ), $label, $exception->getMessage() ),
				0,
				$exception,
			);
		}
	}

	/**
	 * Reduces a name to what matters for comparing.
	 *
	 * @param string $name Item name.
	 *
	 * @return string
	 */
	private static function normalize( string $name ): string {
		return \mb_strtolower( \trim( (string) \preg_replace( '/\s+/u', ' ', $name ) ) );
	}
}
