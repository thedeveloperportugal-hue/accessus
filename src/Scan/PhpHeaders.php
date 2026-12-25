<?php
/**
 * PHP's response headers.
 *
 * @package Accessus
 */

namespace Accessus\Scan;

/**
 * Headers backed by headers_list(), header_remove() and header().
 */
final class PhpHeaders implements Headers {

	/**
	 * Header lines set so far.
	 *
	 * @return string[]
	 */
	public function all(): array {
		return headers_list();
	}

	/**
	 * Remove every header with this name.
	 *
	 * @param string $name Header name.
	 * @return void
	 */
	public function remove( string $name ): void {
		header_remove( $name );
	}

	/**
	 * Add a header line, keeping others with the same name.
	 *
	 * @param string $line "Name: value".
	 * @return void
	 */
	public function add( string $line ): void {
		header( $line, false );
	}

	/**
	 * Whether headers have already gone out.
	 *
	 * @return bool
	 */
	public function sent(): bool {
		return headers_sent();
	}
}
