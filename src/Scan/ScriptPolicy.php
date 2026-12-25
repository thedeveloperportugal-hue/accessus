<?php
/**
 * Script policy for scan responses.
 *
 * @package Accessus
 */

namespace Accessus\Scan;

use Accessus\Options;

/**
 * During a scan the page runs in a frame that shares the admin's origin, with
 * the admin's cookies (M1-24 finding S3). Scan mode sends one more CSP so that
 * only the site's own scripts run: scripts from other hosts, which sites often
 * serve only to visitors (ads, chat, trackers), can't act as the admin.
 * Trusted hosts (a setting, and the accessus_scan_script_hosts filter) are allowed
 * too. Inline scripts stay allowed, so the site's own pages render as usual.
 *
 * The browser enforces every CSP it gets, so this policy can only restrict the
 * site's own. Decision and evidence: docs/dev/spikes/m2-01-opaque-sandbox.md.
 */
final class ScriptPolicy {

	/** Most trusted hosts. */
	public const MAX_HOSTS = 20;

	/** Longest trusted host. */
	public const MAX_HOST_LENGTH = 200;

	/** Global the recorder fills with blocked script origins. */
	public const BLOCKED_GLOBAL = 'accessusBlocked';

	/** Most blocked origins recorded per page. */
	public const MAX_BLOCKED = 20;

	/** Most blocked origins remembered for the site. */
	public const MAX_BLOCKED_ORIGINS = 50;

	/** Most pages counted per blocked origin. */
	public const MAX_PAGES_PER_ORIGIN = 100;

	/**
	 * A host source: optional scheme, a host with an optional "*." prefix, and an
	 * optional port. No paths, quotes or keywords.
	 */
	private const HOST_PATTERN = '~^(?:(https?)://)?(\*\.)?((?:[a-z0-9](?:[a-z0-9-]*[a-z0-9])?\.)*[a-z0-9](?:[a-z0-9-]*[a-z0-9])?)(?::(\d{1,5}|\*))?/?$~';

	/**
	 * Trusted hosts as saved, filtered.
	 *
	 * @return string[]
	 */
	public function trusted_hosts(): array {
		/**
		 * Filters the hosts whose scripts run when a page is scanned.
		 *
		 * Each is a CSP host source, e.g. "cdn.example.com", "*.example.com" or
		 * "cdn.example.com:8443", with or without a scheme. Invalid entries are
		 * dropped.
		 *
		 * @param string[] $hosts Trusted hosts.
		 */
		$filtered = apply_filters( 'accessus_scan_script_hosts', self::valid_hosts( get_option( Options::SCAN_SCRIPT_HOSTS, array() ) ) );
		return self::valid_hosts( $filtered );
	}

	/**
	 * The valid hosts in a list, normalized and without duplicates.
	 *
	 * @param mixed $hosts Anything: a saved option or a filter's result.
	 * @return string[]
	 */
	private static function valid_hosts( $hosts ): array {
		$valid = array();
		foreach ( is_array( $hosts ) ? $hosts : array() as $host ) {
			$normalized = is_string( $host ) ? self::normalize_host( $host ) : null;
			if ( null !== $normalized ) {
				$valid[ $normalized ] = true;
			}
		}
		return array_keys( $valid );
	}

	/**
	 * Validate and save trusted hosts.
	 *
	 * @param mixed $hosts Hosts.
	 * @return string[]|\WP_Error Saved hosts, or what was wrong.
	 */
	public function save( $hosts ) {
		$saved = array();
		foreach ( is_array( $hosts ) ? $hosts : array() as $host ) {
			$host = is_string( $host ) ? trim( $host ) : '';
			if ( '' === $host ) {
				continue;
			}
			$normalized = strlen( $host ) <= self::MAX_HOST_LENGTH ? self::normalize_host( $host ) : null;
			if ( null === $normalized ) {
				return new \WP_Error(
					'accessus_rest_invalid_host',
					/* translators: %s: what was entered. */
					sprintf( __( 'Not a host name: %s. Enter a host such as cdn.example.com or *.example.com.', 'accessus' ), $host ),
					array( 'status' => 400 )
				);
			}
			$saved[ $normalized ] = true;
		}

		if ( count( $saved ) > self::MAX_HOSTS ) {
			return new \WP_Error(
				'accessus_rest_invalid_host',
				/* translators: %d: maximum number of hosts. */
				sprintf( __( 'At most %d hosts can be trusted.', 'accessus' ), self::MAX_HOSTS ),
				array( 'status' => 400 )
			);
		}

		$saved = array_keys( $saved );
		update_option( Options::SCAN_SCRIPT_HOSTS, $saved, false );
		return $saved;
	}

	/**
	 * Remember that scripts from these origins were blocked on a page, for the
	 * settings screen to offer them as trusted hosts.
	 *
	 * @param array<mixed> $origins Blocked origins the scanner reported.
	 * @param string       $url     Page.
	 * @param int|null     $now     Current Unix time.
	 * @return void
	 */
	public function record_blocked( array $origins, string $url, ?int $now = null ): void {
		$clean = array();
		foreach ( array_slice( $origins, 0, self::MAX_BLOCKED ) as $origin ) {
			$parts = is_string( $origin ) ? wp_parse_url( $origin ) : false;
			if ( is_array( $parts ) && in_array( $parts['scheme'] ?? '', array( 'http', 'https' ), true ) && ! empty( $parts['host'] ) ) {
				$clean[] = strtolower( $parts['scheme'] . '://' . $parts['host'] . ( isset( $parts['port'] ) ? ':' . $parts['port'] : '' ) );
			}
		}
		if ( ! $clean ) {
			return;
		}

		$now    = $now ?? time();
		$page   = substr( md5( $url ), 0, 12 );
		$stored = get_option( Options::BLOCKED_SCRIPT_HOSTS, array() );
		$stored = is_array( $stored ) ? $stored : array();
		foreach ( array_unique( $clean ) as $origin ) {
			$entry             = isset( $stored[ $origin ] ) && is_array( $stored[ $origin ] ) ? $stored[ $origin ] : array( 'pages' => array() );
			$pages             = is_array( $entry['pages'] ?? null ) ? $entry['pages'] : array();
			$pages             = array_values( array_diff( $pages, array( $page ) ) );
			$pages[]           = $page;
			$stored[ $origin ] = array(
				'pages'     => array_slice( $pages, -self::MAX_PAGES_PER_ORIGIN ),
				'last_url'  => $url,
				'last_seen' => $now,
			);
		}

		// Keep the origins seen most recently.
		uasort(
			$stored,
			static function ( $a, $b ) {
				return (int) ( $b['last_seen'] ?? 0 ) <=> (int) ( $a['last_seen'] ?? 0 );
			}
		);
		update_option( Options::BLOCKED_SCRIPT_HOSTS, array_slice( $stored, 0, self::MAX_BLOCKED_ORIGINS, true ), false );
	}

	/**
	 * Blocked origins, most recently seen first.
	 *
	 * @return array<int, array{origin: string, pages: int, last_url: string, last_seen: int}>
	 */
	public function blocked(): array {
		$stored = get_option( Options::BLOCKED_SCRIPT_HOSTS, array() );
		$list   = array();
		foreach ( is_array( $stored ) ? $stored : array() as $origin => $entry ) {
			if ( ! is_string( $origin ) || ! is_array( $entry ) ) {
				continue;
			}
			$list[] = array(
				'origin'    => $origin,
				'pages'     => is_array( $entry['pages'] ?? null ) ? count( $entry['pages'] ) : 0,
				'last_url'  => (string) ( $entry['last_url'] ?? '' ),
				'last_seen' => (int) ( $entry['last_seen'] ?? 0 ),
			);
		}
		return $list;
	}

	/**
	 * A host as a CSP host source, or null when it isn't one.
	 *
	 * @param string $host What was entered: a host, "*.host", or an origin.
	 * @return string|null Lowercase; scheme and port kept when given.
	 */
	public static function normalize_host( string $host ): ?string {
		if ( ! preg_match( self::HOST_PATTERN, strtolower( trim( $host ) ), $m ) ) {
			return null;
		}
		$port = $m[4] ?? '';
		if ( '' !== $port && '*' !== $port && ( (int) $port < 1 || (int) $port > 65535 ) ) {
			return null;
		}
		return ( '' !== $m[1] ? $m[1] . '://' : '' ) . $m[2] . $m[3] . ( '' !== $port ? ':' . $port : '' );
	}

	/**
	 * Origins WordPress itself serves scripts from: the home and site URLs, and
	 * the content, plugin and includes URLs, which can point at a CDN.
	 *
	 * @return string[] Origins, scheme included.
	 */
	public static function site_sources(): array {
		$origins = array();
		foreach ( array( home_url( '/' ), site_url( '/' ), content_url( '/' ), plugins_url( '/' ), includes_url( '/' ) ) as $url ) {
			$parts = wp_parse_url( $url );
			if ( is_array( $parts ) && ! empty( $parts['host'] ) ) {
				$origins[ strtolower( ( $parts['scheme'] ?? 'https' ) . '://' . $parts['host'] . ( isset( $parts['port'] ) ? ':' . $parts['port'] : '' ) ) ] = true;
			}
		}
		return array_keys( $origins );
	}

	/**
	 * The policy for scan responses, or null when it's turned off.
	 *
	 * @return string|null
	 */
	public function header_value(): ?string {
		/**
		 * Filters whether scans run only the site's own scripts.
		 *
		 * Turning this off lets every script on a scanned page run with the
		 * admin's cookies (docs/dev/security/scan-token.md, S3).
		 *
		 * @param bool $enabled Whether the policy is sent. Default true.
		 */
		if ( ! apply_filters( 'accessus_scan_script_policy', true ) ) {
			return null;
		}
		return self::policy( array_merge( self::site_sources(), $this->trusted_hosts() ) );
	}

	/**
	 * The policy text for a list of allowed sources.
	 *
	 * It also sets frame-ancestors, so the policy passes through
	 * ScanHeaders::rewrite() unchanged.
	 *
	 * @param string[] $sources Allowed origins and hosts, besides 'self'.
	 * @return string
	 */
	public static function policy( array $sources ): string {
		$allowed = trim( "'self' " . implode( ' ', array_values( array_unique( $sources ) ) ) );
		return "script-src {$allowed} 'unsafe-inline' 'unsafe-eval' 'wasm-unsafe-eval' blob: data:; "
			. "worker-src {$allowed} blob: data:; "
			. "frame-ancestors 'self'";
	}

	/**
	 * Inline script for the top of the page that records the origins this
	 * policy blocked, for the scanner to read from window.accessusBlocked.
	 * Violations of the site's own policies are left out: visitors get those too.
	 *
	 * @param string $policy Policy text from header_value().
	 * @return string JavaScript.
	 */
	public static function recorder( string $policy ): string {
		return '(function(){var policy=' . wp_json_encode( $policy, JSON_HEX_TAG | JSON_HEX_AMP | JSON_UNESCAPED_SLASHES ) . ',max=' . self::MAX_BLOCKED . ',seen=window.' . self::BLOCKED_GLOBAL . '=[];'
			. 'document.addEventListener("securitypolicyviolation",function(e){'
			. 'if(e.disposition!=="enforce"||String(e.originalPolicy).trim()!==policy){return;}'
			. 'var origin;try{origin=new URL(e.blockedURI).origin;}catch(x){return;}'
			. 'if(origin&&origin!=="null"&&seen.indexOf(origin)<0&&seen.length<max){seen.push(origin);}'
			. '});})();';
	}
}
