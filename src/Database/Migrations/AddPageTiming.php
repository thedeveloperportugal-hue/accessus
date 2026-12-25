<?php
/**
 * Migration 7: per-page scan timing.
 *
 * @package Accessus
 */

namespace Accessus\Database\Migrations;

use Accessus\Database\Migration;
use Accessus\Database\Schema;

/**
 * Adds scan_queue.duration_ms and response_ms: how long the browser runner
 * (M1-13) took for each page, and how long the server took to answer, so run
 * stats show them and dogfooding can check the default concurrency, throttle
 * and timeout.
 */
final class AddPageTiming extends Migration {

	/**
	 * Version.
	 *
	 * @return int
	 */
	public function version(): int {
		return 7;
	}

	/**
	 * Description.
	 *
	 * @return string
	 */
	public function description(): string {
		return 'Add per-page scan timing';
	}

	/**
	 * Add the columns.
	 *
	 * @return void
	 */
	public function up(): void {
		global $wpdb;

		$this->db_delta( Schema::create_table_sql( Schema::SCAN_QUEUE, $wpdb->prefix, $wpdb->get_charset_collate() ) );
	}
}
