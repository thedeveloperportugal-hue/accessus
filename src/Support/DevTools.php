<?php
/**
 * Developer and dogfooding tools switch.
 *
 * @package Accessus
 */

namespace Accessus\Support;

/**
 * Whether the developer tools are on: the "Scan a URL" screen, and for
 * dogfooding (M1-21) the false-positive report button and the Dogfooding
 * screen.
 *
 * On when the ACCESSUS_DEV_TOOLS constant is true, or in a debug build (the
 * DEBUG_BUILD marker file next to the main plugin file, which only
 * `npm run plugin-zip -- --debug` adds), unless the accessus_dev_tools_enabled
 * filter says otherwise.
 */
final class DevTools {

	/** Marker file of a debug build, in the plugin folder. */
	public const DEBUG_BUILD = 'DEBUG_BUILD';

	/**
	 * Whether this is a debug build.
	 *
	 * @return bool
	 */
	public static function debug_build(): bool {
		return file_exists( ACCESSUS_PLUGIN_DIR . self::DEBUG_BUILD );
	}

	/**
	 * Whether the developer tools are on.
	 *
	 * @return bool
	 */
	public static function enabled(): bool {
		$enabled = ( defined( 'ACCESSUS_DEV_TOOLS' ) && (bool) constant( 'ACCESSUS_DEV_TOOLS' ) ) || self::debug_build();

		/**
		 * Filters whether the plugin's developer tools, such as the "Scan a URL" screen, are available.
		 *
		 * @param bool $enabled True when the ACCESSUS_DEV_TOOLS constant is true, or in a debug build.
		 */
		return (bool) apply_filters( 'accessus_dev_tools_enabled', $enabled );
	}
}
