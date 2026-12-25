<?php
/**
 * Migration 2: per-issue details.
 *
 * @package Accessus
 */

namespace Accessus\Database\Migrations;

use Accessus\Database\Migration;
use Accessus\Database\Schema;

/**
 * Adds issues.details: a small JSON object of measured values, such as the
 * contrast ratio and colors of a contrast failure. dbDelta adds the missing
 * column from Schema; existing rows get an empty string.
 */
final class AddIssueDetails extends Migration {

	/**
	 * Version.
	 *
	 * @return int
	 */
	public function version(): int {
		return 2;
	}

	/**
	 * Description.
	 *
	 * @return string
	 */
	public function description(): string {
		return 'Add issue details';
	}

	/**
	 * Add the column.
	 *
	 * @return void
	 */
	public function up(): void {
		global $wpdb;

		$this->db_delta( Schema::create_table_sql( Schema::ISSUES, $wpdb->prefix, $wpdb->get_charset_collate() ) );
	}
}
