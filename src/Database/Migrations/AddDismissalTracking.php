<?php
/**
 * Migration 8: dismissal tracking.
 *
 * @package Accessus
 */

namespace Accessus\Database\Migrations;

use Accessus\Database\Migration;
use Accessus\Database\Schema;

/**
 * Adds what dismissals (M1-17) need: issues.location_hash (where on the page
 * an issue is, without its snippet), issues.dismissal_id and reopen_reason,
 * and on dismissals the rule, location, and when, by whom and why one ended.
 * Issues stored before this get their location on their next scan.
 */
final class AddDismissalTracking extends Migration {

	/**
	 * Version.
	 *
	 * @return int
	 */
	public function version(): int {
		return 8;
	}

	/**
	 * Description.
	 *
	 * @return string
	 */
	public function description(): string {
		return 'Add dismissal tracking';
	}

	/**
	 * Add the columns and index.
	 *
	 * @return void
	 */
	public function up(): void {
		global $wpdb;

		$collate = $wpdb->get_charset_collate();
		$this->db_delta( Schema::create_table_sql( Schema::ISSUES, $wpdb->prefix, $collate ) );
		$this->db_delta( Schema::create_table_sql( Schema::DISMISSALS, $wpdb->prefix, $collate ) );
	}
}
