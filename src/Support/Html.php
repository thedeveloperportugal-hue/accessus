<?php
/**
 * Safe output helpers.
 *
 * @package Accessus
 */

namespace Accessus\Support;

/**
 * Output helpers for untrusted page content.
 *
 * Issue snippets are HTML copied from scanned pages, which may include
 * attacker-controlled markup (comments, user content). They must only ever be
 * shown as text. Every admin screen that shows a snippet uses snippet().
 */
final class Html {

	/**
	 * Snippet shown as escaped text in a <code> element.
	 *
	 * @param string $snippet Raw HTML snippet.
	 * @return string Safe HTML.
	 */
	public static function snippet( string $snippet ): string {
		return '<code class="accessus-snippet">' . esc_html( $snippet ) . '</code>';
	}
}
