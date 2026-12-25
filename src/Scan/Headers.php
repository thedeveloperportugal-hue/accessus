<?php
/**
 * Access to the response headers of the current request.
 *
 * @package Accessus
 */

namespace Accessus\Scan;

/**
 * The response header list, behind an interface so scan mode can be tested
 * without PHP's real header state.
 */
interface Headers {

	/**
	 * Header lines set so far ("Name: value").
	 *
	 * @return string[]
	 */
	public function all(): array;

	/**
	 * Remove every header with this name.
	 *
	 * @param string $name Header name.
	 * @return void
	 */
	public function remove( string $name ): void;

	/**
	 * Add a header line, keeping others with the same name.
	 *
	 * @param string $line "Name: value".
	 * @return void
	 */
	public function add( string $line ): void;

	/**
	 * Whether headers have already gone out.
	 *
	 * @return bool
	 */
	public function sent(): bool;
}
