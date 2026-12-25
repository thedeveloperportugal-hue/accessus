<?php
/**
 * Issue storage used by scan ingestion.
 *
 * @package Accessus
 */

namespace Accessus\Repository\Contracts;

/**
 * The issue operations ingestion needs. Implemented by IssueRepository.
 */
interface IssueStore {

	/**
	 * State of every stored issue for a URL and viewport, keyed by fingerprint.
	 *
	 * @param int    $url_id   URL ID.
	 * @param string $viewport Viewport.
	 * @return array<string, string> Fingerprint => state.
	 */
	public function fingerprint_states( int $url_id, string $viewport ): array;

	/**
	 * Insert new issues and refresh existing ones (reopening resolved ones).
	 *
	 * @param int                              $url_id   URL ID.
	 * @param string                           $viewport Viewport.
	 * @param array<int, array<string, mixed>> $issues   Issues.
	 * @param string|null                      $now      UTC time.
	 * @return int Rows affected.
	 */
	public function bulk_upsert( int $url_id, string $viewport, array $issues, ?string $now = null ): int;

	/**
	 * Resolve open issues whose fingerprint is not in the list.
	 *
	 * @param int      $url_id       URL ID.
	 * @param string   $viewport     Viewport.
	 * @param string[] $fingerprints Fingerprints present now.
	 * @param string   $now          UTC time.
	 * @return int Issues resolved.
	 */
	public function resolve_missing( int $url_id, string $viewport, array $fingerprints, string $now ): int;

	/**
	 * Set the dismissal state of a page's issues after a scan (Dismissals\Rules).
	 * Marking dismissed skips issues reopened from that same dismissal.
	 *
	 * @param int      $url_id        URL ID.
	 * @param string   $viewport      Viewport.
	 * @param string[] $fingerprints  Fingerprints.
	 * @param string   $state         'dismissed' or 'open'.
	 * @param int      $dismissal_id  Dismissal that covers them, or that they reopened from.
	 * @param string   $reopen_reason '' when dismissed, else why they reopened.
	 * @return int Rows changed.
	 */
	public function mark_dismissal( int $url_id, string $viewport, array $fingerprints, string $state, int $dismissal_id, string $reopen_reason ): int;

	/**
	 * Reopen every issue a dismissal covers.
	 *
	 * @param int    $dismissal_id  Dismissal ID.
	 * @param string $reopen_reason Why.
	 * @return int Rows changed.
	 */
	public function reopen_by_dismissal( int $dismissal_id, string $reopen_reason ): int;

	/**
	 * Dismiss the open issues of a fingerprint under a dismissal: on one URL,
	 * or on every URL. Issues reopened from that dismissal are skipped.
	 *
	 * @param int    $dismissal_id Dismissal ID.
	 * @param string $fingerprint  Fingerprint.
	 * @param int    $url_id       URL ID; 0 for every URL.
	 * @return int Rows changed.
	 */
	public function cover( int $dismissal_id, string $fingerprint, int $url_id ): int;

	/**
	 * Find an issue.
	 *
	 * @param int $id Issue ID.
	 * @return array<string, mixed>|null
	 */
	public function find( int $id ): ?array;

	/**
	 * An issue with a fingerprint, the most recently seen.
	 *
	 * @param string $fingerprint Fingerprint.
	 * @return array<string, mixed>|null
	 */
	public function first_by_fingerprint( string $fingerprint ): ?array;
}
