<?php
/**
 * Feedback requests, read-only: counts only. People's messages stay
 *
 * @package Accessus
 */

namespace Accessus\Api;

/**
 * Feedback requests, read-only: counts only. People's messages stay
 * with the inbox and its privacy tools.
 *
 * Part of the extension API (Api::VERSION): changing a method here changes
 * the major version.
 */
interface FeedbackReader {

	/**
	 * New, open (not resolved) and overdue requests.
	 *
	 * @return array{new: int, open: int, overdue: int}
	 */
	public function counts(): array;
}
