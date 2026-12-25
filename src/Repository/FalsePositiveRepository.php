<?php
/**
 * False-positive report repository.
 *
 * @package Accessus
 */

namespace Accessus\Repository;

use Accessus\Database\Schema;

/**
 * False-positive reports from dogfooding (M1-21), and the false-positive rate
 * per rule: of the issues a rule found on public pages, how many were
 * reported as false positives or dismissed with the "false positive" reason.
 */
final class FalsePositiveRepository extends Repository {

	/**
	 * Base table name.
	 *
	 * @return string
	 */
	protected function base_table(): string {
		return Schema::FP_REPORTS;
	}

	/**
	 * Writable columns.
	 *
	 * @return array<string, string>
	 */
	protected function columns(): array {
		return array(
			'issue_id'       => '%d',
			'url_id'         => '%d',
			'rule_id'        => '%s',
			'fingerprint'    => '%s',
			'viewport'       => '%s',
			'page_url'       => '%s',
			'selector'       => '%s',
			'snippet'        => '%s',
			'note'           => '%s',
			'user_id'        => '%d',
			'plugin_version' => '%s',
			'created_at'     => '%s',
		);
	}

	/**
	 * The latest reports.
	 *
	 * @param int $limit Most reports.
	 * @return array<int, array<string, mixed>>
	 */
	public function latest( int $limit ): array {
		return $this->fetch( 'SELECT * FROM %i ORDER BY id DESC LIMIT %d', array( $this->table(), max( 1, $limit ) ) );
	}

	/**
	 * Per rule: issues found on public pages (any state), the pages they are
	 * on, how many were reported, dismissed as false positives, and flagged by
	 * either. Most flagged first.
	 *
	 * @return array<int, array{rule_id: string, issues: int, pages: int, reported: int, dismissed: int, flagged: int}>
	 */
	public function rule_rates(): array {
		$rows = $this->fetch(
			"SELECT i.rule_id, COUNT(*) AS issues, COUNT(DISTINCT i.url_id) AS pages,
				SUM(CASE WHEN r.issue_id IS NOT NULL THEN 1 ELSE 0 END) AS reported,
				SUM(CASE WHEN i.state = 'dismissed' AND d.reason = 'false_positive' THEN 1 ELSE 0 END) AS dismissed,
				SUM(CASE WHEN r.issue_id IS NOT NULL OR ( i.state = 'dismissed' AND d.reason = 'false_positive' ) THEN 1 ELSE 0 END) AS flagged
			FROM %i i
			JOIN %i u ON u.id = i.url_id AND u.is_preview = 0
			LEFT JOIN %i d ON d.id = i.dismissal_id
			LEFT JOIN ( SELECT DISTINCT issue_id FROM %i ) r ON r.issue_id = i.id
			GROUP BY i.rule_id
			ORDER BY flagged DESC, issues DESC, i.rule_id",
			array(
				$this->wpdb->prefix . Schema::ISSUES,
				$this->wpdb->prefix . Schema::URLS,
				$this->wpdb->prefix . Schema::DISMISSALS,
				$this->table(),
			)
		);
		return array_map(
			static function ( array $row ): array {
				return array(
					'rule_id'   => (string) $row['rule_id'],
					'issues'    => (int) $row['issues'],
					'pages'     => (int) $row['pages'],
					'reported'  => (int) $row['reported'],
					'dismissed' => (int) $row['dismissed'],
					'flagged'   => (int) $row['flagged'],
				);
			},
			$rows
		);
	}
}
