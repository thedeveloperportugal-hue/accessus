<?php
/**
 * The dashboard's figures.
 *
 * @package Accessus
 */

namespace Accessus\Dashboard;

use Accessus\Contracts\Registrable;
use Accessus\Options;
use Accessus\Repository\DashboardRepository;
use Accessus\Repository\PreliminaryRepository;
use Accessus\Repository\SnapshotRepository;
use Accessus\Rest\Dates;

/**
 * Everything the dashboard shows but the trend (M2-14; the trend is
 * Accessus Pro's history).
 *
 * - **Aggregates, cached:** the totals (the snapshots' own, so the overview
 *   and the trend agree), the possible issues, and the top rules by impact.
 *   They're kept in an option and recomputed on the next read after results
 *   change (the accessus_results_changed and accessus_run_finished actions), or
 *   after MAX_AGE in case something else changed them.
 * - **Live:** the last scan, which is cheap.
 */
final class Summary implements Registrable {

	/** Seconds the cached aggregates are used without a change: 15 minutes. */
	public const MAX_AGE = 900;

	/** Rules in the top list. */
	public const TOP = 10;

	/** Action fired after scan results, dismissals or the inventory change. */
	public const CHANGED = 'accessus_results_changed';

	/**
	 * Totals.
	 *
	 * @var SnapshotRepository
	 */
	private $snapshots;

	/**
	 * Possible issues.
	 *
	 * @var PreliminaryRepository
	 */
	private $preliminary;

	/**
	 * Top rules and the last page scan.
	 *
	 * @var DashboardRepository
	 */
	private $dashboard;

	/**
	 * The last scan run's stats, or null when there was none.
	 *
	 * @var callable(): (array<string, mixed>|null)
	 */
	private $last_run;

	/**
	 * Current Unix time.
	 *
	 * @var callable(): int
	 */
	private $clock;

	/**
	 * Constructor.
	 *
	 * @param SnapshotRepository                      $snapshots   Totals.
	 * @param PreliminaryRepository                   $preliminary Possible issues.
	 * @param DashboardRepository                     $dashboard   Top rules and the last page scan.
	 * @param callable(): (array<string, mixed>|null) $last_run    The last scan run's stats (RunService::stats()).
	 * @param callable(): int|null                    $clock       Current Unix time; defaults to time().
	 */
	public function __construct( SnapshotRepository $snapshots, PreliminaryRepository $preliminary, DashboardRepository $dashboard, callable $last_run, ?callable $clock = null ) {
		$this->snapshots   = $snapshots;
		$this->preliminary = $preliminary;
		$this->dashboard   = $dashboard;
		$this->last_run    = $last_run;
		$this->clock       = $clock ?? 'time';
	}

	/**
	 * Clear the cache when results change.
	 *
	 * @return void
	 */
	public function register(): void {
		add_action( self::CHANGED, array( $this, 'invalidate' ), 10, 0 );
		add_action( 'accessus_run_finished', array( $this, 'invalidate' ), 10, 0 );
	}

	/**
	 * Drop the cached aggregates.
	 *
	 * @return void
	 */
	public function invalidate(): void {
		delete_option( Options::DASHBOARD_CACHE );
	}

	/**
	 * Everything the dashboard shows but the trend.
	 *
	 * @return array<string, mixed>
	 */
	public function get(): array {
		$aggregates = $this->aggregates();
		return array(
			'totals'      => $aggregates['totals'],
			'preliminary' => $aggregates['preliminary'],
			'top'         => $aggregates['top'],
			'last_scan'   => $this->last_scan(),
			'computed_at' => gmdate( DATE_RFC3339, (int) $aggregates['computed_at'] ),
		);
	}

	/**
	 * The aggregates, from the cache when it's fresh.
	 *
	 * @return array{computed_at: int, totals: array<string, int>, preliminary: array<string, int>, top: array<int, array<string, mixed>>}
	 */
	private function aggregates(): array {
		$now    = (int) ( $this->clock )();
		$cached = get_option( Options::DASHBOARD_CACHE );
		if ( is_array( $cached ) && isset( $cached['computed_at'], $cached['totals'], $cached['preliminary'], $cached['top'] ) && $now - (int) $cached['computed_at'] < self::MAX_AGE ) {
			return $cached;
		}

		// One pass over the issues for the totals and the top rules.
		$rule_counts = $this->snapshots->rule_counts();
		$totals      = $this->snapshots->totals( $rule_counts );
		unset( $totals['by_rule'] );
		$fresh = array(
			'computed_at' => $now,
			'totals'      => $totals,
			'preliminary' => $this->preliminary->totals(),
			'top'         => $this->dashboard->top_rules( self::TOP, $rule_counts ),
		);
		update_option( Options::DASHBOARD_CACHE, $fresh, false );
		return $fresh;
	}

	/**
	 * The last scan run, and the last time any page was scanned.
	 *
	 * @return array<string, mixed>
	 */
	private function last_scan(): array {
		$run = ( $this->last_run )();
		return array(
			'run'       => is_array( $run ) ? array(
				'id'          => (int) $run['id'],
				'mode'        => (string) $run['mode'],
				'state'       => (string) $run['state'],
				'total'       => (int) $run['total'],
				'done'        => (int) $run['done'],
				'failed'      => (int) $run['failed'],
				'started_at'  => Dates::to_rfc3339( $run['started_at'] ?? null ),
				'finished_at' => Dates::to_rfc3339( $run['finished_at'] ?? null ),
			) : null,
			'page_scan' => Dates::to_rfc3339( $this->dashboard->last_page_scan() ),
		);
	}
}
