<?php
/**
 * URL repository.
 *
 * @package Accessus
 */

namespace Accessus\Repository;

use Accessus\Database\Schema;
use Accessus\Repository\Contracts\UrlStore;

/**
 * Scannable URLs, unique by a hash of the normalized URL.
 */
final class UrlRepository extends Repository implements UrlStore {

	/** SQL condition, on URLs aliased u, for URLs in the scan inventory: active, not previews, not excluded or gone. */
	public const IN_INVENTORY = "u.status = 'active' AND u.source <> '' AND u.is_preview = 0";

	/**
	 * Base table name.
	 *
	 * @return string
	 */
	protected function base_table(): string {
		return Schema::URLS;
	}

	/**
	 * Columns results may be ordered by.
	 *
	 * @return string[]
	 */
	protected function orderable(): array {
		return array( 'id', 'last_scan_at', 'updated_at' );
	}

	/**
	 * Writable columns.
	 *
	 * @return array<string, string>
	 */
	protected function columns(): array {
		return array(
			'url'              => '%s',
			'url_hash'         => '%s',
			'object_type'      => '%s',
			'object_subtype'   => '%s',
			'object_id'        => '%d',
			'lang'             => '%s',
			'status'           => '%s',
			'content_fp'       => '%s',
			'template_fp'      => '%s',
			'last_scan_at'     => '%s',
			'last_scan_status' => '%s',
			'last_scan_error'  => '%s',
			'last_watchdog_at' => '%s',
			'watch_due_at'     => '%s',
			'watch_reason'     => '%s',
			'watch_error'      => '%s',
			'is_preview'       => '%d',
			'source'           => '%s',
			'exclude_reason'   => '%s',
			'inventoried_at'   => '%s',
			'created_at'       => '%s',
			'updated_at'       => '%s',
		);
	}

	/**
	 * Normalize a URL so the same page always gets the same hash:
	 * lower-case scheme and host, default ports and fragments removed,
	 * path and query kept as-is.
	 *
	 * @param string $url URL.
	 * @return string
	 */
	public static function normalize( string $url ): string {
		$parts = wp_parse_url( trim( $url ) );
		if ( ! is_array( $parts ) || empty( $parts['host'] ) ) {
			return trim( $url );
		}

		$scheme = strtolower( $parts['scheme'] ?? 'https' );
		$host   = strtolower( $parts['host'] );
		$port   = isset( $parts['port'] ) && ! ( ( 'http' === $scheme && 80 === $parts['port'] ) || ( 'https' === $scheme && 443 === $parts['port'] ) )
			? ':' . $parts['port']
			: '';
		$path   = $parts['path'] ?? '/';
		$query  = isset( $parts['query'] ) && '' !== $parts['query'] ? '?' . $parts['query'] : '';

		return $scheme . '://' . $host . $port . $path . $query;
	}

	/**
	 * Hash used for the unique url_hash column.
	 *
	 * @param string $url URL.
	 * @return string 64-character hex SHA-256.
	 */
	public static function hash( string $url ): string {
		return hash( 'sha256', self::normalize( $url ) );
	}

	/**
	 * Insert a URL, or update it if it exists. Returns its ID either way.
	 *
	 * The ID is read back by url_hash rather than taken from insert_id: MySQL's
	 * LAST_INSERT_ID(id) idiom fails on SQLite (WordPress Playground, the SQLite
	 * Database Integration plugin), where insert_id also goes stale when the
	 * upsert updates an existing row.
	 *
	 * @param array<string, mixed> $data Columns; must include 'url'. url_hash and timestamps are set here.
	 * @throws \InvalidArgumentException When 'url' is missing.
	 * @return int URL ID, or 0 on failure.
	 */
	public function upsert( array $data ): int {
		if ( empty( $data['url'] ) ) {
			throw new \InvalidArgumentException( 'A url is required.' );
		}

		$now                = self::now();
		$data['url']        = self::normalize( (string) $data['url'] );
		$data['url_hash']   = hash( 'sha256', $data['url'] );
		$data['updated_at'] = $now;
		$data['created_at'] = $now;

		list( $columns, $placeholders, $values ) = $this->build_values( $data );

		$updates = array();
		foreach ( $columns as $column ) {
			if ( 'created_at' !== $column && 'url_hash' !== $column ) {
				$updates[] = $column . ' = VALUES(' . $column . ')';
			}
		}

		$sql = 'INSERT INTO %i (' . implode( ', ', $columns ) . ') VALUES (' . implode( ', ', $placeholders ) . ')'
			. ' ON DUPLICATE KEY UPDATE ' . implode( ', ', $updates );

		if ( false === $this->execute( $sql, array_merge( array( $this->table() ), $values ) ) ) {
			return 0;
		}

		$rows = $this->fetch( 'SELECT id FROM %i WHERE url_hash = %s', array( $this->table(), $data['url_hash'] ) );
		return (int) ( $rows[0]['id'] ?? 0 );
	}

	/**
	 * Find a URL row by URL.
	 *
	 * @param string $url URL.
	 * @return array<string, mixed>|null
	 */
	public function find_by_url( string $url ): ?array {
		$rows = $this->fetch( 'SELECT * FROM %i WHERE url_hash = %s', array( $this->table(), self::hash( $url ) ) );
		return $rows[0] ?? null;
	}

	/**
	 * Whether a URL is stale.
	 *
	 * @param int                  $id       URL ID.
	 * @param array<string, mixed> $criteria Staleness::criteria().
	 * @return bool
	 */
	public function is_stale( int $id, array $criteria ): bool {
		list( $stale, $args ) = self::stale_condition( $criteria, $this->wpdb->posts, $this->wpdb->prefix . Schema::ISSUES );
		return (bool) $this->fetch( 'SELECT u.id FROM %i u WHERE u.id = %d AND ( ' . $stale . ' )', array_merge( array( $this->table(), $id ), $args ) );
	}

	/**
	 * Find URL rows for a WordPress object, e.g. ('post', 42).
	 *
	 * @param string $object_type Object type.
	 * @param int    $object_id   Object ID.
	 * @return array<int, array<string, mixed>>
	 */
	public function find_by_object( string $object_type, int $object_id ): array {
		return $this->fetch(
			'SELECT * FROM %i WHERE object_type = %s AND object_id = %d',
			array( $this->table(), $object_type, $object_id )
		);
	}

	/**
	 * Mark inventory URLs not seen since a time as gone: the end of a full
	 * inventory build (M1-11). URLs only ever added by scans (no source) and
	 * draft previews are left alone.
	 *
	 * @param string $since Build start, UTC "Y-m-d H:i:s".
	 * @return int Rows changed.
	 */
	public function mark_unseen_gone( string $since ): int {
		return (int) $this->execute(
			"UPDATE %i SET status = 'gone', updated_at = %s WHERE source <> '' AND is_preview = 0 AND status <> 'gone' AND ( inventoried_at IS NULL OR inventoried_at < %s )",
			array( $this->table(), self::now(), $since )
		);
	}

	/**
	 * Mark an object's inventory URLs as gone, except one (its current URL):
	 * a post that was unpublished or deleted, or whose permalink changed.
	 *
	 * @param string $object_type Object type, e.g. 'post' or 'term'.
	 * @param int    $object_id   Object ID.
	 * @param string $keep_url    URL to keep, or '' for none.
	 * @return int Rows changed.
	 */
	public function mark_object_gone( string $object_type, int $object_id, string $keep_url = '' ): int {
		return (int) $this->execute(
			"UPDATE %i SET status = 'gone', updated_at = %s WHERE object_type = %s AND object_id = %d AND source <> '' AND is_preview = 0 AND status <> 'gone' AND url_hash <> %s",
			array( $this->table(), self::now(), $object_type, $object_id, '' === $keep_url ? '' : self::hash( $keep_url ) )
		);
	}

	/**
	 * Inventory counts: active URLs, and excluded ones by reason.
	 *
	 * @return array{active: int, gone: int, excluded: array<string, int>}
	 */
	public function inventory_counts(): array {
		$rows   = $this->fetch(
			"SELECT status, exclude_reason, COUNT(*) AS total FROM %i WHERE source <> '' AND is_preview = 0 GROUP BY status, exclude_reason",
			array( $this->table() )
		);
		$counts = array(
			'active'   => 0,
			'gone'     => 0,
			'excluded' => array(),
		);
		foreach ( $rows as $row ) {
			$status = (string) ( $row['status'] ?? '' );
			if ( 'excluded' === $status ) {
				$counts['excluded'][ (string) ( $row['exclude_reason'] ?? '' ) ] = (int) ( $row['total'] ?? 0 );
			} elseif ( isset( $counts[ $status ] ) && is_int( $counts[ $status ] ) ) {
				$counts[ $status ] += (int) $row['total'];
			}
		}
		return $counts;
	}

	/**
	 * SQL condition, on URLs aliased u, for stale URLs: the ones an incremental
	 * run takes (see Queue\Staleness). Never scanned or failed last time; a
	 * post modified since (or in the same second: both times are whole
	 * seconds, and an extra scan is cheaper than a missed edit); and, when
	 * given, a template signature other than the current one or a last scan
	 * before scanned_before; and, given the issues table, preliminary issues
	 * waiting for a scan to confirm them (M2-10).
	 *
	 * @param array{template_fp?: string, scanned_before?: string} $criteria Current template signature and the oldest fresh last_scan_at; '' or missing skips that check.
	 * @param string                                               $posts    Posts table.
	 * @param string                                               $issues   Issues table, or '' to leave preliminary issues out.
	 * @return array{0: string, 1: array<int, string>} SQL and its placeholder values, in order.
	 */
	public static function stale_condition( array $criteria, string $posts, string $issues = '' ): array {
		$sql  = "u.last_scan_at IS NULL OR u.last_scan_status <> 'ok' OR ( u.object_type = 'post' AND EXISTS ( SELECT 1 FROM %i p WHERE p.ID = u.object_id AND p.post_modified_gmt >= u.last_scan_at ) )";
		$args = array( $posts );
		if ( '' !== $issues ) {
			$sql   .= " OR EXISTS ( SELECT 1 FROM %i pi WHERE pi.url_id = u.id AND pi.state = 'preliminary' )";
			$args[] = $issues;
		}
		if ( '' !== ( $criteria['template_fp'] ?? '' ) ) {
			$sql   .= ' OR u.template_fp IS NULL OR u.template_fp <> %s';
			$args[] = $criteria['template_fp'];
		}
		if ( '' !== ( $criteria['scanned_before'] ?? '' ) ) {
			$sql   .= ' OR u.last_scan_at < %s';
			$args[] = $criteria['scanned_before'];
		}
		return array( '( ' . $sql . ' )', $args );
	}

	/**
	 * Inventory URLs an incremental run would take now, and how many of
	 * those were scanned under another template signature.
	 *
	 * @param array{template_fp?: string, scanned_before?: string} $criteria See stale_condition().
	 * @return array{stale: int, template_changed: int}
	 */
	public function stale_counts( array $criteria ): array {
		list( $stale, $args ) = self::stale_condition( $criteria, $this->wpdb->posts, $this->wpdb->prefix . Schema::ISSUES );
		$counts               = array(
			'stale'            => (int) ( $this->fetch(
				'SELECT COUNT(*) AS total FROM %i u WHERE ' . self::IN_INVENTORY . ' AND ' . $stale,
				array_merge( array( $this->table() ), $args )
			)[0]['total'] ?? 0 ),
			'template_changed' => 0,
		);
		if ( '' !== ( $criteria['template_fp'] ?? '' ) ) {
			$counts['template_changed'] = (int) ( $this->fetch(
				'SELECT COUNT(*) AS total FROM %i u WHERE ' . self::IN_INVENTORY . ' AND u.template_fp IS NOT NULL AND u.template_fp <> %s',
				array( $this->table(), $criteria['template_fp'] )
			)[0]['total'] ?? 0 );
		}
		return $counts;
	}

	/**
	 * Record the outcome of an accurate (browser) scan. A null fingerprint
	 * keeps the stored one: a failed scan has none, and the mobile pass does
	 * not replace the desktop one. A successful desktop scan also clears the
	 * watchdog's mark: it has seen the change, and a mark left in place would
	 * hide the next edit, because a marked URL keeps its time.
	 *
	 * @param int         $id          URL ID.
	 * @param string|null $content_fp  Content fingerprint, or null to keep the stored one.
	 * @param string      $status      Scan status, e.g. 'ok', 'error', 'blocked'.
	 * @param string      $error       Error message, empty on success.
	 * @param string|null $template_fp Template signature the page was scanned under, or null to keep the stored one.
	 * @return bool
	 */
	public function record_scan( int $id, ?string $content_fp, string $status, string $error = '', ?string $template_fp = null ): bool {
		$now  = self::now();
		$data = array(
			'last_scan_at'     => $now,
			'last_scan_status' => $status,
			'last_scan_error'  => substr( $error, 0, 255 ),
			'updated_at'       => $now,
		);
		if ( null !== $content_fp ) {
			$data['content_fp'] = $content_fp;
		}
		if ( null !== $template_fp ) {
			$data['template_fp'] = $template_fp;
		}
		$saved = $this->update( $id, $data );
		if ( $saved && null !== $content_fp && 'ok' === $status ) {
			$this->execute(
				"UPDATE %i SET watch_due_at = NULL, watch_reason = '' WHERE id = %d",
				array( $this->table(), $id )
			);
		}
		return $saved;
	}
}
