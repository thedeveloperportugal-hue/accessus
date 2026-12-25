<?php
/**
 * Migration 11: watchdog change detection columns.
 *
 * @package Accessus
 */

namespace Accessus\Database\Migrations;

use Accessus\Database\Migration;
use Accessus\Database\Schema;

/**
 * Adds urls.watch_due_at and urls.watch_reason, which change detection sets
 * for the watchdog (M2-08), with indexes for due URLs and for sampling pages
 * per template kind.
 */
final class AddWatchColumns extends Migration {

	/**
	 * Schema version this migration brings the database to.
	 *
	 * @return int
	 */
	public function version(): int {
		return 11;
	}

	/**
	 * Description for the admin notice on failure.
	 *
	 * @return string
	 */
	public function description(): string {
		return 'Add watchdog change detection columns';
	}

	/**
	 * Apply it.
	 *
	 * @return void
	 */
	public function up(): void {
		global $wpdb;

		$this->db_delta( Schema::create_table_sql( Schema::URLS, $wpdb->prefix, $wpdb->get_charset_collate() ) );
	}
}
