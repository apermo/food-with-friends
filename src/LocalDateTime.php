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
		// PHP only warns about impossible dates such as 31 February and rolls them over. PHP 8.1 always returns an array.
		$errors = DateTimeImmutable::getLastErrors();

		if ( $date === false || ( $errors !== false && $errors['warning_count'] > 0 ) ) {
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

	/**
	 * Formats a timestamp for reading, in the date and time format of the site.
	 *
	 * @param int $timestamp Unix timestamp, 0 for not set.
	 *
	 * @return string
	 */
	public static function display( int $timestamp ): string {
		if ( $timestamp === 0 ) {
			return '';
		}

		return (string) wp_date( get_option( 'date_format' ) . ' ' . get_option( 'time_format' ), $timestamp );
	}
}
