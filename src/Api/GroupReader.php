<?php
/**
 * Template-level issue groups, read-only. A group's fingerprint
 *
 * @package Accessus
 */

namespace Accessus\Api;

/**
 * Template-level issue groups, read-only. A group's fingerprint
 * stays the same across scans; its ID isn't promised to.
 *
 * Part of the extension API (Api::VERSION): changing a method here changes
 * the major version.
 */
interface GroupReader {

	/**
	 * One group.
	 *
	 * @param int $id Group ID.
	 * @return array<string, mixed>|null
	 */
	public function find( int $id ): ?array;

	/**
	 * The group with a fingerprint.
	 *
	 * @param string $fingerprint Fingerprint.
	 * @return array<string, mixed>|null
	 */
	public function by_fingerprint( string $fingerprint ): ?array;
}
