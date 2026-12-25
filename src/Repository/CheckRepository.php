<?php
/**
 * Applicable-rule repository.
 *
 * @package Accessus
 */

namespace Accessus\Repository;

use Accessus\Database\Schema;
use Accessus\Repository\Contracts\CheckStore;

/**
 * Stores which rules applied to each URL and viewport in its last scan.
 * Written with portable SQL (delete, then insert) so it also runs on SQLite.
 */
final class CheckRepository extends Repository implements CheckStore {

	/**
	 * Base table name.
	 *
	 * @return string
	 */
	protected function base_table(): string {
		return Schema::URL_CHECKS;
	}

	/**
	 * Writable columns.
	 *
	 * @return array<string, string>
	 */
	protected function columns(): array {
		return array(
			'url_id'     => '%d',
			'viewport'   => '%s',
			'applicable' => '%s',
			'scanned_at' => '%s',
		);
	}

	/**
	 * Replace the applicable rules for a URL and viewport. Call inside the
	 * ingest transaction.
	 *
	 * @param int      $url_id     URL ID.
	 * @param string   $viewport   Viewport.
	 * @param string[] $applicable Rule IDs.
	 * @param string   $now        Scan time, UTC "Y-m-d H:i:s".
	 * @return bool
	 */
	public function record( int $url_id, string $viewport, array $applicable, string $now ): bool {
		$this->execute( 'DELETE FROM %i WHERE url_id = %d AND viewport = %s', array( $this->table(), $url_id, $viewport ) );
		return 0 < $this->insert(
			array(
				'url_id'     => $url_id,
				'viewport'   => $viewport,
				'applicable' => implode( ',', $applicable ),
				'scanned_at' => $now,
			)
		);
	}

	/**
	 * Delete a URL's rows (every viewport).
	 *
	 * @param int $url_id URL ID.
	 * @return int Rows deleted.
	 */
	public function delete_for_url( int $url_id ): int {
		return (int) $this->execute( 'DELETE FROM %i WHERE url_id = %d', array( $this->table(), $url_id ) );
	}

	/**
	 * The applicable rules from the last scan.
	 *
	 * @param int    $url_id   URL ID.
	 * @param string $viewport Viewport.
	 * @return array{applicable: string[], scanned_at: string}|null
	 */
	public function find_for( int $url_id, string $viewport ): ?array {
		$rows = $this->fetch(
			'SELECT applicable, scanned_at FROM %i WHERE url_id = %d AND viewport = %s',
			array( $this->table(), $url_id, $viewport )
		);
		if ( empty( $rows ) ) {
			return null;
		}
		$list = (string) $rows[0]['applicable'];
		return array(
			'applicable' => '' === $list ? array() : explode( ',', $list ),
			'scanned_at' => (string) $rows[0]['scanned_at'],
		);
	}

	/**
	 * Rules with an open violation on a URL and viewport.
	 *
	 * @param int    $url_id   URL ID.
	 * @param string $viewport Viewport.
	 * @return string[]
	 */
	public function failed_rules( int $url_id, string $viewport ): array {
		$rows = $this->fetch(
			"SELECT DISTINCT rule_id FROM %i WHERE url_id = %d AND viewport = %s AND state = 'open' AND type = 'violation'",
			array( $this->wpdb->prefix . Schema::ISSUES, $url_id, $viewport )
		);
		return array_map( 'strval', array_column( $rows, 'rule_id' ) );
	}
}
