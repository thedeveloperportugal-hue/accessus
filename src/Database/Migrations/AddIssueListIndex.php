<?php
/**
 * Migration 14: an index for the issues list.
 *
 * @package Accessus
 */

namespace Accessus\Database\Migrations;

use Accessus\Database\Migration;
use Accessus\Database\Schema;

/**
 * Replaces issues.group_id's index with one on the group, rule and status,
 * which still serves lookups by group. Without it, the issues list reads the
 * whole table to filter by rule (M2-17).
 */
final class AddIssueListIndex extends Migration {

	/**
	 * Schema version this migration brings the database to.
	 *
	 * @return int
	 */
	public function version(): int {
		return 14;
	}

	/**
	 * Description for the admin notice on failure.
	 *
	 * @return string
	 */
	public function description(): string {
		return 'Add an index for the issues list';
	}

	/**
	 * Apply it. A new site already has the index and not the old one.
	 *
	 * @return void
	 */
	public function up(): void {
		global $wpdb;

		$this->db_delta( Schema::create_table_sql( Schema::ISSUES, $wpdb->prefix, $wpdb->get_charset_collate() ) );

		$table = $wpdb->prefix . Schema::ISSUES;
		// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.DirectDatabaseQuery.SchemaChange -- A migration.
		if ( $wpdb->get_results( $wpdb->prepare( 'SHOW INDEX FROM %i WHERE Key_name = %s', $table, 'group_id' ) ) ) {
			$wpdb->query( $wpdb->prepare( 'ALTER TABLE %i DROP INDEX group_id', $table ) );
		}
		// phpcs:enable
	}
}
