<?php
/**
 * Migration 13: daily snapshots.
 *
 * @package Accessus
 */

namespace Accessus\Database\Migrations;

use Accessus\Database\Migration;
use Accessus\Database\Schema;

/**
 * Creates the snapshots table: the site's totals, one row per day, for the
 * history (M2-13).
 */
final class AddSnapshots extends Migration {

	/**
	 * Schema version this migration brings the database to.
	 *
	 * @return int
	 */
	public function version(): int {
		return 13;
	}

	/**
	 * Description for the admin notice on failure.
	 *
	 * @return string
	 */
	public function description(): string {
		return 'Add daily snapshots';
	}

	/**
	 * Apply it.
	 *
	 * @return void
	 */
	public function up(): void {
		global $wpdb;

		$this->db_delta( Schema::create_table_sql( Schema::SNAPSHOTS, $wpdb->prefix, $wpdb->get_charset_collate() ) );
	}
}
