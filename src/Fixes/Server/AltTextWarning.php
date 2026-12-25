<?php
/**
 * Fix: warn about missing alt text before publishing.
 *
 * @package Accessus
 */

namespace Accessus\Fixes\Server;

use Accessus\Fixes\Fix;
use Accessus\Fixes\FixLog;

/**
 * The editor's pre-publish panel lists images without alt text
 * (src/js/editor/alt-warning.tsx). Nothing here runs on the front end: the
 * editor reads whether it's on from its config (Editor\EditorScan).
 */
final class AltTextWarning extends Fix {

	/**
	 * Unique ID.
	 *
	 * @return string
	 */
	public function id(): string {
		return 'alt_text_warning';
	}

	/**
	 * Name.
	 *
	 * @return string
	 */
	public function title(): string {
		return __( 'Warn about missing alt text', 'accessus' );
	}

	/**
	 * What it changes.
	 *
	 * @return string
	 */
	public function description(): string {
		return __( 'Lists images without alternative text before you publish in the block editor. It doesn’t stop you publishing, and it adds nothing to your pages.', 'accessus' );
	}

	/**
	 * Rules.
	 *
	 * @return string[]
	 */
	public function rules(): array {
		return array( 'img_alt_missing' );
	}

	/**
	 * Register the fix's hooks.
	 *
	 * @param array<string, mixed> $options Options.
	 * @param FixLog               $log     Log.
	 * @return void
	 */
	public function apply( array $options, FixLog $log ): void {
		// In the editor only: see the class comment.
	}

	/**
	 * Only in the editor.
	 *
	 * @return bool
	 */
	public function front_end(): bool {
		return false;
	}
}
