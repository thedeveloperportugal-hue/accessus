<?php
/**
 * Framing and isolation headers for scan responses.
 *
 * @package Accessus
 */

namespace Accessus\Scan;

/**
 * Computes the framing and isolation headers of a scan response from the
 * headers already set by WordPress, plugins and themes.
 *
 * - X-Frame-Options: every value is replaced by one SAMEORIGIN.
 * - Content-Security-Policy: in each enforced policy, only frame-ancestors is
 *   replaced by 'self'; the site's other directives are kept, so the scanned
 *   page behaves as it does for visitors. Report-Only policies are untouched.
 *   Because a CSP frame-ancestors makes browsers ignore X-Frame-Options, this
 *   also overrides an X-Frame-Options added outside PHP (server, CDN).
 * - Document-Isolation-Policy and Cross-Origin-Embedder-Policy follow the
 *   isolation mode of the scanning page (see Isolation).
 * - The script policy (ScriptPolicy), when given, is sent as one more enforced
 *   CSP, so only the site's own and trusted scripts run.
 *
 * Pure and idempotent: rewriting an already rewritten list changes nothing.
 * Evidence: docs/dev/spikes/m0-14-framing-popup-isolation.md §1-§4.
 */
final class ScanHeaders {

	public const X_FRAME_OPTIONS = 'X-Frame-Options';
	public const CSP             = 'Content-Security-Policy';
	public const DIP             = 'Document-Isolation-Policy';
	public const COEP            = 'Cross-Origin-Embedder-Policy';

	public const DIP_VALUE  = 'isolate-and-credentialless';
	public const COEP_VALUE = 'credentialless';

	/**
	 * Headers to remove and lines to send instead.
	 *
	 * @param string[]    $lines         Current header lines ("Name: value"), e.g. headers_list().
	 * @param string      $isolation     Isolation mode of the scanning page.
	 * @param string|null $script_policy ScriptPolicy::header_value(), or null for none.
	 * @return array{remove: string[], send: string[]}
	 */
	public static function rewrite( array $lines, string $isolation, ?string $script_policy = null ): array {
		$remove = array( self::X_FRAME_OPTIONS, self::CSP );
		$send   = array( self::X_FRAME_OPTIONS . ': SAMEORIGIN' );

		$policies = array();
		foreach ( $lines as $line ) {
			list( $name, $value ) = self::split( $line );
			if ( 0 === strcasecmp( $name, self::CSP ) ) {
				foreach ( explode( ',', $value ) as $policy ) {
					$policy = self::with_frame_ancestors_self( $policy );
					// Already rewritten: the script policy is added again below.
					if ( $policy !== $script_policy ) {
						$policies[] = $policy;
					}
				}
			}
		}
		// The script policy sets frame-ancestors too.
		if ( null !== $script_policy ) {
			$policies[] = $script_policy;
		} elseif ( ! $policies ) {
			$policies[] = "frame-ancestors 'self'";
		}
		foreach ( $policies as $policy ) {
			$send[] = self::CSP . ': ' . $policy;
		}

		// Any DIP on the frame, including the site's own, locks out a scanner that
		// isn't DIP-isolated (spike cases I4, I7), so it is always replaced.
		$remove[] = self::DIP;
		if ( Isolation::needs_dip( $isolation ) ) {
			$send[] = self::DIP . ': ' . self::DIP_VALUE;
		}

		// The site's own COEP is kept unless the scanner needs one.
		if ( Isolation::needs_coep( $isolation ) ) {
			$remove[] = self::COEP;
			$send[]   = self::COEP . ': ' . self::COEP_VALUE;
		}

		return array(
			'remove' => $remove,
			'send'   => $send,
		);
	}

	/**
	 * The final header lines for the managed names, after applying rewrite().
	 * Useful for checks: lines for names rewrite() doesn't manage are kept.
	 *
	 * @param string[]    $lines         Current header lines.
	 * @param string      $isolation     Isolation mode.
	 * @param string|null $script_policy Script policy, or null for none.
	 * @return string[]
	 */
	public static function apply( array $lines, string $isolation, ?string $script_policy = null ): array {
		$result = self::rewrite( $lines, $isolation, $script_policy );
		$kept   = array_values(
			array_filter(
				$lines,
				static function ( $line ) use ( $result ) {
					$name = self::split( $line )[0];
					foreach ( $result['remove'] as $removed ) {
						if ( 0 === strcasecmp( $name, $removed ) ) {
							return false;
						}
					}
					return true;
				}
			)
		);
		return array_merge( $kept, $result['send'] );
	}

	/**
	 * What keeps the site from framing itself in a response, whatever
	 * rewrite() did: a policy added by the server or a CDN, for example.
	 *
	 * @param string[] $lines  Header lines of the response ("Name: value").
	 * @param string   $origin The site's origin, "scheme://host[:port]".
	 * @return string|null The header line that blocks it, or null.
	 */
	public static function frame_blocker( array $lines, string $origin ): ?string {
		$ancestors = false;
		foreach ( $lines as $line ) {
			list( $name, $value ) = self::split( $line );
			if ( 0 !== strcasecmp( $name, self::CSP ) ) {
				continue;
			}
			foreach ( explode( ',', $value ) as $policy ) {
				foreach ( explode( ';', $policy ) as $directive ) {
					$sources = preg_split( '/\s+/', strtolower( trim( $directive ) ), -1, PREG_SPLIT_NO_EMPTY );
					if ( ! $sources || 'frame-ancestors' !== array_shift( $sources ) ) {
						continue;
					}
					$ancestors = true;
					if ( ! self::allows( $sources, strtolower( $origin ) ) ) {
						return self::CSP . ': ' . trim( $directive );
					}
				}
			}
		}
		if ( $ancestors ) {
			return null;
		}

		// Without frame-ancestors, browsers go by X-Frame-Options.
		foreach ( $lines as $line ) {
			list( $name, $value ) = self::split( $line );
			if ( 0 === strcasecmp( $name, self::X_FRAME_OPTIONS ) && 0 === strcasecmp( $value, 'DENY' ) ) {
				return self::X_FRAME_OPTIONS . ': ' . $value;
			}
		}
		return null;
	}

	/**
	 * Whether frame-ancestors sources allow an origin.
	 *
	 * @param string[] $sources Sources, in lower case.
	 * @param string   $origin  Origin, in lower case.
	 * @return bool
	 */
	private static function allows( array $sources, string $origin ): bool {
		foreach ( $sources as $source ) {
			if ( "'self'" === $source || '*' === $source || strtok( $origin, '/' ) === $source || fnmatch( $source, $origin ) ) {
				return true;
			}
		}
		return false;
	}

	/**
	 * A policy with frame-ancestors set to 'self' and its other directives kept.
	 *
	 * @param string $policy One serialized policy.
	 * @return string
	 */
	private static function with_frame_ancestors_self( string $policy ): string {
		$directives = array();
		foreach ( explode( ';', $policy ) as $directive ) {
			$directive = trim( $directive );
			if ( '' === $directive ) {
				continue;
			}
			$name = strtolower( (string) strtok( $directive, " \t" ) );
			if ( 'frame-ancestors' !== $name ) {
				$directives[] = $directive;
			}
		}
		$directives[] = "frame-ancestors 'self'";
		return implode( '; ', $directives );
	}

	/**
	 * Split "Name: value".
	 *
	 * @param string $line Header line.
	 * @return array{0: string, 1: string}
	 */
	private static function split( string $line ): array {
		$parts = explode( ':', $line, 2 );
		return array( trim( $parts[0] ), trim( $parts[1] ?? '' ) );
	}
}
