<?php
/**
 * Daily snapshots of the site's totals.
 *
 * @package Accessus
 */

namespace Accessus\Repository;

use Accessus\Database\Schema;

/**
 * The history (M2-13): the site's totals worked out from the issues and URLs
 * tables (totals()), and stored once per day (save()).
 *
 * - **Pages:** inventory URLs (public, active); scanned, those whose last scan
 *   worked; clean, scanned with no open issue.
 * - **Issues:** on inventory URLs, counted once per page and fingerprint, so
 *   an issue found at both viewports counts once. Open ones by severity,
 *   dismissed and preliminary ones, and all three by rule.
 * - **Site-wide:** open template-level groups.
 *
 * The dashboard (M2-14) shows totals() as today's figures, so the trend and
 * the overview agree.
 */
final class SnapshotRepository extends Repository {

	/** Issue states the snapshots count. */
	public const STATES = array( 'open', 'dismissed', IssueRepository::PRELIMINARY );

	/** Open issues by severity: column per severity (1 critical to 4 low). */
	public const SEVERITIES = array(
		1 => 'critical',
		2 => 'high',
		3 => 'medium',
		4 => 'low',
	);

	/** Count columns, in the order they're returned. */
	public const COUNTS = array( 'pages', 'scanned', 'clean', 'open_issues', 'critical', 'high', 'medium', 'low', 'dismissed', 'preliminary', 'site_wide' );

	/**
	 * Base table name.
	 *
	 * @return string
	 */
	protected function base_table(): string {
		return Schema::SNAPSHOTS;
	}

	/**
	 * Writable columns.
	 *
	 * @return array<string, string>
	 */
	protected function columns(): array {
		$columns = array( 'snapshot_date' => '%s' );
		foreach ( self::COUNTS as $count ) {
			$columns[ $count ] = '%d';
		}
		return $columns + array(
			'by_rule'    => '%s',
			'created_at' => '%s',
			'updated_at' => '%s',
		);
	}

	/**
	 * Issues by rule and state, in one pass over the issues table: the totals
	 * and the dashboard's top rules (DashboardRepository::top_rules()) share
	 * it.
	 *
	 * Issues on inventory URLs count once per page and fingerprint (and rule
	 * and state), at their lowest severity: of the rows with the same page and
	 * fingerprint, at other viewports, only the one with the lowest severity
	 * (then the lowest ID) is kept. `pages` counts each page once, though the
	 * rule has issues on it at several severities.
	 *
	 * Portable: no window functions, WITH ROLLUP or temporary tables, which
	 * MySQL 5.7, MariaDB and SQLite don't all have. The NOT EXISTS reads the
	 * url_fingerprint_viewport index, where the viewport rules out most rows;
	 * grouping the rows per page and fingerprint first, in a derived table,
	 * was slower on 50,000 issues (a large temporary table). The rest of the
	 * comparison is one CASE, so no other index applies: SQLite otherwise
	 * reads the subquery through rule_state or state_severity, a scan per
	 * issue.
	 *
	 * On MySQL and MariaDB the subquery names that index (FORCE INDEX): right
	 * after a scan writes many issues, the table's statistics can lag, and
	 * MariaDB then read it through the fingerprint index instead, ~1,000 rows
	 * per issue on a template issue: 70 seconds for 50,000 issues in CI,
	 * against 0.3. SQLite has no such hint, and its own choice is checked by
	 * its tests.
	 *
	 * @return array<int, array{rule_id: string, state: string, severity: int, pages: int, issues: int, critical: int, high: int, medium: int, low: int}>
	 *         Ordered by rule ID. severity is the lowest; low counts the
	 *         issues at any other severity than critical, high and medium.
	 */
	public function rule_counts(): array {
		$issues = $this->wpdb->prefix . Schema::ISSUES;
		$rows   = $this->fetch(
			'SELECT i.rule_id, i.state, MIN(i.severity) AS severity, COUNT(DISTINCT i.url_id) AS pages, COUNT(*) AS issues,'
			. ' SUM(CASE WHEN i.severity = 1 THEN 1 ELSE 0 END) AS critical, SUM(CASE WHEN i.severity = 2 THEN 1 ELSE 0 END) AS high, SUM(CASE WHEN i.severity = 3 THEN 1 ELSE 0 END) AS medium'
			. ' FROM %i i JOIN %i u ON u.id = i.url_id WHERE ' . UrlRepository::IN_INVENTORY . ' AND i.state IN (%s, %s, %s)'
			. ' AND NOT EXISTS ( SELECT 1 FROM %i j' . ( self::on_mysql() ? ' FORCE INDEX (url_fingerprint_viewport)' : '' ) . ' WHERE j.url_id = i.url_id AND j.fingerprint = i.fingerprint AND j.viewport <> i.viewport'
			. ' AND CASE WHEN j.rule_id <> i.rule_id OR j.state <> i.state THEN 0 WHEN j.severity < i.severity THEN 1 WHEN j.severity = i.severity AND j.id < i.id THEN 1 ELSE 0 END = 1 )'
			. ' GROUP BY i.rule_id, i.state ORDER BY i.rule_id',
			array_merge( array( $issues, $this->wpdb->prefix . Schema::URLS ), self::STATES, array( $issues ) )
		);
		return array_map(
			static function ( array $row ): array {
				$counts = array(
					'issues'   => (int) $row['issues'],
					'critical' => (int) $row['critical'],
					'high'     => (int) $row['high'],
					'medium'   => (int) $row['medium'],
				);
				return array(
					'rule_id'  => (string) $row['rule_id'],
					'state'    => (string) $row['state'],
					'severity' => (int) $row['severity'],
					'pages'    => (int) $row['pages'],
				) + $counts + array( 'low' => $counts['issues'] - $counts['critical'] - $counts['high'] - $counts['medium'] );
			},
			$rows
		);
	}

	/**
	 * The site's totals now.
	 *
	 * @param array<int, array<string, mixed>>|null $rule_counts From rule_counts(), when the caller has them already.
	 * @return array<string, mixed> The COUNTS, and by_rule: rule ID => state => count.
	 */
	public function totals( ?array $rule_counts = null ): array {
		$issues = $this->wpdb->prefix . Schema::ISSUES;
		$urls   = $this->wpdb->prefix . Schema::URLS;
		$totals = array_fill_keys( self::COUNTS, 0 );

		$pages = $this->fetch(
			"SELECT COUNT(*) AS pages, SUM(CASE WHEN u.last_scan_at IS NOT NULL AND u.last_scan_status = 'ok' THEN 1 ELSE 0 END) AS scanned,"
			. " SUM(CASE WHEN u.last_scan_at IS NOT NULL AND u.last_scan_status = 'ok' AND NOT EXISTS ( SELECT 1 FROM %i i WHERE i.url_id = u.id AND i.state = 'open' ) THEN 1 ELSE 0 END) AS clean"
			. ' FROM %i u WHERE ' . UrlRepository::IN_INVENTORY,
			array( $issues, $urls )
		)[0] ?? array();
		foreach ( array( 'pages', 'scanned', 'clean' ) as $count ) {
			$totals[ $count ] = (int) ( $pages[ $count ] ?? 0 );
		}

		$by_rule = array();
		foreach ( $rule_counts ?? $this->rule_counts() as $row ) {
			$rule  = (string) $row['rule_id'];
			$state = (string) $row['state'];
			$count = (int) $row['issues'];

			$by_rule[ $rule ][ $state ] = (int) ( $by_rule[ $rule ][ $state ] ?? 0 ) + $count;
			if ( 'open' === $state ) {
				$totals['open_issues'] += $count;
				foreach ( self::SEVERITIES as $severity ) {
					$totals[ $severity ] += (int) $row[ $severity ];
				}
			} elseif ( 'dismissed' === $state ) {
				$totals['dismissed'] += $count;
			} else {
				$totals['preliminary'] += $count;
			}
		}

		$totals['site_wide'] = (int) ( $this->fetch(
			"SELECT COUNT(*) AS total FROM %i WHERE scope = 'template' AND state = 'open'",
			array( $this->wpdb->prefix . Schema::ISSUE_GROUPS )
		)[0]['total'] ?? 0 );

		$totals['by_rule'] = $by_rule;
		return $totals;
	}

	/**
	 * Store a day's totals, replacing any already stored for that day.
	 *
	 * @param string               $date   Day, Y-m-d.
	 * @param array<string, mixed> $totals From totals().
	 * @param string               $now    UTC time.
	 * @return bool
	 */
	public function save( string $date, array $totals, string $now ): bool {
		$data = array( 'snapshot_date' => $date );
		foreach ( self::COUNTS as $count ) {
			$data[ $count ] = (int) ( $totals[ $count ] ?? 0 );
		}
		$data['by_rule']    = (string) wp_json_encode( (object) ( $totals['by_rule'] ?? array() ) );
		$data['created_at'] = $now;
		$data['updated_at'] = $now;

		list( $columns, $placeholders, $values ) = $this->build_values( $data );

		$updates = array();
		foreach ( $columns as $column ) {
			if ( 'created_at' !== $column && 'snapshot_date' !== $column ) {
				$updates[] = $column . ' = VALUES(' . $column . ')';
			}
		}
		return false !== $this->execute(
			'INSERT INTO %i (' . implode( ', ', $columns ) . ') VALUES (' . implode( ', ', $placeholders ) . ') ON DUPLICATE KEY UPDATE ' . implode( ', ', $updates ),
			array_merge( array( $this->table() ), $values )
		);
	}

	/**
	 * Stored days from $from on, oldest first. Days the job didn't run are
	 * missing.
	 *
	 * @param string $from First day, Y-m-d.
	 * @return array<int, array<string, mixed>> Rows: date, the COUNTS as integers, by_rule decoded, updated_at.
	 */
	public function since( string $from ): array {
		$rows = $this->fetch(
			'SELECT * FROM %i WHERE snapshot_date >= %s ORDER BY snapshot_date',
			array( $this->table(), $from )
		);
		return array_map(
			static function ( array $row ): array {
				$day = array( 'date' => (string) $row['snapshot_date'] );
				foreach ( self::COUNTS as $count ) {
					$day[ $count ] = (int) ( $row[ $count ] ?? 0 );
				}
				$by_rule           = json_decode( (string) ( $row['by_rule'] ?? '' ), true );
				$day['by_rule']    = is_array( $by_rule ) ? $by_rule : array();
				$day['updated_at'] = (string) ( $row['updated_at'] ?? '' );
				return $day;
			},
			$rows
		);
	}

	/**
	 * Delete the days before $before.
	 *
	 * @param string $before First day to keep, Y-m-d.
	 * @return int Rows deleted.
	 */
	public function prune( string $before ): int {
		return (int) $this->execute( 'DELETE FROM %i WHERE snapshot_date < %s', array( $this->table(), $before ) );
	}
}
