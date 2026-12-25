<?php
/**
 * Migration 10: false-positive reports.
 *
 * @package Accessus
 */

namespace Accessus\Database\Migrations;

use Accessus\Database\Migration;
use Accessus\Database\Schema;

/**
 * Adds the fp_reports table: false-positive reports from dogfooding (M1-21),
 * kept in the site's own database for the weekly triage.
 */
final class AddFalsePositiveReports extends Migration {

	/**
	 * Version.
	 *
	 * @return int
	 */
	public function version(): int {
		return 10;
	}

	/**
	 * Description.
	 *
	 * @return string
	 */
	public function description(): string {
		return 'Add false-positive reports';
	}

	/**
	 * Create the table.
	 *
	 * @return void
	 */
	public function up(): void {
		global $wpdb;

		$this->db_delta( Schema::create_table_sql( Schema::FP_REPORTS, $wpdb->prefix, $wpdb->get_charset_collate() ) );
	}
}
