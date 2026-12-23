<?php

declare(strict_types=1);

// phpcs:disable WordPress.Security.EscapeOutput.ExceptionNotEscaped -- Messages are sent as JSON and displayed as text nodes.

namespace Apermo\FoodWithFriends;

/**
 * Holds the editable fields of an item.
 */
final class ItemData {

	private const MAX_LENGTH = 100;

	/**
	 * Collects the fields.
	 *
	 * @param string     $name     Item name.
	 * @param string     $category Category, empty for none.
	 * @param float|null $amount   Needed amount, null if not specified.
	 * @param string     $unit     Unit of all amounts of the item, empty for pieces.
	 */
	public function __construct(
		public readonly string $name,
		public readonly string $category,
		public readonly ?float $amount,
		public readonly string $unit,
	) {
	}

	/**
	 * Validates and sanitizes user input.
	 *
	 * @param array<mixed> $input Raw input.
	 *
	 * @return self
	 *
	 * @throws InvalidInput If a field is not usable.
	 */
	public static function from_input( array $input ): self {
		$name = self::parse_text( $input['name'] ?? null, __( 'Name', 'food-with-friends' ) );

		if ( $name === '' ) {
			throw new InvalidInput( __( 'The name is missing.', 'food-with-friends' ) );
		}

		return new self(
			$name,
			self::parse_text( $input['category'] ?? null, __( 'Category', 'food-with-friends' ) ),
			self::parse_amount( $input['amount'] ?? null ),
			self::parse_text( $input['unit'] ?? null, __( 'Unit', 'food-with-friends' ) ),
		);
	}

	/**
	 * Validates an optional amount.
	 *
	 * @param mixed $value Raw amount, accepts a decimal comma.
	 *
	 * @return float|null
	 *
	 * @throws InvalidInput If the amount is not a positive number.
	 */
	public static function parse_amount( mixed $value ): ?float {
		if ( $value === null || $value === '' ) {
			return null;
		}

		// "1.000" and "1,250" are one or one thousand, depending on the language. "0.500" can only be a fraction.
		if ( \is_string( $value ) && \preg_match( '/^(?!0*[.,]).*[.,]\d\d0$/', \trim( $value ) ) === 1 ) {
			throw new InvalidInput( __( 'Please write the amount without thousands separators.', 'food-with-friends' ) );
		}

		$number = \is_string( $value ) ? \str_replace( ',', '.', \trim( $value ) ) : $value;

		// Three decimals are enough to turn grams into kilograms, more would only show up as rounding errors.
		$amount = \is_numeric( $number ) ? \round( (float) $number, 3 ) : 0.0;

		if ( $amount <= 0 || ! \is_finite( $amount ) ) {
			throw new InvalidInput( __( 'The amount must be a number greater than zero.', 'food-with-friends' ) );
		}

		return $amount;
	}

	/**
	 * Sanitizes an optional text.
	 *
	 * @param mixed  $value Raw text.
	 * @param string $label Field label for the error message.
	 *
	 * @return string
	 *
	 * @throws InvalidInput If the value is not a text or too long.
	 */
	private static function parse_text( mixed $value, string $label ): string {
		if ( $value === null ) {
			return '';
		}

		if ( ! \is_string( $value ) ) {
			/* translators: %s: field label */
			throw new InvalidInput( \sprintf( __( '%s must be a text.', 'food-with-friends' ), $label ) );
		}

		// WordPress encodes a single "<". Texts are stored as entered and escaped on output.
		$text = \str_replace( '&lt;', '<', sanitize_text_field( $value ) );

		if ( \mb_strlen( $text ) > self::MAX_LENGTH ) {
			throw new InvalidInput(
				/* translators: 1: field label, 2: maximum number of characters */
				\sprintf( __( '%1$s must not be longer than %2$d characters.', 'food-with-friends' ), $label, self::MAX_LENGTH ),
			);
		}

		return $text;
	}
}
