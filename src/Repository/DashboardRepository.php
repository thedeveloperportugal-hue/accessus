<?php
/**
 * Dashboard queries.
 *
 * @package Accessus
 */

namespace Accessus\Repository;

use Accessus\Database\Schema;

/**
 * The dashboard's queries (M2-14) beyond the totals the snapshots share
 * (SnapshotRepository::totals()): the rules with the most impact, and when a
 * page was last scanned.
 */
final class DashboardRepository extends Repository {

	/** Impact weight per severity: 1 critical counts 4, 4 low counts 1. */
	public const WEIGHT_BASE = 5;

	/**
	 * Base table name.
	 *
	 * @return string
	 */
	protected function base_table(): string {
		return Schema::ISSUES;
	}

	/**
	 * Read-only.
	 *
	 * @return array<string, string>
	 */
	protected function columns(): array {
		return array();
	}

	/**
	 * The rules with the most impact: pages with the rule open × the
	 * severity's weight (critical 4 to low 1), then the most pages, then by
	 * rule ID. Issues count once per page and fingerprint, on inventory URLs,
	 * as in the totals: both come from SnapshotRepository::rule_counts().
	 *
	 * @param int                                   $limit       Rules.
	 * @param array<int, array<string, mixed>>|null $rule_counts From SnapshotRepository::rule_counts(), when the caller has them already.
	 * @return array<int, array{rule_id: string, severity: int, pages: int, issues: int, impact: int}>
	 */
	public function top_rules( int $limit, ?array $rule_counts = null ): array {
		$top = array();
		foreach ( $rule_counts ?? ( new SnapshotRepository( $this->wpdb ) )->rule_counts() as $row ) {
			if ( 'open' !== $row['state'] ) {
				continue;
			}
			$severity = (int) $row['severity'];
			$pages    = (int) $row['pages'];
			$top[]    = array(
				'rule_id'  => (string) $row['rule_id'],
				'severity' => $severity,
				'pages'    => $pages,
				'issues'   => (int) $row['issues'],
				'impact'   => $pages * ( self::WEIGHT_BASE - $severity ),
			);
		}

		// Ties keep the rows' order: by rule ID, in the database's collation.
		// The keys break ties, as usort isn't stable before PHP 8.
		uksort(
			$top,
			static function ( int $a, int $b ) use ( $top ): int {
				return array( $top[ $b ]['impact'], $top[ $b ]['pages'], $a ) <=> array( $top[ $a ]['impact'], $top[ $a ]['pages'], $b );
			}
		);
		return array_slice( array_values( $top ), 0, max( 1, $limit ) );
	}

	/**
	 * When an inventory page was last scanned in the browser, by any kind of
	 * scan (a run, the editor, Scan a URL).
	 *
	 * @return string|null UTC time, or null when none was.
	 */
	public function last_page_scan(): ?string {
		$last = $this->fetch(
			'SELECT MAX(u.last_scan_at) AS last_scan_at FROM %i u WHERE ' . UrlRepository::IN_INVENTORY,
			array( $this->wpdb->prefix . Schema::URLS )
		)[0]['last_scan_at'] ?? null;
		return is_string( $last ) && '' !== $last ? $last : null;
	}
}
