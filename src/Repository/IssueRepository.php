<?php
/**
 * Issue repository.
 *
 * @package Accessus
 */

namespace Accessus\Repository;

use Accessus\Database\Schema;
use Accessus\Repository\Contracts\IssueStore;

/**
 * Issues per URL and viewport, matched across scans by fingerprint.
 */
final class IssueRepository extends Repository implements IssueStore {

	/** Rows per INSERT statement in bulk_upsert(). */
	public const CHUNK_SIZE = 100;

	/**
	 * Columns written by bulk_upsert(), in order, with defaults for optional ones.
	 * Null means required.
	 */
	private const UPSERT_COLUMNS = array(
		'rule_id'           => null,
		'fingerprint'       => null,
		'snippet_hash'      => null,
		'location_hash'     => '',
		'type'              => null,
		'severity'          => null,
		'confidence'        => 'definite',
		'source'            => 'engine',
		'selector'          => '',
		'ancestry'          => '',
		'xpath'             => '',
		'snippet'           => '',
		'landmark'          => '',
		'landmark_selector' => '',
		'path'              => '',
		'details'           => '',
	);

	/**
	 * Base table name.
	 *
	 * @return string
	 */
	protected function base_table(): string {
		return Schema::ISSUES;
	}

	/**
	 * Filter key for paginate() and count(): true keeps out issues on draft
	 * preview URLs, for site-wide lists (M1-10).
	 */
	public const PUBLIC_ONLY = 'public_only';

	/** State of watchdog findings until a browser scan confirms them (M2-10). */
	public const PRELIMINARY = 'preliminary';

	/** Viewport of watchdog findings: they're checked without one. */
	public const WATCHDOG_VIEWPORT = 'watchdog';

	/**
	 * WHERE clause, with PUBLIC_ONLY as a subquery on the URLs table.
	 * Preliminary issues are left out unless the state filter asks for them.
	 *
	 * @param array<string, mixed> $filters Column => value, plus PUBLIC_ONLY.
	 * @return array{0: string, 1: array<int, mixed>}
	 */
	protected function where( array $filters ): array {
		$public_only = ! empty( $filters[ self::PUBLIC_ONLY ] );
		unset( $filters[ self::PUBLIC_ONLY ] );

		list( $where, $args ) = parent::where( $filters );
		if ( ! isset( $filters['state'] ) ) {
			$where .= ( '' === $where ? ' WHERE ' : ' AND ' ) . 'state <> %s';
			$args[] = self::PRELIMINARY;
		}
		if ( $public_only ) {
			$where .= ( '' === $where ? ' WHERE ' : ' AND ' ) . 'url_id NOT IN (SELECT id FROM %i WHERE is_preview = 1)';
			$args[] = $this->wpdb->prefix . Schema::URLS;
		}
		return array( $where, $args );
	}

	/**
	 * Delete every issue of a URL.
	 *
	 * @param int $url_id URL ID.
	 * @return int Rows deleted.
	 */
	public function delete_for_url( int $url_id ): int {
		return (int) $this->execute( 'DELETE FROM %i WHERE url_id = %d', array( $this->table(), $url_id ) );
	}

	/**
	 * Columns results may be ordered by.
	 *
	 * @return string[]
	 */
	protected function orderable(): array {
		return array( 'id', 'severity', 'last_seen', 'first_seen', 'rule_id' );
	}

	/**
	 * Writable columns.
	 *
	 * @return array<string, string>
	 */
	protected function columns(): array {
		return array(
			'url_id'            => '%d',
			'rule_id'           => '%s',
			'fingerprint'       => '%s',
			'snippet_hash'      => '%s',
			'location_hash'     => '%s',
			'group_id'          => '%d',
			'dismissal_id'      => '%d',
			'reopen_reason'     => '%s',
			'viewport'          => '%s',
			'type'              => '%s',
			'severity'          => '%d',
			'confidence'        => '%s',
			'source'            => '%s',
			'state'             => '%s',
			'selector'          => '%s',
			'ancestry'          => '%s',
			'xpath'             => '%s',
			'snippet'           => '%s',
			'landmark'          => '%s',
			'landmark_selector' => '%s',
			'path'              => '%s',
			'details'           => '%s',
			'first_seen'        => '%s',
			'last_seen'         => '%s',
			'resolved_at'       => '%s',
		);
	}

	/**
	 * Insert new issues and refresh existing ones for one URL and viewport.
	 *
	 * Existing rows (same URL, fingerprint, viewport) keep their ID, first_seen,
	 * group and dismissed state; a resolved issue that reappears is reopened.
	 * Runs one INSERT ... ON DUPLICATE KEY UPDATE per CHUNK_SIZE issues.
	 *
	 * @param int                              $url_id   URL ID.
	 * @param string                           $viewport 'desktop' or 'mobile'.
	 * @param array<int, array<string, mixed>> $issues   Issues with keys from UPSERT_COLUMNS.
	 * @param string|null                      $now      UTC time to record; defaults to now.
	 * @throws \InvalidArgumentException When an issue is missing a required field.
	 * @return int Rows affected (MySQL counts 1 per insert, 2 per changed update; SQLite 1 per row).
	 */
	public function bulk_upsert( int $url_id, string $viewport, array $issues, ?string $now = null ): int {
		if ( empty( $issues ) ) {
			return 0;
		}

		$now      = $now ?? self::now();
		$columns  = array_merge( array( 'url_id', 'viewport' ), array_keys( self::UPSERT_COLUMNS ), array( 'first_seen', 'last_seen' ) );
		$formats  = $this->columns();
		$row_sql  = '(' . implode( ', ', array_map( static fn( $c ) => $formats[ $c ], $columns ) ) . ')';
		$affected = 0;

		// Refresh everything the scan reports. Clear resolved_at before reopening:
		// MySQL applies these assignments left to right, SQLite reads the old row
		// for all of them, and this order is correct for both. CASE, not MySQL's
		// IF(), so the SQL stays portable.
		$updates = array();
		foreach ( array_keys( self::UPSERT_COLUMNS ) as $column ) {
			if ( 'fingerprint' !== $column ) {
				$updates[] = $column . ' = VALUES(' . $column . ')';
			}
		}
		$updates[] = 'last_seen = VALUES(last_seen)';
		$updates[] = "resolved_at = CASE WHEN state = 'resolved' THEN NULL ELSE resolved_at END";
		$updates[] = "state = CASE WHEN state = 'resolved' THEN 'open' ELSE state END";

		foreach ( array_chunk( $issues, self::CHUNK_SIZE ) as $chunk ) {
			$values = array( $this->table() );
			foreach ( $chunk as $issue ) {
				$values[] = $url_id;
				$values[] = $viewport;
				foreach ( self::UPSERT_COLUMNS as $column => $default ) {
					if ( ! isset( $issue[ $column ] ) ) {
						if ( null === $default ) {
							throw new \InvalidArgumentException( 'Issue is missing required field: ' . esc_html( $column ) );
						}
						$values[] = $default;
						continue;
					}
					$values[] = $issue[ $column ];
				}
				$values[] = $now;
				$values[] = $now;
			}

			$sql = 'INSERT INTO %i (' . implode( ', ', $columns ) . ') VALUES '
				. implode( ', ', array_fill( 0, count( $chunk ), $row_sql ) )
				. ' ON DUPLICATE KEY UPDATE ' . implode( ', ', $updates );

			$result = $this->execute( $sql, $values );
			if ( false !== $result ) {
				$affected += (int) $result;
			}
		}

		return $affected;
	}

	/**
	 * Mark open issues for a URL and viewport as resolved unless their fingerprint was seen.
	 *
	 * @param int      $url_id       URL ID.
	 * @param string   $viewport     Viewport.
	 * @param string[] $fingerprints Fingerprints present in the latest scan; empty resolves all.
	 * @param string   $now          UTC time to record.
	 * @return int Rows resolved.
	 */
	public function resolve_missing( int $url_id, string $viewport, array $fingerprints, string $now ): int {
		$sql  = "UPDATE %i SET state = 'resolved', resolved_at = %s WHERE url_id = %d AND viewport = %s AND state = 'open'";
		$args = array( $this->table(), $now, $url_id, $viewport );

		if ( ! empty( $fingerprints ) ) {
			$sql .= ' AND fingerprint NOT IN (' . implode( ', ', array_fill( 0, count( $fingerprints ), '%s' ) ) . ')';
			$args = array_merge( $args, array_values( $fingerprints ) );
		}

		return (int) $this->execute( $sql, $args );
	}

	/**
	 * State of every stored issue for a URL and viewport, keyed by fingerprint.
	 *
	 * @param int    $url_id   URL ID.
	 * @param string $viewport Viewport.
	 * @return array<string, string>
	 */
	public function fingerprint_states( int $url_id, string $viewport ): array {
		$states = array();
		$rows   = $this->fetch(
			'SELECT fingerprint, state FROM %i WHERE url_id = %d AND viewport = %s',
			array( $this->table(), $url_id, $viewport )
		);
		foreach ( $rows as $row ) {
			$states[ (string) $row['fingerprint'] ] = (string) $row['state'];
		}
		return $states;
	}

	/**
	 * Issues for a URL, optionally filtered by state.
	 *
	 * @param int         $url_id URL ID.
	 * @param string|null $state  'open', 'dismissed', 'resolved', or null for all.
	 * @return array<int, array<string, mixed>>
	 */
	public function find_by_url( int $url_id, ?string $state = null ): array {
		if ( null === $state ) {
			return $this->fetch( 'SELECT * FROM %i WHERE url_id = %d ORDER BY severity, id', array( $this->table(), $url_id ) );
		}
		return $this->fetch(
			'SELECT * FROM %i WHERE url_id = %d AND state = %s ORDER BY severity, id',
			array( $this->table(), $url_id, $state )
		);
	}

	/**
	 * Number of issues per state.
	 *
	 * @return array<string, int>
	 */
	public function count_by_state(): array {
		$counts = array();
		foreach ( $this->fetch( 'SELECT state, COUNT(*) AS total FROM %i GROUP BY state', array( $this->table() ) ) as $row ) {
			$counts[ (string) $row['state'] ] = (int) $row['total'];
		}
		return $counts;
	}

	/**
	 * Set the dismissal state of a page's issues after a scan.
	 *
	 * @param int      $url_id        URL ID.
	 * @param string   $viewport      Viewport.
	 * @param string[] $fingerprints  Fingerprints.
	 * @param string   $state         'dismissed' or 'open'.
	 * @param int      $dismissal_id  Dismissal ID.
	 * @param string   $reopen_reason Why they reopened, or ''.
	 * @return int Rows changed.
	 */
	public function mark_dismissal( int $url_id, string $viewport, array $fingerprints, string $state, int $dismissal_id, string $reopen_reason ): int {
		if ( empty( $fingerprints ) ) {
			return 0;
		}
		$sql  = 'UPDATE %i SET state = %s, dismissal_id = %d, reopen_reason = %s WHERE url_id = %d AND viewport = %s AND fingerprint IN ('
			. implode( ', ', array_fill( 0, count( $fingerprints ), '%s' ) ) . ')';
		$args = array_merge( array( $this->table(), $state, $dismissal_id, $reopen_reason, $url_id, $viewport ), array_values( $fingerprints ) );
		if ( 'dismissed' === $state ) {
			$sql   .= " AND NOT ( dismissal_id = %d AND reopen_reason <> '' )";
			$args[] = $dismissal_id;
		}
		return (int) $this->execute( $sql, $args );
	}

	/**
	 * Reopen every issue a dismissal covers.
	 *
	 * @param int    $dismissal_id  Dismissal ID.
	 * @param string $reopen_reason Why.
	 * @return int Rows changed.
	 */
	public function reopen_by_dismissal( int $dismissal_id, string $reopen_reason ): int {
		return (int) $this->execute(
			"UPDATE %i SET state = 'open', reopen_reason = %s WHERE dismissal_id = %d AND state = 'dismissed'",
			array( $this->table(), $reopen_reason, $dismissal_id )
		);
	}

	/**
	 * Dismiss the open issues of a fingerprint, on one URL or every URL.
	 *
	 * @param int    $dismissal_id Dismissal ID.
	 * @param string $fingerprint  Fingerprint.
	 * @param int    $url_id       URL ID; 0 for every URL.
	 * @return int Rows changed.
	 */
	public function cover( int $dismissal_id, string $fingerprint, int $url_id ): int {
		$sql  = "UPDATE %i SET state = 'dismissed', dismissal_id = %d, reopen_reason = '' WHERE fingerprint = %s AND state = 'open' AND NOT ( dismissal_id = %d AND reopen_reason <> '' )";
		$args = array( $this->table(), $dismissal_id, $fingerprint, $dismissal_id );
		if ( $url_id > 0 ) {
			$sql   .= ' AND url_id = %d';
			$args[] = $url_id;
		}
		return (int) $this->execute( $sql, $args );
	}

	/**
	 * The most recently seen issue with a fingerprint.
	 *
	 * @param string $fingerprint Fingerprint.
	 * @return array<string, mixed>|null
	 */
	public function first_by_fingerprint( string $fingerprint ): ?array {
		$rows = $this->fetch( 'SELECT * FROM %i WHERE fingerprint = %s ORDER BY last_seen DESC, id DESC LIMIT 1', array( $this->table(), $fingerprint ) );
		return $rows[0] ?? null;
	}
}
