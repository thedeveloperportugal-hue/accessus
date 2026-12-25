<?php
/**
 * Migration 6: scan queue controls.
 *
 * @package Accessus
 */

namespace Accessus\Database\Migrations;

use Accessus\Database\Migration;
use Accessus\Database\Schema;

/**
 * Adds scan_runs.throttle_ms and next_claim_ms (the server throttle between
 * page loads) and scan_queue.retry_at (backoff after a failure), for the
 * server-side queue (M1-12). dbDelta adds the missing columns from Schema.
 */
final class AddQueueControls extends Migration {

	/**
	 * Version.
	 *
	 * @return int
	 */
	public function version(): int {
		return 6;
	}

	/**
	 * Description.
	 *
	 * @return string
	 */
	public function description(): string {
		return 'Add scan queue controls';
	}

	/**
	 * Add the columns.
	 *
	 * @return void
	 */
	public function up(): void {
		global $wpdb;

		$charset = $wpdb->get_charset_collate();
		$this->db_delta( Schema::create_table_sql( Schema::SCAN_RUNS, $wpdb->prefix, $charset ) );
		$this->db_delta( Schema::create_table_sql( Schema::SCAN_QUEUE, $wpdb->prefix, $charset ) );
	}
}
