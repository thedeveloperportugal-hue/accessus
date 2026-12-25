<?php
/**
 * Migration 12: preliminary issues.
 *
 * @package Accessus
 */

namespace Accessus\Database\Migrations;

use Accessus\Database\Migration;
use Accessus\Database\Schema;

/**
 * Adds issues.path, the element path the engine and the watchdog both record
 * so their issues can be matched, and urls.watch_error, why a URL's last
 * watchdog check failed (M2-10).
 */
final class AddPreliminaryIssues extends Migration {

	/**
	 * Schema version this migration brings the database to.
	 *
	 * @return int
	 */
	public function version(): int {
		return 12;
	}

	/**
	 * Description for the admin notice on failure.
	 *
	 * @return string
	 */
	public function description(): string {
		return 'Add element paths and watchdog errors';
	}

	/**
	 * Apply it.
	 *
	 * @return void
	 */
	public function up(): void {
		global $wpdb;

		$this->db_delta( Schema::create_table_sql( Schema::ISSUES, $wpdb->prefix, $wpdb->get_charset_collate() ) );
		$this->db_delta( Schema::create_table_sql( Schema::URLS, $wpdb->prefix, $wpdb->get_charset_collate() ) );
	}
}
