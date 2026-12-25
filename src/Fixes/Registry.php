<?php
/**
 * The fixes.
 *
 * @package Accessus
 */

namespace Accessus\Fixes;

use Accessus\Fixes\Client\FocusOutline;
use Accessus\Fixes\Client\NewWindow;
use Accessus\Fixes\Client\SkipLink;
use Accessus\Fixes\Server\AltTextWarning;
use Accessus\Fixes\Server\HtmlLang;
use Accessus\Fixes\Server\ScalableViewport;

/**
 * Every fix, and which rules they address: Accessus's six, and those add-ons
 * add with `accessus_fixes` (Accessus Pro's nine, spec 06, PRO-26).
 */
final class Registry {

	/**
	 * The fixes.
	 *
	 * @return Fix[]
	 */
	public static function all(): array {
		$own = self::core();
		/**
		 * Filters the fixes: add-ons add their own, each a Fix with an ID of
		 * its own. Accessus's can't be replaced or removed.
		 *
		 * @param mixed $fixes The fixes: Fix objects.
		 */
		$added = apply_filters( 'accessus_fixes', $own );
		$fixes = array();
		foreach ( array_merge( $own, is_array( $added ) ? $added : array() ) as $fix ) {
			if ( $fix instanceof Fix && preg_match( '/^[a-z0-9_]{1,40}$/', $fix->id() ) && ! isset( $fixes[ $fix->id() ] ) ) {
				$fixes[ $fix->id() ] = $fix;
			}
		}
		return array_values( $fixes );
	}

	/**
	 * Accessus's own six.
	 *
	 * @return Fix[]
	 */
	public static function core(): array {
		return array(
			new HtmlLang(),
			new ScalableViewport(),
			new AltTextWarning(),
			new SkipLink(),
			new FocusOutline(),
			new NewWindow(),
		);
	}

	/**
	 * One fix.
	 *
	 * @param string $id Fix ID.
	 * @return Fix|null
	 */
	public static function get( string $id ): ?Fix {
		foreach ( self::all() as $fix ) {
			if ( $fix->id() === $id ) {
				return $fix;
			}
		}
		return null;
	}

	/**
	 * Fix IDs by the rules they address.
	 *
	 * @return array<string, string[]>
	 */
	public static function by_rule(): array {
		$map = array();
		foreach ( self::all() as $fix ) {
			foreach ( $fix->rules() as $rule ) {
				$map[ $rule ][] = $fix->id();
			}
		}
		return $map;
	}

	/**
	 * Whether a fix that's off could help with a rule's issues.
	 *
	 * @param string $rule_id Rule ID.
	 * @return bool
	 */
	public static function available_for( string $rule_id ): bool {
		$fixes = self::by_rule()[ $rule_id ] ?? array();
		return $fixes && array_diff( $fixes, ( new Settings() )->enabled_ids() );
	}
}
