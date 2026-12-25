<?php
/**
 * Issue group storage used by ingestion.
 *
 * @package Accessus
 */

namespace Accessus\Repository\Contracts;

/**
 * The grouping operations ingestion and runs need. Implemented by
 * IssueGroupRepository; see it for the rules.
 */
interface GroupStore {

	/**
	 * Group, update or resolve the given fingerprints.
	 *
	 * @param string[] $fingerprints Fingerprints whose issues changed.
	 * @param string   $now          UTC "Y-m-d H:i:s".
	 * @return array{grouped: int, resolved: int}
	 */
	public function recalculate( array $fingerprints, string $now ): array;

	/**
	 * Recalculate every group.
	 *
	 * @param string $now UTC "Y-m-d H:i:s".
	 * @return array{grouped: int, resolved: int, batches: int}
	 */
	public function recalculate_all( string $now ): array;

	/**
	 * Recalculate the groups of a post's or term's issues.
	 *
	 * @param string $object_type Object type, e.g. 'post' or 'term'.
	 * @param int    $object_id   Object ID.
	 * @param string $now         UTC "Y-m-d H:i:s".
	 * @return array{grouped: int, resolved: int}
	 */
	public function recalculate_object( string $object_type, int $object_id, string $now ): array;

	/**
	 * Find a group.
	 *
	 * @param int $id Group ID.
	 * @return array<string, mixed>|null
	 */
	public function find( int $id ): ?array;
}
