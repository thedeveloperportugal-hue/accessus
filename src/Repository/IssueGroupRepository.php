<?php
/**
 * Issue group repository.
 *
 * @package Accessus
 */

namespace Accessus\Repository;

use Accessus\Database\Schema;
use Accessus\Repository\Contracts\GroupStore;

/**
 * Template-level issues (M1-16): the same issue (one fingerprint) across
 * pages, stored once as an issue group with how many pages have it.
 *
 * - A fingerprint gets a group (scope "template") when it is on at least
 *   MIN_PAGES pages, or inside a banner, contentinfo, navigation or
 *   complementary landmark (the site's header, footer, menus and sidebars).
 * - page_count is the number of URLs in the inventory where the issue is open
 *   or dismissed. It goes down as pages lose the issue or leave the
 *   inventory; at 0 the group is resolved, and it reopens if the issue comes
 *   back. When every issue in it
 *   is dismissed (M1-17), the group is dismissed. A group is kept once
 *   made, even below MIN_PAGES, so it doesn't flicker as pages are rescanned.
 * - Its issues carry its ID in group_id.
 *
 * recalculate() works on given fingerprints in batches of BATCH, with a
 * fixed number of queries per batch; recalculate_object() on those of one
 * post or term; recalculate_all() walks every fingerprint.
 */
class IssueGroupRepository extends Repository implements GroupStore {

	/** Pages after which an issue is template-level. */
	public const MIN_PAGES = 3;

	/** Landmarks whose issues are template-level wherever they are found. */
	public const TEMPLATE_LANDMARKS = array( 'banner', 'complementary', 'contentinfo', 'navigation' );

	/** Fingerprints per batch. */
	public const BATCH = 500;

	/** Group scope for template-level issues. */
	public const SCOPE_TEMPLATE = 'template';

	/**
	 * Base table name.
	 *
	 * @return string
	 */
	protected function base_table(): string {
		return Schema::ISSUE_GROUPS;
	}

	/**
	 * Writable columns.
	 *
	 * @return array<string, string>
	 */
	protected function columns(): array {
		return array(
			'fingerprint' => '%s',
			'rule_id'     => '%s',
			'scope'       => '%s',
			'state'       => '%s',
			'severity'    => '%d',
			'type'        => '%s',
			'page_count'  => '%d',
			'landmark'    => '%s',
			'snippet'     => '%s',
			'first_seen'  => '%s',
			'last_seen'   => '%s',
		);
	}

	/**
	 * Columns results may be ordered by.
	 *
	 * @return string[]
	 */
	protected function orderable(): array {
		return array( 'id', 'page_count', 'last_seen', 'first_seen', 'rule_id' );
	}

	/**
	 * Find a group by fingerprint.
	 *
	 * @param string $fingerprint Issue fingerprint.
	 * @return array<string, mixed>|null
	 */
	public function find_by_fingerprint( string $fingerprint ): ?array {
		$rows = $this->fetch( 'SELECT * FROM %i WHERE fingerprint = %s', array( $this->table(), $fingerprint ) );
		return $rows[0] ?? null;
	}

	/**
	 * Group, update or resolve the given fingerprints, and point their issues
	 * at their group.
	 *
	 * @param string[] $fingerprints Fingerprints whose issues changed.
	 * @param string   $now          UTC "Y-m-d H:i:s".
	 * @return array{grouped: int, resolved: int} Groups made or updated with pages, and groups at 0 pages.
	 */
	public function recalculate( array $fingerprints, string $now ): array {
		$totals = array(
			'grouped'  => 0,
			'resolved' => 0,
		);
		$unique = array_values( array_unique( array_map( 'strval', $fingerprints ) ) );
		foreach ( array_chunk( $unique, self::BATCH ) as $batch ) {
			foreach ( $this->recalculate_batch( $batch, $now ) as $key => $count ) {
				$totals[ $key ] += $count;
			}
		}
		return $totals;
	}

	/**
	 * Group, update or resolve the fingerprints of a post's or term's issues,
	 * at any of its URLs, in the inventory or not: when one joins or leaves
	 * the inventory, its issues start or stop counting.
	 *
	 * @param string $object_type Object type, e.g. 'post' or 'term'.
	 * @param int    $object_id   Object ID.
	 * @param string $now         UTC "Y-m-d H:i:s".
	 * @return array{grouped: int, resolved: int}
	 */
	public function recalculate_object( string $object_type, int $object_id, string $now ): array {
		$rows = $this->fetch(
			"SELECT DISTINCT i.fingerprint FROM %i i JOIN %i u ON u.id = i.url_id WHERE u.object_type = %s AND u.object_id = %d AND u.is_preview = 0 AND i.state IN ('open', 'dismissed')",
			array( $this->wpdb->prefix . Schema::ISSUES, $this->wpdb->prefix . Schema::URLS, $object_type, $object_id )
		);
		return $this->recalculate( array_column( $rows, 'fingerprint' ), $now );
	}

	/**
	 * Recalculate every group: each fingerprint with issues, then open groups
	 * whose issues are gone. Keyset batches, so memory stays flat.
	 *
	 * @param string $now UTC "Y-m-d H:i:s".
	 * @return array{grouped: int, resolved: int, batches: int}
	 */
	public function recalculate_all( string $now ): array {
		$totals = array(
			'grouped'  => 0,
			'resolved' => 0,
			'batches'  => 0,
		);
		$issues = $this->wpdb->prefix . Schema::ISSUES;
		$walks  = array(
			"SELECT DISTINCT fingerprint FROM %i WHERE fingerprint > %s AND state IN ('open', 'dismissed') ORDER BY fingerprint LIMIT %d" => $issues,
			"SELECT fingerprint FROM %i WHERE fingerprint > %s AND state = 'open' ORDER BY fingerprint LIMIT %d" => $this->table(),
		);
		foreach ( $walks as $sql => $table ) {
			$after = '';
			$more  = true;
			while ( $more ) {
				$batch = array_map( 'strval', array_column( $this->fetch( $sql, array( $table, $after, self::BATCH ) ), 'fingerprint' ) );
				if ( empty( $batch ) ) {
					break;
				}
				foreach ( $this->recalculate_batch( $batch, $now ) as $key => $count ) {
					$totals[ $key ] += $count;
				}
				++$totals['batches'];
				$after = (string) end( $batch );
				$more  = self::BATCH === count( $batch );
			}
		}
		return $totals;
	}

	/**
	 * One batch: count pages per fingerprint, upsert the groups that qualify
	 * or exist, and set group_id on their issues. Four queries.
	 *
	 * @param string[] $batch Fingerprints, at most BATCH.
	 * @param string   $now   UTC "Y-m-d H:i:s".
	 * @return array{grouped: int, resolved: int}
	 */
	private function recalculate_batch( array $batch, string $now ): array {
		$issues = $this->wpdb->prefix . Schema::ISSUES;
		$in     = implode( ', ', array_fill( 0, count( $batch ), '%s' ) );

		$stats = array();
		foreach ( $this->fetch(
			"SELECT i.fingerprint, MAX(i.rule_id) AS rule_id, MIN(i.severity) AS severity, MAX(i.type) AS type, MAX(i.landmark) AS landmark, MAX(i.snippet) AS snippet, COUNT(DISTINCT i.url_id) AS pages, SUM(CASE WHEN i.state = 'open' THEN 1 ELSE 0 END) AS open_issues, MIN(i.first_seen) AS first_seen, MAX(i.last_seen) AS last_seen FROM %i i WHERE i.fingerprint IN ($in) AND i.state IN ('open', 'dismissed') AND i.url_id IN ( SELECT u.id FROM %i u WHERE " . UrlRepository::IN_INVENTORY . ' ) GROUP BY i.fingerprint',
			array_merge( array( $issues ), $batch, array( $this->wpdb->prefix . Schema::URLS ) )
		) as $row ) {
			$stats[ (string) $row['fingerprint'] ] = $row;
		}

		$existing = array();
		foreach ( $this->fetch( "SELECT * FROM %i WHERE fingerprint IN ($in)", array_merge( array( $this->table() ), $batch ) ) as $row ) {
			$existing[ (string) $row['fingerprint'] ] = $row;
		}

		$rows    = array();
		$changes = array();
		$totals  = array(
			'grouped'  => 0,
			'resolved' => 0,
		);
		foreach ( $batch as $fingerprint ) {
			$stat  = $stats[ $fingerprint ] ?? null;
			$group = $existing[ $fingerprint ] ?? null;
			$pages = null === $stat ? 0 : (int) $stat['pages'];
			if ( null === $group && ( null === $stat || ! self::qualifies( $pages, (string) $stat['landmark'] ) ) ) {
				continue;
			}
			$source = $stat ?? $group;
			$rows[] = array(
				$fingerprint,
				(string) $source['rule_id'],
				self::SCOPE_TEMPLATE,
				self::state( $pages, null === $stat ? 0 : (int) $stat['open_issues'] ),
				(int) ( $source['severity'] ?? 4 ),
				(string) ( $source['type'] ?? 'violation' ),
				$pages,
				(string) $source['landmark'],
				(string) $source['snippet'],
				(string) ( $group['first_seen'] ?? $source['first_seen'] ),
				$pages > 0 ? (string) $stat['last_seen'] : (string) ( $group['last_seen'] ?? $now ),
			);
			++$totals[ $pages > 0 ? 'grouped' : 'resolved' ];
			$before = (string) ( $group['state'] ?? '' );
			$after  = self::state( $pages, null === $stat ? 0 : (int) $stat['open_issues'] );
			if ( $before !== $after && ( 'open' === $after || 'resolved' === $after ) ) {
				$changes[] = array( $after, $fingerprint, (string) $source['rule_id'] );
			}
		}
		if ( empty( $rows ) ) {
			return $totals;
		}

		// Insert new groups and update existing ones in one statement; the
		// scope, rule and first_seen of an existing group stay as they are.
		// Pages that share these groups are often scanned at the same time.
		$this->execute_retrying(
			'INSERT INTO %i (fingerprint, rule_id, scope, state, severity, type, page_count, landmark, snippet, first_seen, last_seen) VALUES '
				. implode( ', ', array_fill( 0, count( $rows ), '(%s, %s, %s, %s, %d, %s, %d, %s, %s, %s, %s)' ) )
				. ' ON DUPLICATE KEY UPDATE state = VALUES(state), severity = VALUES(severity), type = VALUES(type), page_count = VALUES(page_count), snippet = VALUES(snippet), last_seen = VALUES(last_seen)',
			array_merge( array( $this->table() ), ...$rows )
		);

		$grouped = array_column( $rows, 0 );
		$in      = implode( ', ', array_fill( 0, count( $grouped ), '%s' ) );
		$this->execute_retrying(
			"UPDATE %i SET group_id = COALESCE( ( SELECT g.id FROM %i g WHERE g.fingerprint = %i.fingerprint ), 0 ) WHERE fingerprint IN ($in)",
			array_merge( array( $issues, $this->table(), $issues ), $grouped )
		);

		// After the write, so a listener reads the group as it is now.
		foreach ( $changes as list( $state, $fingerprint, $rule_id ) ) {
			if ( 'open' === $state ) {
				/**
				 * A template-level group has opened: new, or back after it was
				 * resolved or dismissed. Its fingerprint stays the same across scans.
				 *
				 * @param string $fingerprint The group's fingerprint.
				 * @param string $rule_id     Its rule.
				 */
				do_action( 'accessus_group_opened', $fingerprint, $rule_id );
			} else {
				/**
				 * A template-level group is resolved: no page has its issue any more.
				 *
				 * @param string $fingerprint The group's fingerprint.
				 * @param string $rule_id     Its rule.
				 */
				do_action( 'accessus_group_resolved', $fingerprint, $rule_id );
			}
		}
		return $totals;
	}

	/**
	 * A group's state: resolved on no pages, dismissed when every issue in it
	 * is dismissed (site-wide, or on each page), else open.
	 *
	 * @param int $pages       Pages with the issue open or dismissed.
	 * @param int $open_issues Issues in the group still open.
	 * @return string
	 */
	public static function state( int $pages, int $open_issues ): string {
		if ( 0 === $pages ) {
			return 'resolved';
		}
		return 0 === $open_issues ? 'dismissed' : 'open';
	}

	/**
	 * Whether a fingerprint is template-level.
	 *
	 * @param int    $pages    Pages with the issue.
	 * @param string $landmark Landmark role the issue is in.
	 * @return bool
	 */
	public static function qualifies( int $pages, string $landmark ): bool {
		return $pages >= self::MIN_PAGES || ( $pages > 0 && in_array( $landmark, self::TEMPLATE_LANDMARKS, true ) );
	}
}
