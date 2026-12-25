<?php
/**
 * Full-site scan runs: the server side of the browser queue.
 *
 * @package Accessus
 */

namespace Accessus\Queue;

use Accessus\Repository\Contracts\QueueStore;
use Accessus\Repository\Contracts\RunControlStore;
use Accessus\Repository\Contracts\UrlStore;

/**
 * Rules of the queue (M1-12):
 *
 * - One active run (running or paused) per site. Starting a second one returns
 *   the active run, which other browsers join as extra workers.
 * - Workers claim a few URLs at a time under a lease (120 s by default) and
 *   report each one. A lease that expires (a closed tab) puts the URL back, so
 *   nothing is stranded and, because reports must present the lease, nothing
 *   is counted twice.
 * - A URL is tried at most MAX_ATTEMPTS times (two retries), with exponential
 *   backoff between them.
 * - Claims follow the run's throttle: one page load per throttle_ms across all
 *   workers. A claim that comes too early gets "retry after".
 */
final class RunService {

	/** Tries per URL: the first and two retries. */
	public const MAX_ATTEMPTS = 3;

	/** Seconds before the first retry; doubles for each one after. */
	public const BACKOFF = 30;

	/** Default lease, in seconds. */
	public const LEASE = 120;

	/** Default server throttle between page loads, in milliseconds. */
	public const THROTTLE_MS = 1000;

	/** Option used as a lock so two requests can't start two runs. */
	public const LOCK = 'accessus_run_lock';

	public const MODES = array( 'incremental', 'full' );

	/**
	 * Runs.
	 *
	 * @var RunControlStore
	 */
	private $runs;

	/**
	 * Queue rows.
	 *
	 * @var QueueStore
	 */
	private $queue;

	/**
	 * URLs, to record failures.
	 *
	 * @var UrlStore
	 */
	private $urls;

	/**
	 * Current time in seconds (float).
	 *
	 * @var callable(): float
	 */
	private $clock;

	/**
	 * Which URLs an incremental run takes; without it, only the checks that
	 * need no values (see UrlRepository::stale_condition()).
	 *
	 * @var Staleness|null
	 */
	private $staleness;

	/**
	 * Constructor.
	 *
	 * @param RunControlStore $runs  Runs.
	 * @param QueueStore      $queue Queue rows.
	 * @param UrlStore        $urls      URLs.
	 * @param callable|null   $clock     Returns Unix time as a float; defaults to microtime( true ).
	 * @param Staleness|null  $staleness Which URLs an incremental run takes.
	 */
	public function __construct( RunControlStore $runs, QueueStore $queue, UrlStore $urls, ?callable $clock = null, ?Staleness $staleness = null ) {
		$this->runs      = $runs;
		$this->queue     = $queue;
		$this->urls      = $urls;
		$this->clock     = $clock ?? static function (): float {
			return microtime( true );
		};
		$this->staleness = $staleness;
	}

	/**
	 * Now, as a float.
	 *
	 * @return float
	 */
	private function time(): float {
		return (float) call_user_func( $this->clock );
	}

	/**
	 * A time as UTC "Y-m-d H:i:s".
	 *
	 * @param float $time Unix time.
	 * @return string
	 */
	private static function at( float $time ): string {
		return gmdate( 'Y-m-d H:i:s', (int) floor( $time ) );
	}

	/**
	 * Start a run, or return the active one.
	 *
	 * @param string $mode        'incremental' or 'full'.
	 * @param int    $user_id     User starting it.
	 * @param int    $throttle_ms Server throttle between page loads.
	 * @return array{run: array<string, mixed>, created: bool}
	 */
	public function start( string $mode, int $user_id, int $throttle_ms = self::THROTTLE_MS ): array {
		$active = $this->runs->active();
		if ( null !== $active ) {
			return array(
				'run'     => $active,
				'created' => false,
			);
		}

		// add_option() is atomic: only one request gets the lock. A lock older
		// than a minute was left by a request that died.
		$now = $this->time();
		if ( ! add_option( self::LOCK, (string) (int) $now, '', false ) ) {
			if ( $now - (int) get_option( self::LOCK, 0 ) < 60 ) {
				$active = $this->runs->active();
				return array(
					'run'     => $active ?? array(),
					'created' => false,
				);
			}
			update_option( self::LOCK, (string) (int) $now, false );
		}

		try {
			$active = $this->runs->active();
			if ( null !== $active ) {
				return array(
					'run'     => $active,
					'created' => false,
				);
			}
			$at    = self::at( $now );
			$id    = $this->runs->insert(
				array(
					'mode'        => $mode,
					'state'       => 'running',
					'started_by'  => $user_id,
					'throttle_ms' => max( 0, $throttle_ms ),
					'created_at'  => $at,
					'started_at'  => $at,
					'updated_at'  => $at,
				)
			);
			$total = $this->queue->enqueue_inventory(
				$id,
				$mode,
				$at,
				'incremental' === $mode && null !== $this->staleness ? $this->staleness->criteria( $now ) : array()
			);
			$this->runs->update( $id, array( 'total' => $total ) );
			$this->finish_if_empty( $id );
		} finally {
			delete_option( self::LOCK );
		}

		return array(
			'run'     => (array) $this->runs->find( $id ),
			'created' => true,
		);
	}

	/**
	 * Lease URLs to a worker.
	 *
	 * @param int $run_id        Run ID.
	 * @param int $count         Most URLs (1-10).
	 * @param int $lease_seconds Lease length.
	 * @return array{state: string, lease: string, items: array<int, array<string, mixed>>, retry_after: int}
	 *               retry_after: seconds to wait before claiming again (throttle or backoff), 0 when items were given.
	 */
	public function claim( int $run_id, int $count, int $lease_seconds = self::LEASE ): array {
		$run   = $this->runs->find( $run_id );
		$state = (string) ( $run['state'] ?? 'missing' );
		$empty = array(
			'state'       => $state,
			'lease'       => '',
			'items'       => array(),
			'retry_after' => 0,
		);
		if ( 'running' !== $state ) {
			return $empty;
		}

		$now    = $this->time();
		$now_ms = (int) floor( $now * 1000 );
		$wait   = (int) $run['next_claim_ms'] - $now_ms;
		if ( $wait > 0 ) {
			$empty['retry_after'] = (int) ceil( $wait / 1000 );
			return $empty;
		}
		// Reserve the throttle slots for this claim before leasing.
		$throttle = (int) $run['throttle_ms'];
		if ( ! $this->runs->take_claim_slot( $run_id, $now_ms, $now_ms + $count * $throttle ) ) {
			$empty['retry_after'] = max( 1, (int) ceil( $throttle / 1000 ) );
			return $empty;
		}

		$at     = self::at( $now );
		$failed = $this->queue->fail_expired( $run_id, $at, self::MAX_ATTEMPTS );
		if ( $failed > 0 ) {
			$this->runs->increment( $run_id, 'failed', $failed );
		}

		$lease = bin2hex( random_bytes( 16 ) );
		$items = $this->queue->claim( $run_id, $lease, $count, $at, self::at( $now + $lease_seconds ) );
		if ( count( $items ) < $count ) {
			// Give back the slots this claim didn't use.
			$this->runs->update( $run_id, array( 'next_claim_ms' => $now_ms + count( $items ) * $throttle ) );
		}

		if ( empty( $items ) ) {
			$this->finish_if_empty( $run_id );
			$run                  = (array) $this->runs->find( $run_id );
			$empty['state']       = (string) ( $run['state'] ?? $state );
			$empty['retry_after'] = $this->retry_after( $run_id, $now );
			return $empty;
		}

		return array(
			'state'       => 'running',
			'lease'       => $lease,
			'items'       => $items,
			'retry_after' => 0,
		);
	}

	/**
	 * Seconds until something may be claimable: the next retry, or a lease of
	 * another worker expiring. 0 when the run is finished.
	 *
	 * @param int   $run_id Run ID.
	 * @param float $now    Now.
	 * @return int
	 */
	private function retry_after( int $run_id, float $now ): int {
		$counts = $this->queue->count_by_state( $run_id );
		if ( 0 === ( $counts['queued'] ?? 0 ) + ( $counts['leased'] ?? 0 ) ) {
			return 0;
		}
		$due = $this->queue->next_retry_at( $run_id );
		$at  = null === $due ? 0 : (int) strtotime( $due . ' UTC' );
		return max( 1, min( self::LEASE, $at > 0 ? $at - (int) floor( $now ) : 5 ) );
	}

	/**
	 * A worker's result for one URL.
	 *
	 * @param int                $run_id   Run ID.
	 * @param int                $queue_id Queue row ID.
	 * @param string             $lease    Lease token from the claim.
	 * @param bool               $ok       Whether it was scanned (results already sent to POST /scan/results).
	 * @param string             $error    Why it could not be scanned.
	 * @param bool               $no_retry Don't retry: retrying can't help (redirect, missing page, blocked framing).
	 * @param array<string, int> $timing   duration_ms: how long the browser took for the page; response_ms: how long the server took to answer.
	 * @return string 'done', 'retry', 'failed', or 'lease_lost' when the lease expired and moved on.
	 */
	public function report( int $run_id, int $queue_id, string $lease, bool $ok, string $error = '', bool $no_retry = false, array $timing = array() ): string {
		$row = $this->queue->find_leased( $run_id, $queue_id, $lease );
		if ( null === $row ) {
			return 'lease_lost';
		}
		$now = $this->time();
		$at  = self::at( $now );

		if ( $ok ) {
			$result = $this->queue->close( $queue_id, $lease, 'done', '', null, $at, $timing ) ? 'done' : 'lease_lost';
			if ( 'done' === $result ) {
				$this->runs->increment( $run_id, 'done' );
			}
		} elseif ( ! $no_retry && (int) $row['attempts'] < self::MAX_ATTEMPTS ) {
			$delay  = self::BACKOFF * ( 2 ** ( max( 1, (int) $row['attempts'] ) - 1 ) );
			$result = $this->queue->close( $queue_id, $lease, 'queued', $error, self::at( $now + $delay ), $at, $timing ) ? 'retry' : 'lease_lost';
		} else {
			$result = $this->queue->close( $queue_id, $lease, 'failed', $error, null, $at, $timing ) ? 'failed' : 'lease_lost';
			if ( 'failed' === $result ) {
				$this->runs->increment( $run_id, 'failed' );
				$this->urls->record_scan( (int) $row['url_id'], null, 'error', $error );
			}
		}

		$this->finish_if_empty( $run_id );
		return $result;
	}

	/**
	 * Pause, resume or cancel.
	 *
	 * @param int    $run_id Run ID.
	 * @param string $action 'pause', 'resume' or 'cancel'.
	 * @return bool Whether the run was in a state that allows it.
	 */
	public function control( int $run_id, string $action ): bool {
		$run  = $this->runs->find( $run_id );
		$from = (string) ( $run['state'] ?? '' );
		$at   = self::at( $this->time() );
		$to   = array(
			'pause'  => array( 'running' => 'paused' ),
			'resume' => array( 'paused' => 'running' ),
			'cancel' => array(
				'running' => 'cancelled',
				'paused'  => 'cancelled',
			),
		)[ $action ][ $from ] ?? null;
		if ( null === $to ) {
			return false;
		}
		$fields = array(
			'state'      => $to,
			'updated_at' => $at,
		);
		if ( 'cancelled' === $to ) {
			$this->queue->cancel_open( $run_id, $at );
			$fields['finished_at'] = $at;
		}
		$updated = $this->runs->update( $run_id, $fields );
		if ( $updated && 'cancelled' === $to ) {
			self::finished( $run_id, $to );
		}
		return $updated;
	}

	/**
	 * Queue failed URLs again: all of them, or those with given errors. A run
	 * that was done starts running again.
	 *
	 * @param int      $run_id Run ID.
	 * @param string[] $errors Errors to retry; empty for every failure.
	 * @return int|null URLs queued again, or null when the run can't take them (cancelled or missing).
	 */
	public function retry( int $run_id, array $errors = array() ): ?int {
		$run   = $this->runs->find( $run_id );
		$state = (string) ( $run['state'] ?? '' );
		if ( ! in_array( $state, array( 'running', 'paused', 'done' ), true ) ) {
			return null;
		}
		$at     = self::at( $this->time() );
		$queued = $this->queue->requeue_failed( $run_id, $errors, $at );
		if ( $queued > 0 ) {
			$this->runs->update(
				$run_id,
				array(
					'state'       => 'done' === $state ? 'running' : $state,
					'failed'      => max( 0, (int) $run['failed'] - $queued ),
					'finished_at' => null,
					'updated_at'  => $at,
				)
			);
		}
		return $queued;
	}

	/**
	 * Mark a running run done when nothing is left to scan.
	 *
	 * @param int $run_id Run ID.
	 * @return void
	 */
	private function finish_if_empty( int $run_id ): void {
		$counts = $this->queue->count_by_state( $run_id );
		if ( 0 === ( $counts['queued'] ?? 0 ) + ( $counts['leased'] ?? 0 ) ) {
			$run = $this->runs->find( $run_id );
			if ( 'running' === ( $run['state'] ?? '' ) ) {
				$at = self::at( $this->time() );
				$this->runs->update(
					$run_id,
					array(
						'state'       => 'done',
						'finished_at' => $at,
						'updated_at'  => $at,
					)
				);
				self::finished( $run_id, 'done' );
			}
		}
	}

	/**
	 * Announce that a run ended, e.g. so issue groups are counted again
	 * (Scan\GroupRecount).
	 *
	 * @param int    $run_id Run ID.
	 * @param string $state  'done' or 'cancelled'.
	 * @return void
	 */
	private static function finished( int $run_id, string $state ): void {
		/**
		 * Fires when a scan run is done or cancelled.
		 *
		 * @param int    $run_id Run ID.
		 * @param string $state  'done' or 'cancelled'.
		 */
		do_action( 'accessus_run_finished', $run_id, $state );
	}

	/**
	 * Run stats: counts, rate, the latest errors and failures per error.
	 *
	 * @param int $run_id Run ID.
	 * @return array<string, mixed>|null Null when the run doesn't exist.
	 */
	public function stats( int $run_id ): ?array {
		$run = $this->runs->find( $run_id );
		if ( null === $run ) {
			return null;
		}
		$counts    = $this->queue->count_by_state( $run_id );
		$done      = (int) ( $counts['done'] ?? 0 );
		$remaining = (int) ( $counts['queued'] ?? 0 ) + (int) ( $counts['leased'] ?? 0 );
		$started   = isset( $run['started_at'] ) ? (int) strtotime( $run['started_at'] . ' UTC' ) : 0;
		$end       = ! empty( $run['finished_at'] ) ? (int) strtotime( $run['finished_at'] . ' UTC' ) : (int) floor( $this->time() );
		$minutes   = $started > 0 ? max( 1 / 60, ( $end - $started ) / 60 ) : 0;
		$rate      = $minutes > 0 ? round( $done / $minutes, 1 ) : 0.0;

		return array(
			'id'           => (int) $run['id'],
			'mode'         => (string) $run['mode'],
			'state'        => (string) $run['state'],
			'total'        => (int) $run['total'],
			'done'         => $done,
			'failed'       => (int) ( $counts['failed'] ?? 0 ),
			'cancelled'    => (int) ( $counts['cancelled'] ?? 0 ),
			'remaining'    => $remaining,
			'leased'       => (int) ( $counts['leased'] ?? 0 ),
			'issues_found' => (int) $run['issues_found'],
			'throttle_ms'  => (int) $run['throttle_ms'],
			'rate'         => $rate,
			'page_ms'      => $this->queue->timing( $run_id ),
			'eta_minutes'  => $rate > 0 && $remaining > 0 ? (int) ceil( $remaining / $rate ) : null,
			'started_by'   => (int) $run['started_by'],
			'started_at'   => $run['started_at'] ?? null,
			'finished_at'  => $run['finished_at'] ?? null,
			'errors'       => $this->queue->failures( $run_id ),
			'error_counts' => (object) $this->queue->failure_counts( $run_id ),
		);
	}
}
