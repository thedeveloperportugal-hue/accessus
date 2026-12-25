<?php
/**
 * Removes a site's data when it's deleted from a network.
 *
 * @package Accessus
 */

namespace Accessus\Lifecycle;

use Accessus\Contracts\Registrable;
use Accessus\Database\Migrations;

/**
 * On multisite each site has its own tables, options and jobs (M2-24).
 * WordPress drops a deleted site's options with the site's tables; this adds
 * the plugin's tables to that list.
 */
final class SiteDeletion implements Registrable {

	/**
	 * Hook in.
	 *
	 * @return void
	 */
	public function register(): void {
		add_filter( 'wpmu_drop_tables', array( $this, 'tables' ), 10, 2 );
	}

	/**
	 * On wpmu_drop_tables: add the plugin's tables.
	 *
	 * @param mixed $tables  Tables to drop.
	 * @param mixed $site_id The site being deleted.
	 * @return string[]
	 */
	public function tables( $tables, $site_id ): array {
		global $wpdb;

		$prefix = $wpdb->get_blog_prefix( (int) $site_id );
		$names  = array();
		foreach ( Migrations::tables() as $table ) {
			$names[] = $prefix . $table;
		}
		return array_merge( (array) $tables, $names );
	}
}
