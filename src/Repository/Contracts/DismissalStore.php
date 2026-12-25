<?php
/**
 * Dismissal storage.
 *
 * @package Accessus
 */

namespace Accessus\Repository\Contracts;

/**
 * The dismissal operations ingestion and the dismissal service need.
 * Implemented by DismissalRepository. Active dismissals have no reopened_at.
 */
interface DismissalStore {

	/**
	 * Insert a dismissal.
	 *
	 * @param array<string, mixed> $data Columns.
	 * @return int New ID, or 0 on failure.
	 */
	public function insert( array $data ): int;

	/**
	 * Find a dismissal.
	 *
	 * @param int $id Dismissal ID.
	 * @return array<string, mixed>|null
	 */
	public function find( int $id ): ?array;

	/**
	 * Active dismissals that may apply to a page scan: the page's own, and
	 * site-wide ones for its fingerprints or locations.
	 *
	 * @param int      $url_id       URL ID.
	 * @param string[] $fingerprints Fingerprints found.
	 * @param string[] $locations    Location hashes found.
	 * @return array<int, array<string, mixed>>
	 */
	public function applicable( int $url_id, array $fingerprints, array $locations ): array;

	/**
	 * Active dismissals of a fingerprint, page and site-wide.
	 *
	 * @param string $fingerprint Fingerprint.
	 * @return array<int, array<string, mixed>>
	 */
	public function active_for_fingerprint( string $fingerprint ): array;

	/**
	 * End a dismissal.
	 *
	 * @param int    $id      Dismissal ID.
	 * @param string $now     UTC "Y-m-d H:i:s".
	 * @param int    $user_id Who reopened it; 0 for a scan.
	 * @param string $reason  Rules::REOPENED or Rules::STILL_FOUND.
	 * @return bool Whether an active dismissal was ended.
	 */
	public function close( int $id, string $now, int $user_id, string $reason ): bool;
}
