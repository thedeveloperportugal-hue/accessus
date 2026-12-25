<?php
/**
 * Migration 17: accessibility statements.
 *
 * @package Accessus
 */

namespace Accessus\Database\Migrations;

use Accessus\Database\Migration;
use Accessus\Database\Schema;

/**
 * Creates the statements table: drafts and published versions (M3-03).
 */
final class AddStatements extends Migration {

	/**
	 * Schema version this migration brings the database to.
	 *
	 * @return int
	 */
	public function version(): int {
		return 17;
	}

	/**
	 * Description for the admin notice on failure.
	 *
	 * @return string
	 */
	public function description(): string {
		return 'Add accessibility statements';
	}

	/**
	 * Apply it.
	 *
	 * @return void
	 */
	public function up(): void {
		global $wpdb;

		$this->db_delta( Schema::create_table_sql( Schema::STATEMENTS, $wpdb->prefix, $wpdb->get_charset_collate() ) );
	}
}
