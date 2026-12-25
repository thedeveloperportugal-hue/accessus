<?php
/**
 * Scan queue repository.
 *
 * @package Accessus
 */

namespace Accessus\Repository;

use Accessus\Database\Schema;
use Accessus\Repository\Contracts\QueueStore;

/**
 * URLs queued for a scan run. Leasing to browser workers is added in M1-12.
 */
final class ScanQueueRepository extends Repository implements QueueStore {

	/** Rows per INSERT statement in enqueue(). */
	public const CHUNK_SIZE = 500;

	/**
	 * Base table name.
	 *
	 * @return string
	 */
	protected function base_table(): string {
		return Schema::SCAN_QUEUE;
	}

	/**
	 * Writable columns.
	 *
	 * @return array<string, string>
	 */
	protected function columns(): array {
		return array(
			'run_id'      => '%d',
			'url_id'      => '%d',
			'state'       => '%s',
			'priority'    => '%d',
			'attempts'    => '%d',
			'lease_until' => '%s',
			'leased_by'   => '%s',
			'retry_at'    => '%s',
			'duration_ms' => '%d',
			'response_ms' => '%d',
			'error'       => '%s',
			'updated_at'  => '%s',
		);
	}

	/**
	 * Queue URLs for a run. URLs already queued in the run are skipped.
	 *
	 * @param int   $run_id   Run ID.
	 * @param int[] $url_ids  URL IDs.
	 * @param int   $priority Lower runs first.
	 * @return int Rows inserted.
	 */
	public function enqueue( int $run_id, array $url_ids, int $priority = 10 ): int {
		$url_ids  = array_values( array_unique( array_map( 'intval', $url_ids ) ) );
		$now      = self::now();
		$inserted = 0;

		foreach ( array_chunk( $url_ids, self::CHUNK_SIZE ) as $chunk ) {
			$values = array( $this->table() );
			foreach ( $chunk as $url_id ) {
				array_push( $values, $run_id, $url_id, 'queued', $priority, $now );
			}

			$sql = 'INSERT IGNORE INTO %i (run_id, url_id, state, priority, updated_at) VALUES '
				. implode( ', ', array_fill( 0, count( $chunk ), '(%d, %d, %s, %d, %s)' ) );

			$result = $this->execute( $sql, $values );
			if ( false !== $result ) {
				$inserted += (int) $result;
			}
		}

		return $inserted;
	}

	/**
	 * Whether a run in progress has a URL waiting or being scanned.
	 *
	 * @param int $url_id URL ID.
	 * @return bool
	 */
	public function in_active_run( int $url_id ): bool {
		return (bool) $this->fetch(
			"SELECT q.id FROM %i q JOIN %i r ON r.id = q.run_id WHERE q.url_id = %d AND q.state IN ('queued', 'leased') AND r.state IN ('running', 'paused') LIMIT 1",
			array( $this->table(), $this->wpdb->prefix . Schema::SCAN_RUNS, $url_id )
		);
	}

	/**
	 * Number of queue rows per state for a run.
	 *
	 * @param int $run_id Run ID.
	 * @return array<string, int>
	 */
	public function count_by_state( int $run_id ): array {
		$counts = array();
		$rows   = $this->fetch(
			'SELECT state, COUNT(*) AS total FROM %i WHERE run_id = %d GROUP BY state',
			array( $this->table(), $run_id )
		);
		foreach ( $rows as $row ) {
			$counts[ (string) $row['state'] ] = (int) $row['total'];
		}
		return $counts;
	}

	/**
	 * Queue a run's URLs straight from the inventory, in one statement: active
	 * inventory URLs (not previews, not excluded or gone). "incremental" takes
	 * only stale ones (UrlRepository::stale_condition()).
	 *
	 * @param int                                                  $run_id   Run ID.
	 * @param string                                               $mode     'full' or 'incremental'.
	 * @param string                                               $now      UTC "Y-m-d H:i:s".
	 * @param array{template_fp?: string, scanned_before?: string} $criteria Staleness values for incremental runs (Queue\Staleness::criteria()).
	 * @return int URLs queued.
	 */
	public function enqueue_inventory( int $run_id, string $mode, string $now, array $criteria = array() ): int {
		$where = UrlRepository::IN_INVENTORY;
		$args  = array( $this->table(), $run_id, $now, $this->wpdb->prefix . Schema::URLS );
		if ( 'incremental' === $mode ) {
			list( $stale, $stale_args ) = UrlRepository::stale_condition( $criteria, $this->wpdb->posts, $this->wpdb->prefix . Schema::ISSUES );
			$where                     .= ' AND ' . $stale;
			$args                       = array_merge( $args, $stale_args );
		}
		return (int) $this->execute(
			"INSERT INTO %i (run_id, url_id, state, priority, updated_at) SELECT %d, u.id, 'queued', 10, %s FROM %i u WHERE $where ORDER BY u.id",
			$args
		);
	}

	/** SQL condition for rows a worker may take now: queued and due, or with an expired lease. */
	private const CLAIMABLE = "( ( state = 'queued' AND ( retry_at IS NULL OR retry_at <= %s ) ) OR ( state = 'leased' AND lease_until < %s ) )";

	/**
	 * Lease up to $count URLs: queued ones that are due, or ones whose lease
	 * expired (a closed tab). The outer WHERE repeats the condition, so two
	 * workers claiming at once never get the same row.
	 *
	 * @param int    $run_id      Run ID.
	 * @param string $lease       Lease token for this claim.
	 * @param int    $count       Most URLs.
	 * @param string $now         UTC "Y-m-d H:i:s".
	 * @param string $lease_until Lease expiry, UTC "Y-m-d H:i:s".
	 * @return array<int, array<string, mixed>> Leased rows with their URL: id, url_id, attempts, lease_until, url, source.
	 */
	public function claim( int $run_id, string $lease, int $count, string $now, string $lease_until ): array {
		// Workers claim at the same moment, so the database can refuse one
		// for a deadlock: try again rather than fail the claim. Its error would
		// otherwise be printed into the REST response, breaking its JSON.
		$this->execute_retrying(
			"UPDATE %i SET state = 'leased', leased_by = %s, lease_until = %s, attempts = attempts + 1, updated_at = %s WHERE run_id = %d AND " . self::CLAIMABLE
				. ' AND id IN ( SELECT id FROM ( SELECT id FROM %i WHERE run_id = %d AND ' . self::CLAIMABLE . ' ORDER BY priority, id LIMIT %d ) AS pick )',
			array( $this->table(), $lease, $lease_until, $now, $run_id, $now, $now, $this->table(), $run_id, $now, $now, $count )
		);
		return $this->fetch(
			"SELECT q.id, q.url_id, q.attempts, q.lease_until, u.url, u.source FROM %i q JOIN %i u ON u.id = q.url_id WHERE q.run_id = %d AND q.leased_by = %s AND q.state = 'leased' ORDER BY q.priority, q.id",
			array( $this->table(), $this->wpdb->prefix . Schema::URLS, $run_id, $lease )
		);
	}

	/**
	 * Fail expired leases that used up their attempts.
	 *
	 * @param int    $run_id       Run ID.
	 * @param string $now          UTC "Y-m-d H:i:s".
	 * @param int    $max_attempts Attempts allowed.
	 * @return int Rows failed.
	 */
	public function fail_expired( int $run_id, string $now, int $max_attempts ): int {
		return (int) $this->execute_retrying(
			"UPDATE %i SET state = 'failed', error = 'lease_expired', leased_by = '', updated_at = %s WHERE run_id = %d AND state = 'leased' AND lease_until < %s AND attempts >= %d",
			array( $this->table(), $now, $run_id, $now, $max_attempts )
		);
	}

	/**
	 * One row of a run, if it is leased under a lease token.
	 *
	 * @param int    $run_id   Run ID.
	 * @param int    $queue_id Queue row ID.
	 * @param string $lease    Lease token.
	 * @return array<string, mixed>|null
	 */
	public function find_leased( int $run_id, int $queue_id, string $lease ): ?array {
		$rows = $this->fetch(
			"SELECT * FROM %i WHERE id = %d AND run_id = %d AND state = 'leased' AND leased_by = %s",
			array( $this->table(), $queue_id, $run_id, $lease )
		);
		return $rows[0] ?? null;
	}

	/**
	 * Close a leased row: done, failed, or queued again for a retry. Only if it
	 * is still under this lease, so a report after the lease was taken over
	 * changes nothing.
	 *
	 * @param int                $queue_id Queue row ID.
	 * @param string             $lease    Lease token.
	 * @param string             $state    'done', 'failed' or 'queued'.
	 * @param string             $error    Error, '' when done.
	 * @param string|null        $retry_at For 'queued': when it may be tried again.
	 * @param string             $now      UTC "Y-m-d H:i:s".
	 * @param array<string, int> $timing duration_ms and response_ms, when known.
	 * @return bool Whether the row was still under the lease.
	 */
	public function close( int $queue_id, string $lease, string $state, string $error, ?string $retry_at, string $now, array $timing = array() ): bool {
		$retry = null === $retry_at ? 'NULL' : '%s';
		$args  = array( $this->table(), $state, substr( $error, 0, 255 ) );
		if ( null !== $retry_at ) {
			$args[] = $retry_at;
		}
		$times = '';
		foreach ( array( 'duration_ms', 'response_ms' ) as $column ) {
			if ( isset( $timing[ $column ] ) ) {
				$times .= ", $column = %d";
				$args[] = $timing[ $column ];
			} else {
				$times .= ", $column = NULL";
			}
		}
		array_push( $args, $now, $queue_id, $lease );
		return 1 === (int) $this->execute(
			"UPDATE %i SET state = %s, error = %s, leased_by = '', lease_until = NULL, retry_at = $retry$times, updated_at = %s WHERE id = %d AND state = 'leased' AND leased_by = %s",
			$args
		);
	}

	/**
	 * Put failed rows back in the queue as new: all of them, or those with
	 * one of the given errors (e.g. frame_blocked, for the popup pass).
	 *
	 * @param int      $run_id Run ID.
	 * @param string[] $errors Errors to retry; empty for every failure.
	 * @param string   $now    UTC "Y-m-d H:i:s".
	 * @return int Rows queued again.
	 */
	public function requeue_failed( int $run_id, array $errors, string $now ): int {
		$where = '';
		$args  = array( $this->table(), $now, $run_id );
		if ( ! empty( $errors ) ) {
			$where = ' AND error IN (' . implode( ', ', array_fill( 0, count( $errors ), '%s' ) ) . ')';
			$args  = array_merge( $args, array_values( $errors ) );
		}
		return (int) $this->execute(
			"UPDATE %i SET state = 'queued', attempts = 0, retry_at = NULL, error = '', updated_at = %s WHERE run_id = %d AND state = 'failed'" . $where,
			$args
		);
	}

	/**
	 * Page timing of a run's finished rows.
	 *
	 * @param int $run_id Run ID.
	 * @return array{average_ms: int|null, slowest_ms: int|null, average_response_ms: int|null, slowest_response_ms: int|null}
	 */
	public function timing( int $run_id ): array {
		$rows = $this->fetch(
			'SELECT AVG(duration_ms) AS average_ms, MAX(duration_ms) AS slowest_ms, AVG(response_ms) AS average_response_ms, MAX(response_ms) AS slowest_response_ms FROM %i WHERE run_id = %d AND duration_ms IS NOT NULL',
			array( $this->table(), $run_id )
		);
		$row  = $rows[0] ?? array();
		return array(
			'average_ms'          => isset( $row['average_ms'] ) ? (int) round( (float) $row['average_ms'] ) : null,
			'slowest_ms'          => isset( $row['slowest_ms'] ) ? (int) $row['slowest_ms'] : null,
			'average_response_ms' => isset( $row['average_response_ms'] ) ? (int) round( (float) $row['average_response_ms'] ) : null,
			'slowest_response_ms' => isset( $row['slowest_response_ms'] ) ? (int) $row['slowest_response_ms'] : null,
		);
	}

	/**
	 * Cancel every row not finished yet.
	 *
	 * @param int    $run_id Run ID.
	 * @param string $now    UTC "Y-m-d H:i:s".
	 * @return int Rows cancelled.
	 */
	public function cancel_open( int $run_id, string $now ): int {
		return (int) $this->execute(
			"UPDATE %i SET state = 'cancelled', leased_by = '', lease_until = NULL, updated_at = %s WHERE run_id = %d AND state IN ('queued', 'leased')",
			array( $this->table(), $now, $run_id )
		);
	}

	/**
	 * When the next queued retry is due, if any.
	 *
	 * @param int $run_id Run ID.
	 * @return string|null UTC "Y-m-d H:i:s".
	 */
	public function next_retry_at( int $run_id ): ?string {
		$rows = $this->fetch(
			"SELECT MIN(retry_at) AS due FROM %i WHERE run_id = %d AND state = 'queued' AND retry_at IS NOT NULL",
			array( $this->table(), $run_id )
		);
		return isset( $rows[0]['due'] ) ? (string) $rows[0]['due'] : null;
	}

	/**
	 * The latest failed rows of a run, with their URL and error.
	 *
	 * @param int $run_id Run ID.
	 * @param int $limit  Most rows.
	 * @return array<int, array<string, mixed>>
	 */
	public function failures( int $run_id, int $limit = 20 ): array {
		return $this->fetch(
			"SELECT q.url_id, u.url, q.error, q.attempts, q.updated_at FROM %i q JOIN %i u ON u.id = q.url_id WHERE q.run_id = %d AND q.state = 'failed' ORDER BY q.updated_at DESC, q.id DESC LIMIT %d",
			array( $this->table(), $this->wpdb->prefix . Schema::URLS, $run_id, $limit )
		);
	}

	/**
	 * Failed rows per error, most common first.
	 *
	 * @param int $run_id Run ID.
	 * @return array<string, int> Error => count.
	 */
	public function failure_counts( int $run_id ): array {
		$counts = array();
		$rows   = $this->fetch(
			"SELECT error, COUNT(*) AS total FROM %i WHERE run_id = %d AND state = 'failed' GROUP BY error ORDER BY total DESC, error",
			array( $this->table(), $run_id )
		);
		foreach ( $rows as $row ) {
			$counts[ (string) $row['error'] ] = (int) $row['total'];
		}
		return $counts;
	}
}
