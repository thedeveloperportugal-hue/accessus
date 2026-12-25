<?php
/**
 * Migration 1: create the initial tables.
 *
 * @package Accessus
 */

namespace Accessus\Database\Migrations;

use Accessus\Database\Migration;
use Accessus\Database\Schema;

/**
 * Creates every table in Schema::tables(). Safe to re-run: dbDelta only adds
 * what is missing.
 */
final class CreateTables extends Migration {

	/**
	 * Version.
	 *
	 * @return int
	 */
	public function version(): int {
		return 1;
	}

	/**
	 * Description.
	 *
	 * @return string
	 */
	public function description(): string {
		return 'Create scan tables';
	}

	/**
	 * Create the tables.
	 *
	 * @return void
	 */
	public function up(): void {
		global $wpdb;

		$charset_collate = $wpdb->get_charset_collate();

		foreach ( Schema::tables() as $table ) {
			$this->db_delta( Schema::create_table_sql( $table, $wpdb->prefix, $charset_collate ) );
		}
	}
}
