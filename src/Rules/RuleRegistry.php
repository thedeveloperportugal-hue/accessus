<?php
/**
 * Rule registry.
 *
 * @package Accessus
 */

namespace Accessus\Rules;

/**
 * Rule metadata, generated from rules/*.json into rules.generated.php (the
 * engine gets the same data in src/js/engine/rules.generated.ts).
 */
final class RuleRegistry {

	/**
	 * Rules keyed by ID, loaded on first use.
	 *
	 * @var array<string, array<string, mixed>>|null
	 */
	private static $rules = null;

	/**
	 * All rules keyed by ID.
	 *
	 * @return array<string, array<string, mixed>>
	 */
	public static function all(): array {
		if ( null === self::$rules ) {
			$rules       = require __DIR__ . '/rules.generated.php';
			self::$rules = is_array( $rules ) ? $rules : array();
		}
		return self::$rules;
	}

	/**
	 * One rule by ID.
	 *
	 * @param string $id Rule ID.
	 * @return array<string, mixed>|null
	 */
	public static function get( string $id ): ?array {
		return self::all()[ $id ] ?? null;
	}

	/**
	 * Whether a rule ID exists.
	 *
	 * @param string $id Rule ID.
	 * @return bool
	 */
	public static function exists( string $id ): bool {
		return isset( self::all()[ $id ] );
	}

	/**
	 * Rules with a value in a field, such as `confidence` or the list in
	 * `wcag`.
	 *
	 * @param string $field Field.
	 * @param string $value Value.
	 * @return string[] Rule IDs.
	 */
	public static function matching( string $field, string $value ): array {
		$ids = array();
		foreach ( self::all() as $id => $rule ) {
			if ( in_array( $value, (array) ( $rule[ $field ] ?? array() ), true ) ) {
				$ids[] = (string) $id;
			}
		}
		return $ids;
	}

	/**
	 * The WCAG success criteria the rules cover, in numeric order.
	 *
	 * @return string[] E.g. "1.1.1".
	 */
	public static function wcag_criteria(): array {
		$criteria = array();
		foreach ( self::all() as $rule ) {
			foreach ( (array) ( $rule['wcag'] ?? array() ) as $criterion ) {
				$criteria[ (string) $criterion ] = true;
			}
		}
		$criteria = array_map( 'strval', array_keys( $criteria ) );
		usort( $criteria, 'version_compare' );
		return $criteria;
	}

	/**
	 * All rule IDs.
	 *
	 * @return string[]
	 */
	public static function ids(): array {
		return array_keys( self::all() );
	}
}
