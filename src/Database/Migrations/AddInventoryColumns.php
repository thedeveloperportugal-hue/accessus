<?php
/**
 * Migration 5: URL inventory columns.
 *
 * @package Accessus
 */

namespace Accessus\Database\Migrations;

use Accessus\Database\Migration;
use Accessus\Database\Schema;

/**
 * Adds urls.source (which inventory source listed the URL), exclude_reason
 * (why an excluded URL isn't scanned) and inventoried_at (last time the
 * inventory saw it), for the URL inventory (M1-11). dbDelta adds the missing
 * columns from Schema.
 */
final class AddInventoryColumns extends Migration {

	/**
	 * Version.
	 *
	 * @return int
	 */
	public function version(): int {
		return 5;
	}

	/**
	 * Description.
	 *
	 * @return string
	 */
	public function description(): string {
		return 'Add URL inventory columns';
	}

	/**
	 * Add the columns.
	 *
	 * @return void
	 */
	public function up(): void {
		global $wpdb;

		$this->db_delta( Schema::create_table_sql( Schema::URLS, $wpdb->prefix, $wpdb->get_charset_collate() ) );
	}
}
