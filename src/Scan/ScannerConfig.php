<?php
/**
 * Config for screens that scan in the browser.
 *
 * @package Accessus
 */

namespace Accessus\Scan;

/**
 * Config printed for the browser scanner (src/js/scanner/deps.ts ScannerConfig):
 * REST root and nonce, the engine bundle URL, and the load timeout.
 */
final class ScannerConfig {

	/** Frame and engine load timeout, in milliseconds. */
	public const TIMEOUT_MS = 30000;

	/**
	 * Build the config.
	 *
	 * @param string $engine_url URL of the engine bundle.
	 * @return array{restUrl: string, nonce: string, engineUrl: string, timeoutMs: int}
	 */
	public static function build( string $engine_url ): array {
		return array(
			'restUrl'   => esc_url_raw( rest_url( 'accessus/v1/' ) ),
			'nonce'     => wp_create_nonce( 'wp_rest' ),
			'engineUrl' => esc_url_raw( $engine_url ),
			'timeoutMs' => self::TIMEOUT_MS,
		);
	}

	/**
	 * Inline script that sets a window global to the config.
	 *
	 * @param string $global_name Global name, e.g. "accessusEditor".
	 * @param string $engine_url  URL of the engine bundle.
	 * @return string
	 */
	public static function script( string $global_name, string $engine_url ): string {
		return 'window.' . $global_name . ' = ' . wp_json_encode( self::build( $engine_url ), JSON_HEX_TAG | JSON_HEX_AMP | JSON_UNESCAPED_SLASHES ) . ';';
	}
}
