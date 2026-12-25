<?php
/**
 * Which fixes are on.
 *
 * @package Accessus
 */

namespace Accessus\Fixes;

use Accessus\Options;

/**
 * Stored in accessus_fixes: for each fix that's been set, whether it's on and its
 * options. Every fix starts off.
 */
final class Settings {

	/**
	 * Whether a fix is on.
	 *
	 * @param string $id Fix ID.
	 * @return bool
	 */
	public function enabled( string $id ): bool {
		return ! empty( $this->stored()[ $id ]['enabled'] );
	}

	/**
	 * IDs of the fixes that are on.
	 *
	 * @return string[]
	 */
	public function enabled_ids(): array {
		$ids = array();
		foreach ( $this->stored() as $id => $fix ) {
			if ( is_array( $fix ) && ! empty( $fix['enabled'] ) ) {
				$ids[] = (string) $id;
			}
		}
		return $ids;
	}

	/**
	 * A fix's options: what's stored, then the defaults.
	 *
	 * @param Fix $fix Fix.
	 * @return array<string, mixed>
	 */
	public function options( Fix $fix ): array {
		$stored = $this->stored()[ $fix->id() ]['options'] ?? array();
		$stored = is_array( $stored ) ? $stored : array();
		$values = array();
		foreach ( $fix->options() as $name => $option ) {
			$values[ $name ] = $stored[ $name ] ?? $option['default'];
		}
		return $values;
	}

	/**
	 * Change a fix.
	 *
	 * @param Fix                  $fix     Fix.
	 * @param bool|null            $enabled On or off, or null to leave it.
	 * @param array<string, mixed> $options Options to change. Unknown ones are ignored.
	 * @return void
	 */
	public function save( Fix $fix, ?bool $enabled, array $options ): void {
		$stored = $this->stored();
		$entry  = is_array( $stored[ $fix->id() ] ?? null ) ? $stored[ $fix->id() ] : array();
		if ( null !== $enabled ) {
			$entry['enabled'] = $enabled;
		}
		$clean = is_array( $entry['options'] ?? null ) ? $entry['options'] : array();
		foreach ( $fix->options() as $name => $option ) {
			if ( array_key_exists( $name, $options ) ) {
				$clean[ $name ] = self::clean( $option, $options[ $name ] );
			}
		}
		$entry['options']     = $clean;
		$stored[ $fix->id() ] = $entry;
		// Autoloaded: read on every front-end request.
		update_option( Options::FIXES, $stored, true );
	}

	/**
	 * An option's value, or its default when it isn't valid.
	 *
	 * @param array<string, mixed> $option   The option.
	 * @param mixed                $value    Value.
	 * @return mixed
	 */
	private static function clean( array $option, $value ) {
		$fallback = $option['default'];
		switch ( $option['type'] ) {
			case 'boolean':
				return (bool) $value;
			case 'select':
				return is_string( $value ) && isset( $option['choices'][ $value ] ) ? $value : $fallback;
			case 'color':
				return is_string( $value ) && preg_match( '/^#[0-9a-f]{6}$/i', $value ) ? strtolower( $value ) : $fallback;
			default:
				return is_string( $value ) ? sanitize_textarea_field( $value ) : $fallback;
		}
	}

	/**
	 * What's stored.
	 *
	 * @return array<string, mixed>
	 */
	private function stored(): array {
		$stored = get_option( Options::FIXES, array() );
		return is_array( $stored ) ? $stored : array();
	}
}
