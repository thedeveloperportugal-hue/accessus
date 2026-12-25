<?php
/**
 * Dismissal repository.
 *
 * @package Accessus
 */

namespace Accessus\Repository;

use Accessus\Database\Schema;
use Accessus\Repository\Contracts\DismissalStore;

/**
 * Dismissals (M1-17), matched by issue fingerprint so they survive re-scans,
 * with the issue's location to notice when it changed. A dismissal is
 * active until reopened_at is set; ended ones are kept as history.
 * Dismissals\Rules and Dismissals\Service say how they apply.
 */
final class DismissalRepository extends Repository implements DismissalStore {

	/**
	 * Filter key for paginate() and count(): true for active dismissals,
	 * false for ended ones.
	 */
	public const ACTIVE = 'active';

	/**
	 * Base table name.
	 *
	 * @return string
	 */
	protected function base_table(): string {
		return Schema::DISMISSALS;
	}

	/**
	 * Writable columns.
	 *
	 * @return array<string, string>
	 */
	protected function columns(): array {
		return array(
			'fingerprint'   => '%s',
			'scope'         => '%s',
			'url_id'        => '%d',
			'rule_id'       => '%s',
			'snippet_hash'  => '%s',
			'location_hash' => '%s',
			'reason'        => '%s',
			'comment'       => '%s',
			'user_id'       => '%d',
			'created_at'    => '%s',
			'reopened_at'   => '%s',
			'reopened_by'   => '%d',
			'reopen_reason' => '%s',
		);
	}

	/**
	 * Columns results may be ordered by.
	 *
	 * @return string[]
	 */
	protected function orderable(): array {
		return array( 'id', 'created_at', 'reopened_at' );
	}

	/**
	 * WHERE clause, with ACTIVE as a condition on reopened_at.
	 *
	 * @param array<string, mixed> $filters Column => value, plus ACTIVE.
	 * @return array{0: string, 1: array<int, mixed>}
	 */
	protected function where( array $filters ): array {
		$active = $filters[ self::ACTIVE ] ?? null;
		unset( $filters[ self::ACTIVE ] );

		list( $where, $args ) = parent::where( $filters );
		if ( null !== $active ) {
			$where .= ( '' === $where ? ' WHERE ' : ' AND ' ) . ( $active ? 'reopened_at IS NULL' : 'reopened_at IS NOT NULL' );
		}
		return array( $where, $args );
	}

	/**
	 * Active dismissals that may apply to a page scan.
	 *
	 * @param int      $url_id       URL ID.
	 * @param string[] $fingerprints Fingerprints found.
	 * @param string[] $locations    Location hashes found.
	 * @return array<int, array<string, mixed>>
	 */
	public function applicable( int $url_id, array $fingerprints, array $locations ): array {
		$sitewide = array();
		$args     = array( $this->table(), $url_id );
		foreach ( array(
			'fingerprint'   => $fingerprints,
			'location_hash' => array_filter( $locations ),
		) as $column => $values ) {
			if ( ! empty( $values ) ) {
				$sitewide[] = $column . ' IN (' . implode( ', ', array_fill( 0, count( $values ), '%s' ) ) . ')';
				$args       = array_merge( $args, array_values( $values ) );
			}
		}
		$sql = "SELECT * FROM %i WHERE reopened_at IS NULL AND ( ( scope = 'page' AND url_id = %d )"
			. ( empty( $sitewide ) ? '' : " OR ( scope = 'sitewide' AND ( " . implode( ' OR ', $sitewide ) . ' ) )' )
			. ' ) ORDER BY id';
		return $this->fetch( $sql, $args );
	}

	/**
	 * Active dismissals of a fingerprint.
	 *
	 * @param string $fingerprint Fingerprint.
	 * @return array<int, array<string, mixed>>
	 */
	public function active_for_fingerprint( string $fingerprint ): array {
		return $this->fetch(
			'SELECT * FROM %i WHERE fingerprint = %s AND reopened_at IS NULL ORDER BY id',
			array( $this->table(), $fingerprint )
		);
	}

	/**
	 * End an active dismissal.
	 *
	 * @param int    $id      Dismissal ID.
	 * @param string $now     UTC "Y-m-d H:i:s".
	 * @param int    $user_id Who; 0 for a scan.
	 * @param string $reason  Why.
	 * @return bool
	 */
	public function close( int $id, string $now, int $user_id, string $reason ): bool {
		return 0 < (int) $this->execute(
			'UPDATE %i SET reopened_at = %s, reopened_by = %d, reopen_reason = %s WHERE id = %d AND reopened_at IS NULL',
			array( $this->table(), $now, $user_id, $reason, $id )
		);
	}
}
