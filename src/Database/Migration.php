<?php
/**
 * Base class for database migrations.
 *
 * @package Accessus
 */

namespace Accessus\Database;

/**
 * One numbered schema change. Versions are positive integers, applied in order.
 *
 * The up() method must be safe to re-run if a previous attempt failed part-way
 * (use dbDelta, IF NOT EXISTS, or check before altering) and must throw a
 * MigrationException on failure.
 */
abstract class Migration {

	/**
	 * Schema version this migration brings the database to.
	 *
	 * @return int
	 */
	abstract public function version(): int;

	/**
	 * Short description, shown in failure notices.
	 *
	 * @return string
	 */
	abstract public function description(): string;

	/**
	 * Apply the change.
	 *
	 * @throws MigrationException When the change fails.
	 * @return void
	 */
	abstract public function up(): void;

	/**
	 * Run a schema query and throw if the database reports an error.
	 *
	 * @param string $sql Prepared SQL.
	 * @throws MigrationException When the query fails.
	 * @return void
	 */
	protected function query( string $sql ): void {
		global $wpdb;

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.DirectDatabaseQuery.SchemaChange, WordPress.DB.PreparedSQL.NotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter -- Schema migrations; callers pass prepared SQL.
		$result = $wpdb->query( $sql );

		if ( false === $result || '' !== $wpdb->last_error ) {
			// phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- Stored, then escaped when MigrationNotice prints it.
			throw new MigrationException( (string) $wpdb->last_error );
		}
	}

	/**
	 * Create or update a table with dbDelta and throw if the database reports an error.
	 *
	 * @param string $create_table_sql A single CREATE TABLE statement in dbDelta format.
	 * @throws MigrationException When dbDelta fails.
	 * @return void
	 */
	protected function db_delta( string $create_table_sql ): void {
		global $wpdb;

		require_once ABSPATH . 'wp-admin/includes/upgrade.php';

		// Clear the previous query's error so only dbDelta's own error is detected.
		$wpdb->flush();
		dbDelta( $create_table_sql );

		if ( '' !== $wpdb->last_error ) {
			// phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- Stored, then escaped when MigrationNotice prints it.
			throw new MigrationException( (string) $wpdb->last_error );
		}
	}
}
