<?php
/**
 * Limits how often the feedback form can be sent.
 *
 * @package Accessus
 */

namespace Accessus\Feedback;

use Accessus\Options;

/**
 * The feedback form's rate limit (M3-10), with no personal data kept:
 *
 * - **Per connection:** PER_HOUR requests an hour and PER_DAY a day. A
 *   connection is known only by an HMAC of its IP address with a salt that
 *   changes every day (UTC), kept in a transient for a day. Once the salt has
 *   changed, nothing links the hash to the address.
 * - **For the whole site:** SITE_PER_HOUR an hour, so many addresses can't
 *   flood the inbox or the notices.
 * - **Behind a proxy** such as a CDN, every visitor has the proxy's address;
 *   the accessus_feedback_client_ip filter can return the visitor's. The
 *   limits can be changed with accessus_feedback_rate_limit.
 */
final class RateLimit {

	/** Requests a connection may send an hour. */
	public const PER_HOUR = 5;

	/** Requests a connection may send a day. */
	public const PER_DAY = 20;

	/** Requests the whole site takes an hour. */
	public const SITE_PER_HOUR = 60;

	/** Transient name prefix; a hash follows. */
	public const PREFIX = 'accessus_fb_rate_';

	/**
	 * The visitor's IP address.
	 *
	 * @param array<string, mixed> $server $_SERVER.
	 * @return string
	 */
	public static function client_ip( array $server ): string {
		$ip = isset( $server['REMOTE_ADDR'] ) && is_string( $server['REMOTE_ADDR'] ) ? $server['REMOTE_ADDR'] : '';
		/**
		 * Filters the IP address the feedback form's rate limit counts by, for
		 * sites behind a proxy. Return the visitor's address from a header the
		 * proxy sets, and only when the request came through that proxy.
		 *
		 * @param string               $ip     REMOTE_ADDR.
		 * @param array<string, mixed> $server $_SERVER.
		 */
		return (string) apply_filters( 'accessus_feedback_client_ip', $ip, $server );
	}

	/**
	 * Why a request would go over the limit, or '' when it wouldn't.
	 *
	 * @param string $ip  IP address.
	 * @param int    $now Unix time.
	 * @return string '', 'hour', 'day' or 'site'.
	 */
	public function exceeded( string $ip, int $now ): string {
		$limits = self::limits();
		if ( count( self::within( $this->times( 'site', $now ), $now - HOUR_IN_SECONDS ) ) >= $limits['site'] ) {
			return 'site';
		}
		$times = $this->times( $this->key( $ip, $now ), $now );
		if ( count( $times ) >= $limits['day'] ) {
			return 'day';
		}
		if ( count( self::within( $times, $now - HOUR_IN_SECONDS ) ) >= $limits['hour'] ) {
			return 'hour';
		}
		return '';
	}

	/**
	 * The limits: per connection an hour and a day, and for the site an hour.
	 *
	 * @return array{hour: int, day: int, site: int}
	 */
	public static function limits(): array {
		$defaults = array(
			'hour' => self::PER_HOUR,
			'day'  => self::PER_DAY,
			'site' => self::SITE_PER_HOUR,
		);
		/**
		 * Filters the feedback form's rate limits.
		 *
		 * @param array<string, int> $limits Requests per connection an hour (hour) and a day (day), and for the whole site an hour (site).
		 */
		$limits = (array) apply_filters( 'accessus_feedback_rate_limit', $defaults );
		foreach ( $defaults as $key => $value ) {
			$defaults[ $key ] = max( 1, (int) ( $limits[ $key ] ?? $value ) );
		}
		return $defaults;
	}

	/**
	 * Count a request.
	 *
	 * @param string $ip  IP address.
	 * @param int    $now Unix time.
	 * @return void
	 */
	public function record( string $ip, int $now ): void {
		$site   = self::within( $this->times( 'site', $now ), $now - HOUR_IN_SECONDS );
		$site[] = $now;
		set_transient( self::PREFIX . 'site', $site, HOUR_IN_SECONDS );

		$key     = $this->key( $ip, $now );
		$times   = $this->times( $key, $now );
		$times[] = $now;
		set_transient( self::PREFIX . $key, $times, DAY_IN_SECONDS );
	}

	/**
	 * A connection's key: an HMAC of the address with today's salt.
	 *
	 * @param string $ip  IP address.
	 * @param int    $now Unix time.
	 * @return string 32 hex characters.
	 */
	public function key( string $ip, int $now ): string {
		return substr( hash_hmac( 'sha256', $ip, self::salt( $now ) ), 0, 32 );
	}

	/**
	 * Today's salt, made when the day changes.
	 *
	 * @param int $now Unix time.
	 * @return string
	 */
	private static function salt( int $now ): string {
		$day    = gmdate( 'Y-m-d', $now );
		$stored = get_option( Options::FEEDBACK_SALT );
		if ( is_array( $stored ) && ( $stored['day'] ?? '' ) === $day && is_string( $stored['salt'] ?? null ) && '' !== $stored['salt'] ) {
			return $stored['salt'];
		}
		$salt = bin2hex( random_bytes( 32 ) );
		update_option(
			Options::FEEDBACK_SALT,
			array(
				'day'  => $day,
				'salt' => $salt,
			),
			false
		);
		return $salt;
	}

	/**
	 * The times counted under a key today.
	 *
	 * @param string $key Key.
	 * @param int    $now Unix time.
	 * @return int[]
	 */
	private function times( string $key, int $now ): array {
		$times = get_transient( self::PREFIX . $key );
		return self::within( is_array( $times ) ? array_map( 'intval', $times ) : array(), $now - DAY_IN_SECONDS );
	}

	/**
	 * The times after a moment.
	 *
	 * @param int[] $times Unix times.
	 * @param int   $after Unix time.
	 * @return int[]
	 */
	private static function within( array $times, int $after ): array {
		return array_values(
			array_filter(
				$times,
				static function ( int $time ) use ( $after ): bool {
					return $time > $after;
				}
			)
		);
	}
}
