<?php
/**
 * Background job contract.
 *
 * @package Accessus
 */

namespace Accessus\Jobs;

/**
 * Work that runs in the background on Action Scheduler (Scheduler), in runs
 * that stop when their Budget is spent and continue from a cursor.
 */
interface Job {

	/**
	 * Stable ID: lowercase letters, digits and underscores. It names the
	 * Action Scheduler hook (accessus_job_<id>), so it must never change.
	 *
	 * @return string
	 */
	public function id(): string;

	/**
	 * Seconds between scheduled runs, or 0 for a job that only runs when
	 * queued (Scheduler::queue()).
	 *
	 * @return int
	 */
	public function interval(): int;

	/**
	 * Do one run's work, checking the budget between small steps.
	 *
	 * @param array<string, mixed> $cursor Where the last run stopped; empty to start.
	 * @param Budget               $budget Time and memory for this run.
	 * @return array<string, mixed>|null Cursor to continue from in a new run, or null when the work is done.
	 */
	public function run( array $cursor, Budget $budget ): ?array;
}
