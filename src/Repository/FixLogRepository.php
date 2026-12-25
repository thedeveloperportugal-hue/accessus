<?php
/**
 * Fix log storage.
 *
 * @package Accessus
 */

namespace Accessus\Repository;

use Accessus\Database\Schema;

/**
 * The fix_log table (M2-18): one row per day, fix and URL.
 */
class FixLogRepository extends Repository {

	/**
	 * URL => object fields, as the scan's results ingest uses for new URLs.
	 *
	 * @var callable|null
	 */
	private $resolve_object;

	/**
	 * Constructor.
	 *
	 * @param \wpdb         $wpdb           Database.
	 * @param callable|null $resolve_object URL => object fields (Scan\UrlResolver), to store a URL scanned for the first time.
	 */
	public function __construct( \wpdb $wpdb, ?callable $resolve_object = null ) {
		parent::__construct( $wpdb );
		$this->resolve_object = $resolve_object;
	}

	/**
	 * Base table name.
	 *
	 * @return string
	 */
	protected function base_table(): string {
		return Schema::FIX_LOG;
	}

	/**
	 * Writable columns.
	 *
	 * @return array<string, string>
	 */
	protected function columns(): array {
		return array(
			'log_date' => '%s',
			'fix_id'   => '%s',
			'url_id'   => '%d',
			'count'    => '%d',
		);
	}

	/**
	 * Store a page's counts for a day, replacing an earlier scan's.
	 *
	 * The page is rendered for the scan before its results are reported, so a
	 * URL scanned for the first time isn't stored yet. It's stored here as the
	 * results ingest would (M3-18: the release site, with no earlier scans,
	 * lost these counts).
	 *
	 * @param string             $url  Page.
	 * @param array<string, int> $hits Counts by fix ID.
	 * @param string             $date Date, Y-m-d.
	 * @return void
	 */
	public function record( string $url, array $hits, string $date ): void {
		$rows   = $this->fetch( 'SELECT id FROM %i WHERE url_hash = %s LIMIT 1', array( $this->wpdb->prefix . Schema::URLS, UrlRepository::hash( $url ) ) );
		$url_id = (int) ( $rows[0]['id'] ?? 0 );
		if ( 0 === $url_id && null !== $this->resolve_object ) {
			$url_id = ( new UrlRepository( $this->wpdb ) )->upsert(
				array(
					'url'    => $url,
					'status' => 'active',
				) + (array) call_user_func( $this->resolve_object, $url )
			);
		}
		if ( $url_id < 1 ) {
			return;
		}
		foreach ( $hits as $fix_id => $count ) {
			$this->execute(
				'INSERT INTO %i (log_date, fix_id, url_id, count) VALUES (%s, %s, %d, %d) ON DUPLICATE KEY UPDATE count = VALUES(count)',
				array( $this->table(), $date, (string) $fix_id, $url_id, $count )
			);
		}
	}

	/**
	 * Per fix, the pages it ran on and the changes it made since a date.
	 *
	 * @param string $from First day, Y-m-d.
	 * @return array<string, array{pages: int, count: int}> By fix ID.
	 */
	public function totals( string $from ): array {
		$totals = array();
		foreach ( $this->fetch(
			'SELECT fix_id, COUNT(DISTINCT url_id) AS pages, SUM(count) AS total FROM %i WHERE log_date >= %s GROUP BY fix_id',
			array( $this->table(), $from )
		) as $row ) {
			$totals[ (string) $row['fix_id'] ] = array(
				'pages' => (int) $row['pages'],
				'count' => (int) $row['total'],
			);
		}
		return $totals;
	}

	/**
	 * Delete the days before a date.
	 *
	 * @param string $before First day to keep, Y-m-d.
	 * @return void
	 */
	public function prune( string $before ): void {
		$this->execute( 'DELETE FROM %i WHERE log_date < %s', array( $this->table(), $before ) );
	}
}
