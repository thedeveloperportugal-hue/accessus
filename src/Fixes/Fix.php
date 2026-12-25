<?php
/**
 * One source-level fix.
 *
 * @package Accessus
 */

namespace Accessus\Fixes;

/**
 * A fix (R9): something the plugin can change in what the site outputs,
 * through WordPress hooks, CSS or targeted JavaScript. Never output buffering
 * or a rewrite of the whole page.
 *
 * Nothing runs unless the fix is on: apply() is only called then, and it's
 * what registers the fix's hooks and assets.
 */
abstract class Fix {

	/**
	 * Unique ID: lowercase letters, digits and underscores.
	 *
	 * @return string
	 */
	abstract public function id(): string;

	/**
	 * Name.
	 *
	 * @return string
	 */
	abstract public function title(): string;

	/**
	 * What it changes, for the Fixes screen.
	 *
	 * @return string
	 */
	abstract public function description(): string;

	/**
	 * Register the fix's hooks.
	 *
	 * @param array<string, mixed> $options The fix's options.
	 * @param FixLog               $log     Records that the fix ran.
	 * @return void
	 */
	abstract public function apply( array $options, FixLog $log ): void;

	/**
	 * Rule IDs it addresses, which get the "Fix available" badge.
	 *
	 * @return string[]
	 */
	public function rules(): array {
		return array();
	}

	/**
	 * Its options: name to type (text, color, boolean or select), label, help,
	 * default, and a select's choices.
	 *
	 * @return array<string, array{type: string, label: string, help?: string, default: mixed, choices?: array<string, string>}>
	 */
	public function options(): array {
		return array();
	}

	/**
	 * Whether it runs on the front end. A fix that doesn't is only in the
	 * block editor, for example.
	 *
	 * @return bool
	 */
	public function front_end(): bool {
		return true;
	}
}
