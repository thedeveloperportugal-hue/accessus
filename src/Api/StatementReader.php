<?php
/**
 * Accessibility statements, read-only.
 *
 * @package Accessus
 */

namespace Accessus\Api;

/**
 * Accessibility statements, read-only.
 *
 * Part of the extension API (Api::VERSION): changing a method here changes
 * the major version.
 */
interface StatementReader {

	/**
	 * Each language's latest published version, without its data.
	 *
	 * @return array<string, array{version: int, published_at: string|null, baseline: array<string, mixed>|null}> By language.
	 */
	public function published(): array;

	/**
	 * A language's draft.
	 *
	 * @param string $lang Language code.
	 * @return array<string, mixed>|null
	 */
	public function draft( string $lang ): ?array;
}
