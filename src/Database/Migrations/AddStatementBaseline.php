<?php
/**
 * Migration 18: what was open when a statement was published.
 *
 * @package Accessus
 */

namespace Accessus\Database\Migrations;

use Accessus\Database\Migration;
use Accessus\Database\Schema;

/**
 * Adds statements.baseline: the types of issue open when each version was
 * published, so the statement can say when it has gone stale (M3-07).
 */
final class AddStatementBaseline extends Migration {

	/**
	 * Schema version this migration brings the database to.
	 *
	 * @return int
	 */
	public function version(): int {
		return 18;
	}

	/**
	 * Description for the admin notice on failure.
	 *
	 * @return string
	 */
	public function description(): string {
		return 'Add the statement baseline';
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
