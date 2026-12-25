<?php
/**
 * Runs background jobs on Action Scheduler.
 *
 * @package Accessus
 */

namespace Accessus\Jobs;

use Accessus\Contracts\Registrable;

/**
 * Schedules the plugin's jobs (Job) on Action Scheduler, bundled through
 * Composer and loaded by the main plugin file. When WooCommerce or another
 * plugin loads its own copy, Action Scheduler runs the newest one.
 *
 * - Each job has one hook, accessus_job_<id>, in the accessus group. A
 *   recurring job is scheduled once (unique) with no arguments.
 * - A run gets a Budget. When the job stops with a cursor, the next run is
 *   queued at once with the cursor as its argument, and scheduled runs skip
 *   until the work is done, so the same work never runs twice in parallel.
 * - A lock (an option) keeps two runs of a job from overlapping.
 * - When it ran and how it ended is kept in JobStatus.
 */
final class Scheduler implements Registrable {

	/** Action Scheduler group for every job. */
	public const GROUP = 'accessus';

	/** Hook prefix; the job ID follows. */
	public const HOOK_PREFIX = 'accessus_job_';

	/** Option prefix for run locks; the job ID follows. */
	public const LOCK_PREFIX = 'accessus_job_lock_';

	/** A lock older than this is ignored, in seconds (a run that died). */
	public const LOCK_SECONDS = 300;

	/** Delay before trying again when a run finds the job locked, in seconds. */
	public const RETRY_SECONDS = 60;

	/** Delay before the first run of a recurring job, in seconds. */
	public const FIRST_RUN_DELAY = 60;

	/**
	 * Jobs by ID.
	 *
	 * @var array<string, Job>
	 */
	private $jobs = array();

	/**
	 * Run status.
	 *
	 * @var JobStatus
	 */
	private $status;

	/**
	 * Makes the budget for a run.
	 *
	 * @var callable(): Budget
	 */
	private $budget;

	/**
	 * Clock, in Unix seconds.
	 *
	 * @var callable(): int
	 */
	private $now;

	/**
	 * Constructor.
	 *
	 * @param Job[]                     $jobs   Jobs.
	 * @param JobStatus                 $status Run status.
	 * @param (callable(): Budget)|null $budget Makes a run's budget; defaults to the standard one.
	 * @param (callable(): int)|null    $now    Clock; defaults to time().
	 * @throws \InvalidArgumentException For a job ID that can't name a hook.
	 */
	public function __construct( array $jobs, JobStatus $status, ?callable $budget = null, ?callable $now = null ) {
		foreach ( $jobs as $job ) {
			if ( ! preg_match( '/^[a-z0-9_]{1,40}$/', $job->id() ) ) {
				throw new \InvalidArgumentException( 'Job IDs are lowercase letters, digits and underscores.' );
			}
			$this->jobs[ $job->id() ] = $job;
		}
		$this->status = $status;
		$this->budget = $budget ?? static function (): Budget {
			return new Budget();
		};
		$this->now    = $now ?? static function (): int {
			return time();
		};
	}

	/**
	 * The recurring jobs' health (JobStatus::health()), by job ID.
	 *
	 * @return array<string, string>
	 */
	public function health(): array {
		$now    = (int) ( $this->now )();
		$health = array();
		foreach ( $this->jobs as $id => $job ) {
			if ( $job->interval() > 0 ) {
				$health[ $id ] = $this->status->health( $id, $job->interval(), $now );
			}
		}
		return $health;
	}

	/**
	 * Hook name for a job.
	 *
	 * @param string $id Job ID.
	 * @return string
	 */
	public static function hook( string $id ): string {
		return self::HOOK_PREFIX . $id;
	}

	/**
	 * Hook the job callbacks, and schedule recurring jobs once Action
	 * Scheduler is ready.
	 *
	 * @return void
	 */
	public function register(): void {
		foreach ( array_keys( $this->jobs ) as $id ) {
			add_action(
				self::hook( $id ),
				function ( $cursor = array() ) use ( $id ): void {
					$this->handle( $id, is_array( $cursor ) ? $cursor : array() );
				}
			);
		}
		add_action( 'action_scheduler_init', array( $this, 'maybe_schedule' ) );
	}

	/**
	 * On action_scheduler_init: schedule recurring jobs, on the requests where
	 * Action Scheduler runs (admin, cron, WP-CLI), not on every page view.
	 *
	 * @return void
	 */
	public function maybe_schedule(): void {
		if ( is_admin() || wp_doing_cron() || ( defined( 'WP_CLI' ) && WP_CLI ) ) {
			$this->schedule();
		}
	}

	/**
	 * Schedule each recurring job that isn't scheduled yet.
	 *
	 * @return void
	 */
	public function schedule(): void {
		foreach ( $this->jobs as $id => $job ) {
			if ( $job->interval() < 1 || false !== as_has_scheduled_action( self::hook( $id ), array(), self::GROUP ) ) {
				continue;
			}
			as_schedule_recurring_action( ( $this->now )() + self::FIRST_RUN_DELAY, $job->interval(), self::hook( $id ), array(), self::GROUP, true );
		}
	}

	/**
	 * Run a job soon (as an async action), from the start or from a cursor,
	 * unless the same run is already queued.
	 *
	 * @param string               $id     Job ID.
	 * @param array<string, mixed> $cursor Where to start.
	 * @return void
	 */
	public function queue( string $id, array $cursor = array() ): void {
		if ( isset( $this->jobs[ $id ] ) && false === as_has_scheduled_action( self::hook( $id ), array( $cursor ), self::GROUP ) ) {
			as_enqueue_async_action( self::hook( $id ), array( $cursor ), self::GROUP );
		}
	}

	/**
	 * Run a job once: what Action Scheduler calls.
	 *
	 * @param string               $id     Job ID.
	 * @param array<string, mixed> $cursor Where the last run stopped; empty for a new start.
	 * @return string 'done', 'continued', 'skipped' (already running or continuing) or 'unknown'.
	 * @throws \Throwable What the job threw, after recording it; Action Scheduler marks the action failed.
	 */
	public function handle( string $id, array $cursor ): string {
		$job = $this->jobs[ $id ] ?? null;
		if ( null === $job ) {
			return 'unknown';
		}

		$now = ( $this->now )();
		// A fresh start while earlier work continues would do it twice.
		if ( ! $cursor && $this->status->continuing( $id, $now ) ) {
			$this->status->update( $id, array( 'last_skipped' => $now ) );
			return 'skipped';
		}
		if ( ! $this->lock( $id, $now ) ) {
			// Keep the continuation: try it again shortly.
			if ( $cursor ) {
				as_schedule_single_action( $now + self::RETRY_SECONDS, self::hook( $id ), array( $cursor ), self::GROUP );
			}
			$this->status->update( $id, array( 'last_skipped' => $now ) );
			return 'skipped';
		}

		$started = microtime( true );
		$this->status->update( $id, array( 'last_started' => $now ) );
		try {
			$next = $job->run( $cursor, ( $this->budget )() );
		} catch ( \Throwable $e ) {
			$this->status->update(
				$id,
				array(
					'last_finished'    => ( $this->now )(),
					'last_outcome'     => 'failed',
					'last_error'       => substr( $e->getMessage(), 0, 500 ),
					'continuing_since' => 0,
				)
			);
			$this->unlock( $id );
			throw $e;
		}

		$finished = ( $this->now )();
		$fields   = array(
			'last_duration_ms' => (int) round( ( microtime( true ) - $started ) * 1000 ),
			'last_peak_memory' => memory_get_peak_usage(),
			'last_error'       => '',
		);
		if ( null === $next ) {
			$fields += array(
				'last_finished'    => $finished,
				'last_outcome'     => 'done',
				'continuing_since' => 0,
			);
		} else {
			as_enqueue_async_action( self::hook( $id ), array( $next ), self::GROUP );
			$fields += array(
				'last_outcome'     => 'continued',
				'continuing_since' => $cursor ? (int) ( $this->status->get( $id )['continuing_since'] ?? $finished ) : $finished,
			);
		}
		$this->status->update( $id, $fields );
		$this->unlock( $id );

		return null === $next ? 'done' : 'continued';
	}

	/**
	 * How many of the plugin's actions are still waiting to run, due at or
	 * before a time.
	 *
	 * @param int $before Unix time.
	 * @param int $limit  Most to count.
	 * @return int
	 */
	public static function overdue( int $before, int $limit ): int {
		if ( ! function_exists( 'as_get_scheduled_actions' ) ) {
			return 0;
		}
		return count(
			as_get_scheduled_actions(
				array(
					'group'        => self::GROUP,
					'status'       => 'pending',
					'date'         => gmdate( 'Y-m-d H:i:s', $before ),
					'date_compare' => '<=',
					'per_page'     => $limit,
				),
				'ids'
			)
		);
	}

	/**
	 * Cancel every pending action of the plugin (on deactivation).
	 *
	 * @return void
	 */
	public static function unschedule_all(): void {
		if ( function_exists( 'as_unschedule_all_actions' ) ) {
			as_unschedule_all_actions( '', array(), self::GROUP );
		}
	}

	/**
	 * Take a job's run lock.
	 *
	 * @param string $id  Job ID.
	 * @param int    $now Current Unix time.
	 * @return bool False when another run holds it.
	 */
	private function lock( string $id, int $now ): bool {
		$name = self::LOCK_PREFIX . $id;
		if ( add_option( $name, $now + self::LOCK_SECONDS, '', false ) ) {
			return true;
		}
		if ( (int) get_option( $name, 0 ) > $now ) {
			return false;
		}
		// A run that died without unlocking.
		update_option( $name, $now + self::LOCK_SECONDS, false );
		return true;
	}

	/**
	 * Release a job's run lock.
	 *
	 * @param string $id Job ID.
	 * @return void
	 */
	private function unlock( string $id ): void {
		delete_option( self::LOCK_PREFIX . $id );
	}
}
