<?php

declare(strict_types=1);

namespace Apermo\FoodWithFriends;

use DateTimeImmutable;

/**
 * Converts between timestamps and `datetime-local` input values in the site timezone.
 */
final class LocalDateTime {

	private const FORMAT = 'Y-m-d\TH:i';

	/**
	 * Parses an input value.
	 *
	 * @param string $value Value of a `datetime-local` input.
	 *
	 * @return int Unix timestamp, 0 if the value is empty or invalid.
	 */
	public static function parse( string $value ): int {
		$date = DateTimeImmutable::createFromFormat( '!' . self::FORMAT, $value, wp_timezone() );

		// PHP rolls impossible dates over, e.g. 31 February becomes 3 March.
		if ( $date === false || $date->format( self::FORMAT ) !== $value ) {
			return 0;
		}

		return $date->getTimestamp();
	}

	/**
	 * Formats a timestamp as input value.
	 *
	 * @param int $timestamp Unix timestamp, 0 for not set.
	 *
	 * @return string
	 */
	public static function format( int $timestamp ): string {
		if ( $timestamp === 0 ) {
			return '';
		}

		return ( new DateTimeImmutable( '@' . $timestamp ) )->setTimezone( wp_timezone() )->format( self::FORMAT );
	}
}
