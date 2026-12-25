<?php
/**
 * Applicable-rule storage used by scan ingestion and the score.
 *
 * @package Accessus
 */

namespace Accessus\Repository\Contracts;

/**
 * Per URL and viewport: the rules that applied in the last scan, and the rules
 * with open violations. Implemented by CheckRepository.
 */
interface CheckStore {

	/**
	 * Replace the applicable rules for a URL and viewport.
	 *
	 * @param int      $url_id     URL ID.
	 * @param string   $viewport   Viewport.
	 * @param string[] $applicable Rule IDs.
	 * @param string   $now        Scan time, UTC "Y-m-d H:i:s".
	 * @return bool
	 */
	public function record( int $url_id, string $viewport, array $applicable, string $now ): bool;

	/**
	 * The applicable rules from the last scan.
	 *
	 * @param int    $url_id   URL ID.
	 * @param string $viewport Viewport.
	 * @return array{applicable: string[], scanned_at: string}|null Null when never scanned.
	 */
	public function find_for( int $url_id, string $viewport ): ?array;

	/**
	 * Rules with an open violation on a URL and viewport.
	 *
	 * @param int    $url_id   URL ID.
	 * @param string $viewport Viewport.
	 * @return string[]
	 */
	public function failed_rules( int $url_id, string $viewport ): array;
}
