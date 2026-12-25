<?php
/**
 * Date formatting for REST responses.
 *
 * @package Accessus
 */

namespace Accessus\Rest;

/**
 * Converts stored UTC DATETIME values to RFC 3339 strings.
 */
final class Dates {

	/**
	 * Convert a UTC MySQL DATETIME to RFC 3339, e.g. 2026-10-25T12:00:00+00:00.
	 *
	 * @param mixed $mysql_utc DATETIME string, or null.
	 * @return string|null Null for empty or zero dates.
	 */
	public static function to_rfc3339( $mysql_utc ): ?string {
		if ( ! is_string( $mysql_utc ) || '' === $mysql_utc || 0 === strpos( $mysql_utc, '0000-00-00' ) ) {
			return null;
		}

		$date = \DateTimeImmutable::createFromFormat( 'Y-m-d H:i:s', $mysql_utc, new \DateTimeZone( 'UTC' ) );
		return $date ? $date->format( DATE_RFC3339 ) : null;
	}
}
