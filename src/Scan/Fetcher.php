<?php
/**
 * Loopback fetch of a page, as a scan sees it.
 *
 * @package Accessus
 */

namespace Accessus\Scan;

use Accessus\Capabilities;
use Accessus\Rest\ScanTokenController;

/**
 * Fetches a page from the site itself with a scan token (M2-09), so it renders
 * as it does for the browser scan: logged out, uncached, with the scan
 * headers (Scan\ScanMode).
 *
 * - **Only this site:** URLs on another host are refused, and redirects aren't
 *   followed (the token is for one URL, and a redirect could leave the site),
 *   so the fetch can't be pointed anywhere else.
 * - **Limits:** a 15 s timeout and a 2 MB cap. Larger pages aren't checked.
 * - **Throttle:** at least 1 s between this fetcher's requests, as the
 *   browser queue's default (filter accessus_watchdog_throttle_ms).
 * - **Token:** minted for the watchdog user (watch_user()), who must be able
 *   to run scans; scan mode only ever lowers privilege.
 */
final class Fetcher {

	/** Request timeout, in seconds. */
	public const TIMEOUT = 15;

	/** Largest page fetched, in bytes. */
	public const MAX_BYTES = 2 * 1024 * 1024;

	/** Default time between requests, in milliseconds. */
	public const THROTTLE_MS = 1000;

	/**
	 * Token service.
	 *
	 * @var ScanToken
	 */
	private $tokens;

	/**
	 * HTTP GET, as wp_remote_get().
	 *
	 * @var callable(string, array<string, mixed>): (array<string, mixed>|\WP_Error)
	 */
	private $get;

	/**
	 * Sleeps for microseconds, as usleep().
	 *
	 * @var callable(int): void
	 */
	private $sleep;

	/**
	 * When the last request started, as microtime(true), or 0.
	 *
	 * @var float
	 */
	private $last = 0.0;

	/**
	 * Constructor.
	 *
	 * @param ScanToken                                                                       $tokens Token service.
	 * @param (callable(string, array<string, mixed>): (array<string, mixed>|\WP_Error))|null $get    HTTP GET; defaults to wp_remote_get().
	 * @param (callable(int): void)|null                                                      $sleep  Sleep; defaults to usleep().
	 */
	public function __construct( ScanToken $tokens, ?callable $get = null, ?callable $sleep = null ) {
		$this->tokens = $tokens;
		$this->get    = $get ?? static function ( string $url, array $args ) {
			return wp_remote_get( $url, $args );
		};
		$this->sleep  = $sleep ?? static function ( int $microseconds ): void {
			usleep( $microseconds );
		};
	}

	/**
	 * The user the watchdog's tokens are minted for: the accessus_watchdog_user
	 * filter, or the first user (lowest ID) who can run scans.
	 *
	 * @return int User ID, or 0 when nobody can run scans.
	 */
	public static function watch_user(): int {
		$users = get_users(
			array(
				'capability' => Capabilities::RUN_SCANS,
				'number'     => 1,
				'orderby'    => 'ID',
				'order'      => 'ASC',
				'fields'     => 'ID',
			)
		);
		$user  = (int) ( $users[0] ?? 0 );
		/**
		 * Filters the user the watchdog fetches pages for. They must be able to
		 * run scans; pages still render logged out.
		 *
		 * @param int $user_id User ID.
		 */
		$user = (int) apply_filters( 'accessus_watchdog_user', $user );
		return $user > 0 && Capabilities::can( Capabilities::RUN_SCANS, $user ) ? $user : 0;
	}

	/**
	 * Fetch a page.
	 *
	 * @param string $url       URL on this site.
	 * @param int    $user_id   User the token is minted for (watch_user()).
	 * @param string $isolation Isolation headers to ask for (Site Health's test).
	 * @return array{ok: bool, status: int, html: string, error: string, ms: int, headers: string[]}
	 *               error: foreign_url, no_user, loopback_failed (with the
	 *               message after a colon), redirected, http_<status>, not_html
	 *               or too_large. headers: the response's, as "Name: value"
	 *               lines, for a page that was fetched.
	 */
	public function fetch( string $url, int $user_id, string $isolation = Isolation::NONE ): array {
		if ( ! ScanTokenController::is_same_site( $url, home_url( '/' ) ) ) {
			return self::failure( 'foreign_url' );
		}
		if ( $user_id < 1 ) {
			return self::failure( 'no_user' );
		}

		$this->throttle();
		$started  = microtime( true );
		$response = ( $this->get )(
			ScanMode::scan_url( $url, $this->tokens->mint( $url, $user_id ), $isolation ),
			array(
				'timeout'             => self::TIMEOUT,
				'redirection'         => 0,
				'limit_response_size' => self::MAX_BYTES + 1,
				// As WordPress's own loopback requests (Site Health, cron).
				'sslverify'           => (bool) apply_filters( 'https_local_ssl_verify', false ), // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- Core filter.
				'user-agent'          => 'Accessus-Watchdog/' . ACCESSUS_VERSION . '; ' . home_url( '/' ),
				'headers'             => array( 'Accept' => 'text/html' ),
			)
		);
		$ms       = (int) round( ( microtime( true ) - $started ) * 1000 );

		if ( is_wp_error( $response ) ) {
			return self::failure( 'loopback_failed: ' . substr( $response->get_error_message(), 0, 200 ), 0, $ms );
		}
		$status = (int) wp_remote_retrieve_response_code( $response );
		if ( $status >= 300 && $status < 400 ) {
			return self::failure( 'redirected', $status, $ms );
		}
		if ( $status < 200 || $status >= 300 ) {
			return self::failure( 'http_' . $status, $status, $ms );
		}
		$type = strtolower( (string) wp_remote_retrieve_header( $response, 'content-type' ) );
		if ( '' !== $type && false === strpos( $type, 'html' ) ) {
			return self::failure( 'not_html', $status, $ms );
		}
		$html = (string) wp_remote_retrieve_body( $response );
		if ( strlen( $html ) > self::MAX_BYTES ) {
			return self::failure( 'too_large', $status, $ms );
		}
		return array(
			'ok'      => true,
			'status'  => $status,
			'html'    => $html,
			'error'   => '',
			'ms'      => $ms,
			'headers' => self::header_lines( $response ),
		);
	}

	/**
	 * A response's headers as "Name: value" lines, one per value.
	 *
	 * @param array<string, mixed> $response Response.
	 * @return string[]
	 */
	private static function header_lines( array $response ): array {
		$lines = array();
		foreach ( wp_remote_retrieve_headers( $response ) as $name => $values ) {
			foreach ( (array) $values as $value ) {
				$lines[] = $name . ': ' . $value;
			}
		}
		return $lines;
	}

	/**
	 * Wait until the throttle allows the next request.
	 *
	 * @return void
	 */
	private function throttle(): void {
		/**
		 * Filters the time between the watchdog's requests.
		 *
		 * @param int $ms Milliseconds, 0 or more.
		 */
		$gap  = max( 0, (int) apply_filters( 'accessus_watchdog_throttle_ms', self::THROTTLE_MS ) ) / 1000;
		$wait = $this->last > 0 ? $this->last + $gap - microtime( true ) : 0;
		if ( $wait > 0 ) {
			( $this->sleep )( (int) round( $wait * 1000000 ) );
		}
		$this->last = microtime( true );
	}

	/**
	 * A failed fetch.
	 *
	 * @param string $error  Why.
	 * @param int    $status HTTP status, or 0.
	 * @param int    $ms     Time taken.
	 * @return array{ok: bool, status: int, html: string, error: string, ms: int, headers: string[]}
	 */
	private static function failure( string $error, int $status = 0, int $ms = 0 ): array {
		return array(
			'ok'      => false,
			'status'  => $status,
			'html'    => '',
			'error'   => $error,
			'ms'      => $ms,
			'headers' => array(),
		);
	}
}
