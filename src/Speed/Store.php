<?php
/**
 * Where page speed checks are kept.
 *
 * @package Accessus
 */

namespace Accessus\Speed;

/**
 * Storage for page speed checks (Repository\SpeedRepository). A check is an
 * array: id, url, score, metrics, audits (arrays) and measured_at (UTC,
 * MySQL DATETIME).
 */
interface Store {

	/**
	 * Keep a check, then only a page's newest ones.
	 *
	 * @param string               $url     Page.
	 * @param array<string, mixed> $metrics Result::metrics().
	 * @param array<int, mixed>    $audits  Result::audits().
	 * @param int                  $keep    Checks kept for the page.
	 * @return array<string, mixed>|null The check, or null when it couldn't be stored.
	 */
	public function add( string $url, array $metrics, array $audits, int $keep ): ?array;

	/**
	 * Each page's newest check, newest first.
	 *
	 * @param int $limit Most pages.
	 * @return list<array<string, mixed>>
	 */
	public function latest( int $limit ): array;

	/**
	 * A page's checks, newest first.
	 *
	 * @param string $url   Page.
	 * @param int    $limit Most checks.
	 * @return list<array<string, mixed>>
	 */
	public function history( string $url, int $limit ): array;
}
