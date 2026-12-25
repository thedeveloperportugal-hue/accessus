<?php
/**
 * What may clash with the fixes.
 *
 * @package Accessus
 */

namespace Accessus\Fixes;

/**
 * Notices for the Fixes screen: themes that already look after accessibility,
 * and page builders that do things their own way.
 */
final class Conflicts {

	/** Builders, by what they define when active. */
	private const BUILDERS = array(
		'ELEMENTOR_VERSION'  => 'Elementor',
		'ET_BUILDER_VERSION' => 'Divi',
		'FL_BUILDER_VERSION' => 'Beaver Builder',
		'BRICKS_VERSION'     => 'Bricks',
	);

	/**
	 * The notices for this site.
	 *
	 * @return string[]
	 */
	public static function notices(): array {
		$notices = array();
		$tags    = wp_get_theme()->get( 'Tags' );
		if ( is_array( $tags ) && in_array( 'accessibility-ready', $tags, true ) ) {
			$notices[] = __( 'Your theme is tagged accessibility-ready, so it should already have a skip link, visible focus and the like. Turn on a fix only for a problem a scan actually found.', 'accessus' );
		}
		foreach ( self::BUILDERS as $constant => $name ) {
			if ( defined( $constant ) ) {
				$notices[] = sprintf(
					/* translators: %s: a page builder's name. */
					__( '%s builds pages its own way, so some fixes may not reach what it outputs. Check a page after turning one on.', 'accessus' ),
					$name
				);
			}
		}
		return $notices;
	}
}
