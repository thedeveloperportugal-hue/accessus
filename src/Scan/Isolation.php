<?php
/**
 * Cross-origin isolation modes of the scanning page.
 *
 * @package Accessus
 */

namespace Accessus\Scan;

/**
 * How the page that scans (e.g. the block editor) is cross-origin isolated.
 * The scan frame must match it, or the scanner can't read the frame
 * (docs/dev/spikes/m0-14-framing-popup-isolation.md §4):
 *
 * - none: not isolated. The frame gets no isolation headers; a
 *         Document-Isolation-Policy on the frame would lock the scanner out.
 * - dip:  Document-Isolation-Policy (WordPress 7.1 block editor, Chromium 137+).
 * - coep: COOP + COEP (older approach). A DIP on the frame would block access.
 * - both: DIP and COOP/COEP together (e.g. WP 7.1 with the Gutenberg plugin).
 */
final class Isolation {

	public const NONE = 'none';
	public const DIP  = 'dip';
	public const COEP = 'coep';
	public const BOTH = 'both';

	/**
	 * All modes. Listed in src/js/scanner/constants.ts too.
	 *
	 * @return string[]
	 */
	public static function all(): array {
		return array( self::NONE, self::DIP, self::COEP, self::BOTH );
	}

	/**
	 * A mode from untrusted input; anything unknown is "none".
	 *
	 * @param mixed $value Value, e.g. from the query string.
	 * @return string
	 */
	public static function from( $value ): string {
		return is_string( $value ) && in_array( $value, self::all(), true ) ? $value : self::NONE;
	}

	/**
	 * Whether the scan frame needs Document-Isolation-Policy.
	 *
	 * @param string $mode Mode.
	 * @return bool
	 */
	public static function needs_dip( string $mode ): bool {
		return self::DIP === $mode || self::BOTH === $mode;
	}

	/**
	 * Whether the scan frame needs Cross-Origin-Embedder-Policy.
	 *
	 * @param string $mode Mode.
	 * @return bool
	 */
	public static function needs_coep( string $mode ): bool {
		return self::COEP === $mode || self::BOTH === $mode;
	}
}
