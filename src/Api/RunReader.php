<?php
/**
 * Whole-site scans, read-only.
 *
 * @package Accessus
 */

namespace Accessus\Api;

/**
 * Whole-site scans, read-only.
 *
 * Part of the extension API (Api::VERSION): changing a method here changes
 * the major version.
 */
interface RunReader {

	/**
	 * The latest scan, finished or not.
	 *
	 * @return array<string, mixed>|null
	 */
	public function latest(): ?array;

	/**
	 * The scan running now.
	 *
	 * @return array<string, mixed>|null
	 */
	public function active(): ?array;
}
