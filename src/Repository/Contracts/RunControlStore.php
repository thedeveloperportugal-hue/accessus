<?php
/**
 * Run storage used by the queue.
 *
 * @package Accessus
 */

namespace Accessus\Repository\Contracts;

/**
 * The run operations the queue needs. Implemented by ScanRunRepository.
 */
interface RunControlStore extends RunStore {

	/**
	 * Insert a run.
	 *
	 * @param array<string, mixed> $data Columns.
	 * @return int Run ID.
	 */
	public function insert( array $data ): int;

	/**
	 * Update a run.
	 *
	 * @param int                  $id   Run ID.
	 * @param array<string, mixed> $data Columns.
	 * @return bool
	 */
	public function update( int $id, array $data ): bool;

	/**
	 * The run in progress (running or paused), if any.
	 *
	 * @return array<string, mixed>|null
	 */
	public function active(): ?array;

	/**
	 * Take the next claim slot of the server throttle.
	 *
	 * @param int $id      Run ID.
	 * @param int $now_ms  Now, in milliseconds.
	 * @param int $next_ms Next slot, in milliseconds.
	 * @return bool
	 */
	public function take_claim_slot( int $id, int $now_ms, int $next_ms ): bool;
}
