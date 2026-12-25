<?php
/**
 * Queue storage used by the run service.
 *
 * @package Accessus
 */

namespace Accessus\Repository\Contracts;

/**
 * The queue operations runs need. Implemented by ScanQueueRepository; see it
 * for each method's rules.
 */
interface QueueStore {

	/**
	 * Queue a run's URLs from the inventory.
	 *
	 * @param int                                                  $run_id   Run ID.
	 * @param string                                               $mode     'full' or 'incremental'.
	 * @param string                                               $now      UTC "Y-m-d H:i:s".
	 * @param array{template_fp?: string, scanned_before?: string} $criteria Staleness values for incremental runs.
	 * @return int
	 */
	public function enqueue_inventory( int $run_id, string $mode, string $now, array $criteria = array() ): int;

	/**
	 * Lease up to $count URLs.
	 *
	 * @param int    $run_id      Run ID.
	 * @param string $lease       Lease token.
	 * @param int    $count       Most URLs.
	 * @param string $now         UTC "Y-m-d H:i:s".
	 * @param string $lease_until Lease expiry.
	 * @return array<int, array<string, mixed>>
	 */
	public function claim( int $run_id, string $lease, int $count, string $now, string $lease_until ): array;

	/**
	 * Fail expired leases that used up their attempts.
	 *
	 * @param int    $run_id       Run ID.
	 * @param string $now          UTC "Y-m-d H:i:s".
	 * @param int    $max_attempts Attempts allowed.
	 * @return int
	 */
	public function fail_expired( int $run_id, string $now, int $max_attempts ): int;

	/**
	 * A row leased under a token.
	 *
	 * @param int    $run_id   Run ID.
	 * @param int    $queue_id Queue row ID.
	 * @param string $lease    Lease token.
	 * @return array<string, mixed>|null
	 */
	public function find_leased( int $run_id, int $queue_id, string $lease ): ?array;

	/**
	 * Close a leased row.
	 *
	 * @param int                $queue_id Queue row ID.
	 * @param string             $lease    Lease token.
	 * @param string             $state    'done', 'failed' or 'queued'.
	 * @param string             $error    Error.
	 * @param string|null        $retry_at    Retry time for 'queued'.
	 * @param string             $now         UTC "Y-m-d H:i:s".
	 * @param array<string, int> $timing duration_ms and response_ms.
	 * @return bool
	 */
	public function close( int $queue_id, string $lease, string $state, string $error, ?string $retry_at, string $now, array $timing = array() ): bool;

	/**
	 * Queue failed rows again.
	 *
	 * @param int      $run_id Run ID.
	 * @param string[] $errors Errors to retry; empty for all.
	 * @param string   $now    UTC "Y-m-d H:i:s".
	 * @return int
	 */
	public function requeue_failed( int $run_id, array $errors, string $now ): int;

	/**
	 * Page timing.
	 *
	 * @param int $run_id Run ID.
	 * @return array{average_ms: int|null, slowest_ms: int|null, average_response_ms: int|null, slowest_response_ms: int|null}
	 */
	public function timing( int $run_id ): array;

	/**
	 * Cancel unfinished rows.
	 *
	 * @param int    $run_id Run ID.
	 * @param string $now    UTC "Y-m-d H:i:s".
	 * @return int
	 */
	public function cancel_open( int $run_id, string $now ): int;

	/**
	 * Next queued retry time.
	 *
	 * @param int $run_id Run ID.
	 * @return string|null
	 */
	public function next_retry_at( int $run_id ): ?string;

	/**
	 * Latest failures.
	 *
	 * @param int $run_id Run ID.
	 * @param int $limit  Most rows.
	 * @return array<int, array<string, mixed>>
	 */
	public function failures( int $run_id, int $limit = 20 ): array;

	/**
	 * Failed rows per error.
	 *
	 * @param int $run_id Run ID.
	 * @return array<string, int>
	 */
	public function failure_counts( int $run_id ): array;

	/**
	 * Rows per state.
	 *
	 * @param int $run_id Run ID.
	 * @return array<string, int>
	 */
	public function count_by_state( int $run_id ): array;
}
