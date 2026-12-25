<?php
/**
 * Base repository.
 *
 * @package Accessus
 */

namespace Accessus\Repository;

use Accessus\Database\ConflictException;
use Accessus\Database\Transaction;

/**
 * Shared table access for one plugin table.
 *
 * Every query goes through execute() or fetch(), which always use
 * $wpdb->prepare() with %i for table names. Column names come only from the
 * repository's columns() allow-list, never from input.
 */
abstract class Repository {

	/** Tries of a query other requests may conflict with. */
	private const MAX_ATTEMPTS = 3;

	/**
	 * Database handle.
	 *
	 * @var \wpdb
	 */
	protected $wpdb;

	/**
	 * Constructor.
	 *
	 * @param \wpdb $wpdb Database handle.
	 */
	public function __construct( \wpdb $wpdb ) {
		$this->wpdb = $wpdb;
	}

	/**
	 * Base table name, e.g. Schema::ISSUES.
	 *
	 * @return string
	 */
	abstract protected function base_table(): string;

	/**
	 * Writable columns and their placeholder (%d or %s). Excludes id.
	 *
	 * @return array<string, string>
	 */
	abstract protected function columns(): array;

	/**
	 * Full table name for the current site.
	 *
	 * @return string
	 */
	public function table(): string {
		return $this->wpdb->prefix . $this->base_table();
	}

	/**
	 * Current time in UTC, in MySQL DATETIME format.
	 *
	 * @return string
	 */
	public static function now(): string {
		return gmdate( 'Y-m-d H:i:s' );
	}

	/**
	 * Find a row by ID.
	 *
	 * @param int $id Row ID.
	 * @return array<string, mixed>|null
	 */
	public function find( int $id ): ?array {
		$rows = $this->fetch( 'SELECT * FROM %i WHERE id = %d', array( $this->table(), $id ) );
		return $rows[0] ?? null;
	}

	/**
	 * Columns results may be ordered by. Override to allow more.
	 *
	 * @return string[]
	 */
	protected function orderable(): array {
		return array( 'id' );
	}

	/**
	 * One page of rows matching exact-value filters.
	 *
	 * @param array<string, mixed> $filters  Column => value; columns must be in columns().
	 * @param int                  $page     1-based page number.
	 * @param int                  $per_page Rows per page.
	 * @param string               $order_by Column from orderable().
	 * @param string               $order    'ASC' or 'DESC'.
	 * @throws \InvalidArgumentException For an unknown filter or order column.
	 * @return array<int, array<string, mixed>>
	 */
	public function paginate( array $filters, int $page, int $per_page, string $order_by = 'id', string $order = 'DESC' ): array {
		if ( ! in_array( $order_by, $this->orderable(), true ) ) {
			throw new \InvalidArgumentException( 'Unknown order column: ' . esc_html( $order_by ) );
		}
		$direction = 'ASC' === strtoupper( $order ) ? 'ASC' : 'DESC';

		list( $where, $args ) = $this->where( $filters );

		return $this->fetch(
			'SELECT * FROM %i' . $where . ' ORDER BY %i ' . $direction . ', id ' . $direction . ' LIMIT %d OFFSET %d',
			array_merge( array( $this->table() ), $args, array( $order_by, max( 1, $per_page ), max( 0, ( $page - 1 ) * $per_page ) ) )
		);
	}

	/**
	 * Number of rows matching exact-value filters.
	 *
	 * @param array<string, mixed> $filters Column => value; columns must be in columns().
	 * @return int
	 */
	public function count( array $filters = array() ): int {
		list( $where, $args ) = $this->where( $filters );
		$rows                 = $this->fetch( 'SELECT COUNT(*) AS total FROM %i' . $where, array_merge( array( $this->table() ), $args ) );
		return (int) ( $rows[0]['total'] ?? 0 );
	}

	/**
	 * WHERE clause for exact-value filters on allow-listed columns.
	 *
	 * @param array<string, mixed> $filters Column => value.
	 * @throws \InvalidArgumentException For an unknown column.
	 * @return array{0: string, 1: array<int, mixed>}
	 */
	protected function where( array $filters ): array {
		$allowed    = $this->columns();
		$conditions = array();
		$args       = array();

		foreach ( $filters as $column => $value ) {
			if ( ! isset( $allowed[ $column ] ) ) {
				throw new \InvalidArgumentException( 'Unknown filter column: ' . esc_html( (string) $column ) );
			}
			$conditions[] = '%i = ' . $allowed[ $column ];
			$args[]       = $column;
			$args[]       = $value;
		}

		return array( empty( $conditions ) ? '' : ' WHERE ' . implode( ' AND ', $conditions ), $args );
	}

	/**
	 * Insert a row.
	 *
	 * @param array<string, mixed> $data Column => value; columns must be in columns().
	 * @return int New row ID, or 0 on failure.
	 */
	public function insert( array $data ): int {
		list( $columns, $placeholders, $values ) = $this->build_values( $data );

		$sql = 'INSERT INTO %i (' . implode( ', ', $columns ) . ') VALUES (' . implode( ', ', $placeholders ) . ')';
		if ( false === $this->execute( $sql, array_merge( array( $this->table() ), $values ) ) ) {
			return 0;
		}

		return (int) $this->wpdb->insert_id;
	}

	/**
	 * Update a row by ID.
	 *
	 * @param int                  $id   Row ID.
	 * @param array<string, mixed> $data Column => value; columns must be in columns().
	 * @return bool True if the query succeeded.
	 */
	public function update( int $id, array $data ): bool {
		list( $columns, $placeholders, $values ) = $this->build_values( $data );

		$assignments = array();
		foreach ( $columns as $index => $column ) {
			$assignments[] = $column . ' = ' . $placeholders[ $index ];
		}

		$sql = 'UPDATE %i SET ' . implode( ', ', $assignments ) . ' WHERE id = %d';
		return false !== $this->execute( $sql, array_merge( array( $this->table() ), $values, array( $id ) ) );
	}

	/**
	 * Delete a row by ID.
	 *
	 * @param int $id Row ID.
	 * @return bool True if a row was deleted.
	 */
	public function delete( int $id ): bool {
		return 0 < (int) $this->execute( 'DELETE FROM %i WHERE id = %d', array( $this->table(), $id ) );
	}

	/**
	 * Validate columns and build parallel column / placeholder / value lists.
	 *
	 * A null value becomes the SQL literal NULL instead of a placeholder, because
	 * $wpdb->prepare() would turn it into an empty string.
	 *
	 * @param array<string, mixed> $data Column => value.
	 * @throws \InvalidArgumentException For an empty row or an unknown column.
	 * @return array{0: string[], 1: string[], 2: array<int, mixed>}
	 */
	protected function build_values( array $data ): array {
		if ( empty( $data ) ) {
			throw new \InvalidArgumentException( 'No columns given.' );
		}

		$allowed      = $this->columns();
		$columns      = array();
		$placeholders = array();
		$values       = array();

		foreach ( $data as $column => $value ) {
			if ( ! isset( $allowed[ $column ] ) ) {
				throw new \InvalidArgumentException( 'Unknown column: ' . esc_html( (string) $column ) );
			}
			$columns[] = $column;
			if ( null === $value ) {
				$placeholders[] = 'NULL';
				continue;
			}
			$placeholders[] = $allowed[ $column ];
			$values[]       = $value;
		}

		return array( $columns, $placeholders, $values );
	}

	/**
	 * Run a write query through $wpdb->prepare().
	 *
	 * @param string            $sql  SQL with placeholders; %i for identifiers.
	 * @param array<int, mixed> $args Placeholder values.
	 * @throws ConflictException When another request conflicted with an open transaction.
	 * @return int|bool Rows affected, or false on error.
	 */
	protected function execute( string $sql, array $args ) {
		// phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared, WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, PluginCheck.Security.DirectDB.UnescapedDBParameter -- Prepared here; plugin tables are not cached.
		$result = $this->wpdb->query( $this->wpdb->prepare( $sql, ...$args ) );
		if ( false === $result && Transaction::open() && Transaction::is_conflict( (string) $this->wpdb->last_error ) ) {
			throw new ConflictException( esc_html( (string) $this->wpdb->last_error ) );
		}
		return $result;
	}

	/**
	 * Whether the database is MySQL or MariaDB, not SQLite (WordPress
	 * Playground, the SQLite Database Integration plugin): for SQL only they
	 * understand, such as index hints.
	 *
	 * @return bool
	 */
	public static function on_mysql(): bool {
		return ! defined( 'SQLITE_DB_DROPIN_VERSION' ) && ! ( defined( 'DATABASE_TYPE' ) && 'sqlite' === DATABASE_TYPE );
	}

	/**
	 * Run a write query that other requests may be doing at the same time, and
	 * try again when the database refuses it for that. Inside a transaction,
	 * execute() stops first: the transaction starts over instead.
	 *
	 * @param string            $sql  SQL with placeholders; %i for identifiers.
	 * @param array<int, mixed> $args Placeholder values.
	 * @return int|bool Rows affected, or false on error.
	 */
	protected function execute_retrying( string $sql, array $args ) {
		$shown  = $this->wpdb->hide_errors();
		$result = false;
		for ( $attempt = 1; $attempt <= self::MAX_ATTEMPTS; $attempt++ ) {
			$result = $this->execute( $sql, $args );
			if ( false !== $result || ! Transaction::is_conflict( (string) $this->wpdb->last_error ) ) {
				break;
			}
			usleep( 50000 * $attempt );
		}
		$this->wpdb->show_errors( $shown );
		return $result;
	}

	/**
	 * Run a read query through $wpdb->prepare().
	 *
	 * @param string            $sql  SQL with placeholders; %i for identifiers.
	 * @param array<int, mixed> $args Placeholder values.
	 * @return array<int, array<string, mixed>>
	 */
	protected function fetch( string $sql, array $args ): array {
		// phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared, WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, PluginCheck.Security.DirectDB.UnescapedDBParameter -- Prepared here; plugin tables are not cached.
		$rows = $this->wpdb->get_results( $this->wpdb->prepare( $sql, ...$args ), ARRAY_A );
		return is_array( $rows ) ? $rows : array();
	}
}
