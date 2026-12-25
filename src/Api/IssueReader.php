<?php
/**
 * Issues, read-only: one by ID, the issues list as Issues shows it,
 *
 * @package Accessus
 */

namespace Accessus\Api;

/**
 * Issues, read-only: one by ID, the issues list as Issues shows it,
 * and the first issue with a fingerprint.
 *
 * Part of the extension API (Api::VERSION): changing a method here changes
 * the major version.
 */
interface IssueReader {

	/**
	 * One issue.
	 *
	 * @param int $id Issue ID.
	 * @return array<string, mixed>|null The issue's row, or null.
	 */
	public function find( int $id ): ?array;

	/**
	 * A page of the issues list: issues on one page and template-level groups,
	 * with the filters and sorting of Accessus > Issues.
	 *
	 * @param array<string, mixed> $filters  rule_id, rule_ids, severity, type, state, scope ('page' or 'template'), post_type, group_id.
	 * @param string               $sort     severity, pages, state or last_seen.
	 * @param string               $order    'asc' or 'desc'.
	 * @param int                  $page     Page, from 1.
	 * @param int                  $per_page Rows per page, at most 100.
	 * @return array{rows: array<int, array<string, mixed>>, total: int}
	 */
	public function list( array $filters, string $sort = 'severity', string $order = 'asc', int $page = 1, int $per_page = 20 ): array;

	/**
	 * The first issue with a fingerprint, on any page.
	 *
	 * @param string $fingerprint Fingerprint (docs/dev/fingerprinting.md).
	 * @return array<string, mixed>|null
	 */
	public function by_fingerprint( string $fingerprint ): ?array;
}
