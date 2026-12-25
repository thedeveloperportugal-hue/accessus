<?php
/**
 * Migration 9: group severity and type.
 *
 * @package Accessus
 */

namespace Accessus\Database\Migrations;

use Accessus\Database\Migration;
use Accessus\Database\Schema;

/**
 * Adds issue_groups.severity and type, and an index on (state, severity), so
 * the issues list (M1-18) filters and sorts groups like issues. Existing
 * groups get them when they are next counted (the recount after a scan run).
 */
final class AddGroupSeverity extends Migration {

	/**
	 * Version.
	 *
	 * @return int
	 */
	public function version(): int {
		return 9;
	}

	/**
	 * Description.
	 *
	 * @return string
	 */
	public function description(): string {
		return 'Add group severity and type';
	}

	/**
	 * Add the columns and index.
	 *
	 * @return void
	 */
	public function up(): void {
		global $wpdb;

		$this->db_delta( Schema::create_table_sql( Schema::ISSUE_GROUPS, $wpdb->prefix, $wpdb->get_charset_collate() ) );
	}
}
