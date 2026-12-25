<?php
/**
 * Preliminary issues: watchdog findings not confirmed by a scan.
 *
 * @package Accessus
 */

namespace Accessus\Repository;

use Accessus\Database\Schema;

/**
 * Watchdog findings in the issues table (M2-10): source 'watchdog', viewport
 * 'watchdog' and state 'preliminary'. The state keeps them out of every count,
 * score and group, which read open and dismissed issues; the viewport keeps
 * them apart from a scan's issues with the same fingerprint.
 */
final class PreliminaryRepository extends Repository {

	/**
	 * Base table name.
	 *
	 * @return string
	 */
	protected function base_table(): string {
		return Schema::ISSUES;
	}

	/**
	 * Writable columns.
	 *
	 * @return array<string, string>
	 */
	protected function columns(): array {
		return array(
			'url_id'            => '%d',
			'rule_id'           => '%s',
			'fingerprint'       => '%s',
			'snippet_hash'      => '%s',
			'location_hash'     => '%s',
			'viewport'          => '%s',
			'type'              => '%s',
			'severity'          => '%d',
			'confidence'        => '%s',
			'source'            => '%s',
			'state'             => '%s',
			'selector'          => '%s',
			'ancestry'          => '%s',
			'xpath'             => '%s',
			'snippet'           => '%s',
			'landmark'          => '%s',
			'landmark_selector' => '%s',
			'path'              => '%s',
			'details'           => '%s',
			'first_seen'        => '%s',
			'last_seen'         => '%s',
		);
	}

	/**
	 * The scan's issues on a URL, at every viewport and in every state, to
	 * match findings against.
	 *
	 * @param int $url_id URL ID.
	 * @return array<int, array<string, mixed>>
	 */
	public function known( int $url_id ): array {
		return $this->fetch(
			"SELECT rule_id, fingerprint, landmark, path, snippet_hash, state, viewport FROM %i WHERE url_id = %d AND source = 'engine'",
			array( $this->table(), $url_id )
		);
	}

	/**
	 * The preliminary issues of a URL.
	 *
	 * @param int $url_id URL ID.
	 * @return array<int, array<string, mixed>>
	 */
	public function for_url( int $url_id ): array {
		return $this->fetch(
			'SELECT id, rule_id, fingerprint, landmark, path, snippet_hash, severity, type, first_seen FROM %i WHERE url_id = %d AND state = %s',
			array( $this->table(), $url_id, IssueRepository::PRELIMINARY )
		);
	}

	/**
	 * Make these a URL's preliminary issues: add new ones, keep those found
	 * again (with their first_seen), and remove the rest.
	 *
	 * @param int                              $url_id URL ID.
	 * @param array<int, array<string, mixed>> $rows   Issues: rule_id, fingerprint, snippet_hash, location_hash, type, severity, confidence, selector, snippet, landmark, landmark_selector, path, details (JSON).
	 * @param string                           $now    UTC time.
	 * @return array{added: int, kept: int, removed: int}
	 */
	public function replace( int $url_id, array $rows, string $now ): array {
		$existing = array();
		foreach ( $this->for_url( $url_id ) as $row ) {
			$existing[ (string) $row['fingerprint'] ] = (int) $row['id'];
		}
		$incoming = array();
		foreach ( $rows as $row ) {
			$incoming[ (string) $row['fingerprint'] ] = $row;
		}

		$remove = array_values( array_diff_key( $existing, $incoming ) );
		$keep   = array_values( array_intersect_key( $existing, $incoming ) );
		$add    = array_values( array_diff_key( $incoming, $existing ) );

		if ( $remove ) {
			$this->execute( 'DELETE FROM %i WHERE id IN (' . self::placeholders( count( $remove ) ) . ')', array_merge( array( $this->table() ), $remove ) );
		}
		if ( $keep ) {
			$this->execute( 'UPDATE %i SET last_seen = %s WHERE id IN (' . self::placeholders( count( $keep ) ) . ')', array_merge( array( $this->table(), $now ), $keep ) );
		}
		foreach ( $add as $row ) {
			$this->insert(
				array(
					'url_id'            => $url_id,
					'rule_id'           => (string) $row['rule_id'],
					'fingerprint'       => (string) $row['fingerprint'],
					'snippet_hash'      => (string) $row['snippet_hash'],
					'location_hash'     => (string) ( $row['location_hash'] ?? '' ),
					'viewport'          => IssueRepository::WATCHDOG_VIEWPORT,
					'type'              => (string) $row['type'],
					'severity'          => (int) $row['severity'],
					'confidence'        => (string) $row['confidence'],
					'source'            => 'watchdog',
					'state'             => IssueRepository::PRELIMINARY,
					'selector'          => (string) $row['selector'],
					'ancestry'          => '',
					'xpath'             => '',
					'snippet'           => (string) $row['snippet'],
					'landmark'          => (string) $row['landmark'],
					'landmark_selector' => (string) $row['landmark_selector'],
					'path'              => (string) $row['path'],
					'details'           => (string) ( $row['details'] ?? '' ),
					'first_seen'        => $now,
					'last_seen'         => $now,
				)
			);
		}
		return array(
			'added'   => count( $add ),
			'kept'    => count( $keep ),
			'removed' => count( $remove ),
		);
	}

	/**
	 * Remove a URL's preliminary issues.
	 *
	 * @param int $url_id URL ID.
	 * @return int Rows removed.
	 */
	public function delete_for_url( int $url_id ): int {
		return (int) $this->execute( 'DELETE FROM %i WHERE url_id = %d AND state = %s', array( $this->table(), $url_id, IssueRepository::PRELIMINARY ) );
	}

	/**
	 * Preliminary issues on the site's inventory URLs: how many, on how many
	 * pages, and how many are critical (severity 1).
	 *
	 * @return array{issues: int, pages: int, critical: int}
	 */
	public function totals(): array {
		$row = $this->fetch(
			'SELECT COUNT(*) AS issues, COUNT(DISTINCT i.url_id) AS pages, SUM(CASE WHEN i.severity = 1 THEN 1 ELSE 0 END) AS critical FROM %i i JOIN %i u ON u.id = i.url_id WHERE i.state = %s AND ' . UrlRepository::IN_INVENTORY,
			array( $this->table(), $this->wpdb->prefix . Schema::URLS, IssueRepository::PRELIMINARY )
		)[0] ?? array();
		return array(
			'issues'   => (int) ( $row['issues'] ?? 0 ),
			'pages'    => (int) ( $row['pages'] ?? 0 ),
			'critical' => (int) ( $row['critical'] ?? 0 ),
		);
	}

	/**
	 * Placeholders for an IN list of IDs.
	 *
	 * @param int $count How many.
	 * @return string
	 */
	private static function placeholders( int $count ): string {
		return implode( ', ', array_fill( 0, $count, '%d' ) );
	}
}
