<?php
/**
 * Scan run repository.
 *
 * @package Accessus
 */

namespace Accessus\Repository;

use Accessus\Database\Schema;
use Accessus\Repository\Contracts\RunControlStore;

/**
 * Scan runs and their counters.
 */
final class ScanRunRepository extends Repository implements RunControlStore {

	/** Counters that increment() may change. */
	private const COUNTERS = array( 'done', 'failed', 'issues_found' );

	/**
	 * Base table name.
	 *
	 * @return string
	 */
	protected function base_table(): string {
		return Schema::SCAN_RUNS;
	}

	/**
	 * Writable columns.
	 *
	 * @return array<string, string>
	 */
	protected function columns(): array {
		return array(
			'mode'          => '%s',
			'state'         => '%s',
			'started_by'    => '%d',
			'total'         => '%d',
			'done'          => '%d',
			'failed'        => '%d',
			'issues_found'  => '%d',
			'throttle_ms'   => '%d',
			'next_claim_ms' => '%d',
			'created_at'    => '%s',
			'started_at'    => '%s',
			'finished_at'   => '%s',
			'updated_at'    => '%s',
		);
	}

	/**
	 * Create a pending run.
	 *
	 * @param string $mode       'full', 'incremental', 'editor' or 'passive'.
	 * @param int    $started_by User ID.
	 * @param int    $total      Number of URLs in the run.
	 * @return int Run ID, or 0 on failure.
	 */
	public function create( string $mode, int $started_by, int $total ): int {
		$now = self::now();
		return $this->insert(
			array(
				'mode'       => $mode,
				'state'      => 'pending',
				'started_by' => $started_by,
				'total'      => $total,
				'created_at' => $now,
				'updated_at' => $now,
			)
		);
	}

	/**
	 * Atomically add to a counter.
	 *
	 * @param int    $id      Run ID.
	 * @param string $counter 'done', 'failed' or 'issues_found'.
	 * @param int    $by      Amount to add.
	 * @throws \InvalidArgumentException For an unknown counter.
	 * @return bool
	 */
	public function increment( int $id, string $counter, int $by = 1 ): bool {
		if ( ! in_array( $counter, self::COUNTERS, true ) ) {
			throw new \InvalidArgumentException( 'Unknown counter: ' . esc_html( $counter ) );
		}

		return false !== $this->execute(
			'UPDATE %i SET %i = %i + %d, updated_at = %s WHERE id = %d',
			array( $this->table(), $counter, $counter, $by, self::now(), $id )
		);
	}

	/**
	 * The run in progress (running or paused), if any.
	 *
	 * @return array<string, mixed>|null
	 */
	public function active(): ?array {
		$rows = $this->fetch(
			"SELECT * FROM %i WHERE state IN ('running', 'paused') ORDER BY id DESC LIMIT 1",
			array( $this->table() )
		);
		return $rows[0] ?? null;
	}

	/**
	 * Take the next claim slot of the server throttle: succeeds for one caller
	 * when the slot is due, and moves it to $next_ms. Atomic, so workers in
	 * several tabs share one throttle.
	 *
	 * @param int $id      Run ID.
	 * @param int $now_ms  Now, in milliseconds.
	 * @param int $next_ms Next slot, in milliseconds.
	 * @return bool Whether the slot was taken.
	 */
	public function take_claim_slot( int $id, int $now_ms, int $next_ms ): bool {
		return 1 === (int) $this->execute_retrying(
			'UPDATE %i SET next_claim_ms = %d WHERE id = %d AND next_claim_ms <= %d',
			array( $this->table(), $next_ms, $id, $now_ms )
		);
	}
}
