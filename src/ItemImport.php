<?php

declare(strict_types=1);

// phpcs:disable WordPress.Security.EscapeOutput.ExceptionNotEscaped -- Messages are sent as JSON and displayed as text nodes.

namespace Apermo\FoodWithFriends;

/**
 * Reads item lists created by an AI assistant.
 */
final class ItemImport {

	private const MAX_ITEMS  = 200;
	private const MAX_LENGTH = 50_000;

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
		$entries = self::find_entries( $text );

		if ( \count( $entries ) > self::MAX_ITEMS ) {
			throw new InvalidInput(
				/* translators: %d: maximum number of items */
				\sprintf( __( 'Please import at most %d items at once.', 'food-with-friends' ), self::MAX_ITEMS ),
			);
		}

		$items = [];
		foreach ( $entries as $index => $entry ) {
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
				__( 'Rules: "name" is required. "category", "amount" and "unit" are optional. "amount" is the total for everyone, as a plain number greater than zero, not as a text. Use g, kg, ml or l as unit and leave it out for pieces. List every item only once.', 'food-with-friends' ),
			],
		);
	}

	/**
	 * Finds the first item list in a text and ignores everything around it.
	 *
	 * @param string $text Pasted answer.
	 *
	 * @return array<int, mixed>
	 *
	 * @throws InvalidInput If there is no list with at least one entry.
	 */
	private static function find_entries( string $text ): array {
		$length = \strlen( $text );
		if ( $length > self::MAX_LENGTH ) {
			throw new InvalidInput( __( 'The text is too long.', 'food-with-friends' ) );
		}

		$message = __( 'No valid JSON found. Please copy the complete answer or ask the AI to check its JSON.', 'food-with-friends' );
		$offset  = \strcspn( $text, '{[' );

		while ( $offset < $length ) {
			$part    = self::balanced_part( $text, $offset );
			$decoded = \json_decode( $part, true );

			if ( \is_array( $decoded ) ) {
				$entries = $decoded['items'] ?? $decoded;
				if ( self::is_item_list( $entries, isset( $decoded['items'] ) ) ) {
					return $entries;
				}
				if ( ! \array_is_list( $decoded ) ) {
					$message = __( 'The JSON contains no items in the expected format.', 'food-with-friends' );
				}
				$offset += \strlen( $part );
			} elseif ( \preg_match( '/\G[{\[]\s*["{\[]/', $text, $matches, 0, $offset ) === 1 ) {
				// Broken JSON. Lists within it may be readable, but would only be a part of the items.
				break;
			} else {
				$offset++;
			}

			$offset += \strcspn( $text, '{[', $offset );
		}

		throw new InvalidInput( $message );
	}

	/**
	 * Checks whether a decoded value is a list of items.
	 *
	 * @param mixed $entries    Decoded value.
	 * @param bool  $is_labeled Whether it was found under "items". Other lists may be part of the text, e.g. "[1]".
	 *
	 * @return bool
	 *
	 * @phpstan-assert-if-true list<mixed> $entries
	 */
	private static function is_item_list( mixed $entries, bool $is_labeled ): bool {
		return \is_array( $entries )
			&& $entries !== []
			&& \array_is_list( $entries )
			&& ( $is_labeled || \is_array( $entries[0] ) );
	}

	/**
	 * Returns the part of a text from an opening bracket to the matching closing one.
	 *
	 * @param string $text   Text.
	 * @param int    $offset Position of the opening bracket.
	 *
	 * @return string Empty if the bracket is never closed.
	 */
	private static function balanced_part( string $text, int $offset ): string {
		$depth = 0;

		// Matches complete strings first, so brackets within them are not counted.
		\preg_match_all( '/"(?:[^"\\\\]|\\\\.)*+"|[{}\[\]]/s', $text, $matches, \PREG_OFFSET_CAPTURE, $offset );
		foreach ( $matches[0] as [ $token, $position ] ) {
			if ( $token === '{' || $token === '[' ) {
				$depth++;
			} elseif ( $token === '}' || $token === ']' ) {
				$depth--;
			}

			if ( $depth === 0 ) {
				return \substr( $text, $offset, $position + 1 - $offset );
			}
		}

		return '';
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

			// "1.000" is one or one thousand, depending on the language the AI answered in.
			$amount = $entry['amount'] ?? null;
			if ( \is_string( $amount ) && \preg_match( '/^[1-9]\d{0,2}([.,]\d{3})+$/', \trim( $amount ) ) === 1 ) {
				throw new InvalidInput( __( 'Please write the amount without thousands separators.', 'food-with-friends' ) );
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
		$name = \trim( (string) \preg_replace( '/\s+/u', ' ', $name ) );

		// WordPress runs without mbstring and does not replace this function. Then only A-Z are compared regardless of case.
		return \function_exists( 'mb_strtolower' ) ? \mb_strtolower( $name, 'UTF-8' ) : \strtolower( $name );
	}
}
