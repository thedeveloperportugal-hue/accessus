<?php
/**
 * Migration 16: feedback requests.
 *
 * @package Accessus
 */

namespace Accessus\Database\Migrations;

use Accessus\Database\Migration;
use Accessus\Database\Schema;

/**
 * Creates the feedback table: requests sent through the feedback form (M3-09).
 */
final class AddFeedback extends Migration {

	/**
	 * Schema version this migration brings the database to.
	 *
	 * @return int
	 */
	public function version(): int {
		return 16;
	}

	/**
	 * Description for the admin notice on failure.
	 *
	 * @return string
	 */
	public function description(): string {
		return 'Add feedback requests';
	}

	/**
	 * Apply it.
	 *
	 * @return void
	 */
	public function up(): void {
		global $wpdb;

		$this->db_delta( Schema::create_table_sql( Schema::FEEDBACK, $wpdb->prefix, $wpdb->get_charset_collate() ) );
	}
}
