<?php
/**
 * Migration 3: rules that applied to each scanned URL.
 *
 * @package Accessus
 */

namespace Accessus\Database\Migrations;

use Accessus\Database\Migration;
use Accessus\Database\Schema;

/**
 * Adds the url_checks table: per URL and viewport, the registry rules that
 * applied in the last scan. The passed-checks score (Scan\Score) is computed
 * from these and the open issues.
 */
final class AddUrlChecks extends Migration {

	/**
	 * Version.
	 *
	 * @return int
	 */
	public function version(): int {
		return 3;
	}

	/**
	 * Description.
	 *
	 * @return string
	 */
	public function description(): string {
		return 'Add URL checks';
	}

	/**
	 * Create the table.
	 *
	 * @return void
	 */
	public function up(): void {
		global $wpdb;

		$this->db_delta( Schema::create_table_sql( Schema::URL_CHECKS, $wpdb->prefix, $wpdb->get_charset_collate() ) );
	}
}
