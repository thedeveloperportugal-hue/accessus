<?php
/**
 * The site's pages as the plugin knows them, read-only.
 *
 * @package Accessus
 */

namespace Accessus\Api;

/**
 * The site's pages as the plugin knows them, read-only.
 *
 * Part of the extension API (Api::VERSION): changing a method here changes
 * the major version.
 */
interface UrlReader {

	/**
	 * One page.
	 *
	 * @param int $id URL ID.
	 * @return array<string, mixed>|null
	 */
	public function find( int $id ): ?array;

	/**
	 * The page with an address.
	 *
	 * @param string $url Address, as stored for scans.
	 * @return array<string, mixed>|null
	 */
	public function by_url( string $url ): ?array;
}
