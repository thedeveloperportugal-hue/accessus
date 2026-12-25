<?php
/**
 * URL inventory settings.
 *
 * @package Accessus
 */

namespace Accessus\Inventory;

use Accessus\Options;
use Accessus\Repository\UrlRepository;
use Accessus\Rest\ScanTokenController;

/**
 * Custom URLs to add to the inventory and patterns of URLs to leave out.
 */
final class InventorySettings {

	/** Most custom URLs. */
	public const MAX_CUSTOM_URLS = 500;

	/** Most exclude patterns. */
	public const MAX_PATTERNS = 200;

	/** Longest exclude pattern. */
	public const MAX_PATTERN_LENGTH = 200;

	/**
	 * Most wildcards in one exclude pattern. Each becomes ".*" in a regular
	 * expression run on every URL, and many of them make that slow (M1-24).
	 */
	public const MAX_WILDCARDS = 10;

	/**
	 * Settings, with defaults.
	 *
	 * @return array{custom_urls: string[], exclude_patterns: string[]}
	 */
	public function get(): array {
		$stored = get_option( Options::INVENTORY_SETTINGS, array() );
		$stored = is_array( $stored ) ? $stored : array();
		return array(
			'custom_urls'      => self::strings( $stored['custom_urls'] ?? array() ),
			'exclude_patterns' => self::strings( $stored['exclude_patterns'] ?? array() ),
		);
	}

	/**
	 * Validate and save settings.
	 *
	 * @param array<string, mixed> $input    custom_urls and exclude_patterns.
	 * @param string               $home_url Site home URL; custom URLs must be on this site.
	 * @return array{custom_urls: string[], exclude_patterns: string[]}|\WP_Error Saved settings, or what was wrong.
	 */
	public function save( array $input, string $home_url ) {
		$urls = array();
		foreach ( self::strings( $input['custom_urls'] ?? array() ) as $url ) {
			if ( ! ScanTokenController::is_same_site( $url, $home_url ) ) {
				return new \WP_Error(
					'accessus_rest_foreign_url',
					/* translators: %s: URL. */
					sprintf( __( 'Custom URLs must be on this site: %s', 'accessus' ), $url ),
					array( 'status' => 400 )
				);
			}
			$urls[ UrlRepository::normalize( $url ) ] = true;
		}

		$patterns = array();
		foreach ( self::strings( $input['exclude_patterns'] ?? array() ) as $pattern ) {
			if ( strlen( $pattern ) > self::MAX_PATTERN_LENGTH ) {
				return new \WP_Error(
					'accessus_rest_invalid_pattern',
					/* translators: %d: maximum length. */
					sprintf( __( 'Exclude patterns can be at most %d characters.', 'accessus' ), self::MAX_PATTERN_LENGTH ),
					array( 'status' => 400 )
				);
			}
			// Runs of * mean the same as one.
			$pattern = (string) preg_replace( '/\*{2,}/', '*', $pattern );
			if ( substr_count( $pattern, '*' ) > self::MAX_WILDCARDS ) {
				return new \WP_Error(
					'accessus_rest_invalid_pattern',
					/* translators: %d: maximum number of wildcards. */
					sprintf( __( 'Exclude patterns can have at most %d wildcards (*).', 'accessus' ), self::MAX_WILDCARDS ),
					array( 'status' => 400 )
				);
			}
			$patterns[ $pattern ] = true;
		}

		$settings = array(
			'custom_urls'      => array_slice( array_keys( $urls ), 0, self::MAX_CUSTOM_URLS ),
			'exclude_patterns' => array_slice( array_map( 'strval', array_keys( $patterns ) ), 0, self::MAX_PATTERNS ),
		);
		update_option( Options::INVENTORY_SETTINGS, $settings, false );
		return $settings;
	}

	/**
	 * Trimmed, non-empty strings from a list.
	 *
	 * @param mixed $values Values.
	 * @return string[]
	 */
	private static function strings( $values ): array {
		if ( ! is_array( $values ) ) {
			return array();
		}
		$strings = array();
		foreach ( $values as $value ) {
			if ( is_string( $value ) && '' !== trim( $value ) ) {
				$strings[] = trim( $value );
			}
		}
		return $strings;
	}
}
