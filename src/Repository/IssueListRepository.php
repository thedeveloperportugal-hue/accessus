<?php
/**
 * Issues list query.
 *
 * @package Accessus
 */

namespace Accessus\Repository;

use Accessus\Database\Schema;

/**
 * The alpha issues list (M1-18): page issues and template-level groups in one
 * table, so a footer problem on every page is one row ("248 pages"), not 248.
 *
 * - **Page issues:** issues in no group, on public, active URLs.
 * - **Groups:** template-level groups (M1-16), with their page count.
 * - **Filters** apply to both: rule or rules, severity, type, status; scope
 *   picks one side (page or template); post type matches a page issue's URL,
 *   or a group with at least one page of that post type; a group ID lists
 *   that group's issues, one per page.
 * - One UNION ALL query per page of results, plus two counts.
 */
final class IssueListRepository {

	/** Sortable columns. */
	public const SORTS = array( 'severity', 'pages', 'state', 'last_seen' );

	/**
	 * Database.
	 *
	 * @var \wpdb
	 */
	private $wpdb;

	/**
	 * Constructor.
	 *
	 * @param \wpdb $wpdb Database.
	 */
	public function __construct( \wpdb $wpdb ) {
		$this->wpdb = $wpdb;
	}

	/**
	 * One page of the list.
	 *
	 * @param array<string, mixed> $filters  rule_id, rule_ids, severity, type, state, scope ('page' or 'template'), post_type, group_id.
	 * @param string               $sort     One of SORTS.
	 * @param string               $order    'asc' or 'desc'.
	 * @param int                  $page     Page, from 1.
	 * @param int                  $per_page Rows per page.
	 * @throws \InvalidArgumentException For an unknown sort column.
	 * @return array{rows: array<int, array<string, mixed>>, total: int}
	 */
	public function page( array $filters, string $sort, string $order, int $page, int $per_page ): array {
		$rows  = $this->rows( $filters, $sort, $order, max( 1, $per_page ), max( 0, ( $page - 1 ) * $per_page ) );
		$total = 0;
		foreach ( $this->sides( $filters ) as $side ) {
			$total += (int) ( $this->fetch( 'SELECT COUNT(*) AS total ' . $side[1], $side[2] )[0]['total'] ?? 0 );
		}
		return array(
			'rows'  => $rows,
			'total' => $total,
		);
	}

	/**
	 * Some rows of the list, without counting them all, for reading it in
	 * batches.
	 *
	 * @param array<string, mixed> $filters Filters, as in page().
	 * @param string               $sort    One of SORTS.
	 * @param string               $order   'asc' or 'desc'.
	 * @param int                  $limit   Most rows.
	 * @param int                  $offset  Rows to skip.
	 * @throws \InvalidArgumentException For an unknown sort column.
	 * @return array<int, array<string, mixed>>
	 */
	public function rows( array $filters, string $sort, string $order, int $limit, int $offset ): array {
		if ( ! in_array( $sort, self::SORTS, true ) ) {
			throw new \InvalidArgumentException( 'Unknown sort column: ' . esc_html( $sort ) );
		}
		$direction = 'asc' === strtolower( $order ) ? 'ASC' : 'DESC';

		$parts = array();
		$args  = array();
		foreach ( $this->sides( $filters ) as list( $select, $from, $from_args ) ) {
			$parts[] = "$select $from";
			$args    = array_merge( $args, $from_args );
		}
		return $this->fetch(
			'SELECT * FROM ( ' . implode( ' UNION ALL ', $parts ) . " ) AS list ORDER BY $sort $direction, pages DESC, kind, id DESC LIMIT %d OFFSET %d",
			array_merge( $args, array( $limit, $offset ) )
		);
	}

	/**
	 * The parts of the UNION ALL the filters ask for.
	 *
	 * @param array<string, mixed> $filters Filters.
	 * @return array<int, array{0: string, 1: string, 2: array<int, mixed>}> SELECT, FROM and WHERE, and values.
	 */
	private function sides( array $filters ): array {
		$scope = (string) ( $filters['scope'] ?? '' );
		$sides = array();
		if ( 'template' !== $scope ) {
			list( $from, $from_args ) = $this->issues_from( $filters );
			$sides[]                  = array( "SELECT 'issue' AS kind, i.id AS id, i.rule_id AS rule_id, i.severity AS severity, i.type AS type, i.state AS state, 1 AS pages, i.url_id AS url_id, u.url AS url, u.object_subtype AS post_type, i.landmark AS landmark, i.snippet AS snippet, i.viewport AS viewport, i.reopen_reason AS reopen_reason, i.last_seen AS last_seen, i.fingerprint AS fingerprint", $from, $from_args );
		}
		if ( 'page' !== $scope && ! isset( $filters['group_id'] ) ) {
			list( $from, $from_args ) = $this->groups_from( $filters );
			$sides[]                  = array( "SELECT 'group' AS kind, g.id AS id, g.rule_id AS rule_id, g.severity AS severity, g.type AS type, g.state AS state, g.page_count AS pages, 0 AS url_id, '' AS url, '' AS post_type, g.landmark AS landmark, g.snippet AS snippet, '' AS viewport, '' AS reopen_reason, g.last_seen AS last_seen, g.fingerprint AS fingerprint", $from, $from_args );
		}
		return $sides;
	}

	/**
	 * FROM and WHERE for page issues.
	 *
	 * @param array<string, mixed> $filters Filters.
	 * @return array{0: string, 1: array<int, mixed>}
	 */
	private function issues_from( array $filters ): array {
		$sql                        = 'FROM %i i JOIN %i u ON u.id = i.url_id WHERE i.group_id = %d AND ' . UrlRepository::IN_INVENTORY;
		$args                       = array( $this->wpdb->prefix . Schema::ISSUES, $this->wpdb->prefix . Schema::URLS, (int) ( $filters['group_id'] ?? 0 ) );
		list( $where, $where_args ) = self::common( 'i', $filters );
		// Preliminary issues (M2-10) only when asked for: they aren't confirmed.
		if ( ! isset( $filters['state'] ) ) {
			$where       .= ' AND i.state <> %s';
			$where_args[] = IssueRepository::PRELIMINARY;
		}
		if ( isset( $filters['post_type'] ) ) {
			$where       .= ' AND u.object_subtype = %s';
			$where_args[] = (string) $filters['post_type'];
		}
		return array( $sql . $where, array_merge( $args, $where_args ) );
	}

	/**
	 * FROM and WHERE for groups.
	 *
	 * @param array<string, mixed> $filters Filters.
	 * @return array{0: string, 1: array<int, mixed>}
	 */
	private function groups_from( array $filters ): array {
		$sql                        = "FROM %i g WHERE g.scope = 'template'";
		$args                       = array( $this->wpdb->prefix . Schema::ISSUE_GROUPS );
		list( $where, $where_args ) = self::common( 'g', $filters );
		if ( isset( $filters['post_type'] ) ) {
			$where       .= " AND EXISTS ( SELECT 1 FROM %i gi JOIN %i gu ON gu.id = gi.url_id WHERE gi.group_id = g.id AND gi.state IN ('open', 'dismissed') AND gu.object_subtype = %s )";
			$where_args[] = $this->wpdb->prefix . Schema::ISSUES;
			$where_args[] = $this->wpdb->prefix . Schema::URLS;
			$where_args[] = (string) $filters['post_type'];
		}
		return array( $sql . $where, array_merge( $args, $where_args ) );
	}

	/**
	 * Conditions both sides share.
	 *
	 * @param string               $alias   Table alias.
	 * @param array<string, mixed> $filters Filters.
	 * @return array{0: string, 1: array<int, mixed>}
	 */
	private static function common( string $alias, array $filters ): array {
		$sql  = '';
		$args = array();
		foreach ( array(
			'rule_id'  => '%s',
			'severity' => '%d',
			'type'     => '%s',
			'state'    => '%s',
		) as $column => $format ) {
			if ( isset( $filters[ $column ] ) ) {
				$sql   .= " AND $alias.$column = $format";
				$args[] = $filters[ $column ];
			}
		}
		if ( isset( $filters['rule_ids'] ) ) {
			$rules = (array) $filters['rule_ids'];
			$sql  .= $rules ? " AND $alias.rule_id IN (" . implode( ', ', array_fill( 0, count( $rules ), '%s' ) ) . ')' : ' AND 1 = 0';
			$args  = array_merge( $args, $rules );
		}
		return array( $sql, $args );
	}

	/**
	 * Run a read query through $wpdb->prepare().
	 *
	 * @param string            $sql  SQL with placeholders.
	 * @param array<int, mixed> $args Values.
	 * @return array<int, array<string, mixed>>
	 */
	private function fetch( string $sql, array $args ): array {
		// phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared, WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, PluginCheck.Security.DirectDB.UnescapedDBParameter -- Prepared here; columns and directions come from allow-lists.
		$rows = $this->wpdb->get_results( $this->wpdb->prepare( $sql, ...$args ), ARRAY_A );
		return is_array( $rows ) ? $rows : array();
	}
}
