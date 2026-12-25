<?php
/**
 * Scan run storage used by scan ingestion.
 *
 * @package Accessus
 */

namespace Accessus\Repository\Contracts;

/**
 * The scan run operations ingestion needs. Implemented by ScanRunRepository.
 */
interface RunStore {

	/**
	 * Find a run by ID.
	 *
	 * @param int $id Run ID.
	 * @return array<string, mixed>|null
	 */
	public function find( int $id ): ?array;

	/**
	 * Add to a counter.
	 *
	 * @param int    $id      Run ID.
	 * @param string $counter Counter.
	 * @param int    $by      Amount.
	 * @return bool
	 */
	public function increment( int $id, string $counter, int $by = 1 ): bool;
}
