<?php
/**
 * Page speed storage.
 *
 * @package Accessus
 */

namespace Accessus\Repository;

use Accessus\Database\Schema;
use Accessus\Speed\Store;

/**
 * The speed table: one row per check of a page (Speed\Store).
 */
class SpeedRepository extends Repository implements Store {

	/**
	 * Base table name.
	 *
	 * @return string
	 */
	protected function base_table(): string {
		return Schema::SPEED;
	}

	/**
	 * Writable columns.
	 *
	 * @return array<string, string>
	 */
	protected function columns(): array {
		return array(
			'url'         => '%s',
			'url_hash'    => '%s',
			'score'       => '%d',
			'metrics'     => '%s',
			'audits'      => '%s',
			'measured_at' => '%s',
		);
	}

	/**
	 * Keep a check, then only the page's newest ones.
	 *
	 * @param string               $url     Page.
	 * @param array<string, mixed> $metrics Metrics.
	 * @param array<int, mixed>    $audits  Audits.
	 * @param int                  $keep    Checks kept for the page.
	 * @return array<string, mixed>|null
	 */
	public function add( string $url, array $metrics, array $audits, int $keep ): ?array {
		$hash = UrlRepository::hash( $url );
		$id   = $this->insert(
			array(
				'url'         => UrlRepository::normalize( $url ),
				'url_hash'    => $hash,
				'score'       => (int) ( $metrics['score'] ?? 0 ),
				'metrics'     => (string) wp_json_encode( $metrics ),
				'audits'      => (string) wp_json_encode( $audits ),
				'measured_at' => self::now(),
			)
		);
		if ( $id < 1 ) {
			return null;
		}
		// Older checks past the newest $keep.
		$old = $this->fetch(
			'SELECT id FROM %i WHERE url_hash = %s ORDER BY id DESC LIMIT %d OFFSET %d',
			array( $this->table(), $hash, 1000000, max( 1, $keep ) )
		);
		foreach ( $old as $row ) {
			$this->delete( (int) $row['id'] );
		}
		$row = $this->find( $id );
		return null === $row ? null : self::decode( $row );
	}

	/**
	 * Each page's newest check, newest first.
	 *
	 * @param int $limit Most pages.
	 * @return list<array<string, mixed>>
	 */
	public function latest( int $limit ): array {
		$rows = $this->fetch(
			'SELECT * FROM %i WHERE id IN (SELECT MAX(id) FROM %i GROUP BY url_hash) ORDER BY id DESC LIMIT %d',
			array( $this->table(), $this->table(), max( 1, $limit ) )
		);
		return array_values( array_map( array( self::class, 'decode' ), $rows ) );
	}

	/**
	 * A page's checks, newest first.
	 *
	 * @param string $url   Page.
	 * @param int    $limit Most checks.
	 * @return list<array<string, mixed>>
	 */
	public function history( string $url, int $limit ): array {
		$rows = $this->fetch(
			'SELECT * FROM %i WHERE url_hash = %s ORDER BY id DESC LIMIT %d',
			array( $this->table(), UrlRepository::hash( $url ), max( 1, $limit ) )
		);
		return array_values( array_map( array( self::class, 'decode' ), $rows ) );
	}

	/**
	 * A row with its JSON decoded.
	 *
	 * @param array<string, mixed> $row Row.
	 * @return array<string, mixed>
	 */
	public static function decode( array $row ): array {
		$metrics = json_decode( (string) ( $row['metrics'] ?? '' ), true );
		$audits  = json_decode( (string) ( $row['audits'] ?? '' ), true );
		return array(
			'id'          => (int) ( $row['id'] ?? 0 ),
			'url'         => (string) ( $row['url'] ?? '' ),
			'score'       => (int) ( $row['score'] ?? 0 ),
			'metrics'     => is_array( $metrics ) ? $metrics : array(),
			'audits'      => is_array( $audits ) ? $audits : array(),
			'measured_at' => (string) ( $row['measured_at'] ?? '' ),
		);
	}
}
