<?php
/**
 * What the fixes changed on a page rendered for a scan.
 *
 * @package Accessus
 */

namespace Accessus\Fixes;

use Accessus\Repository\FixLogRepository;

/**
 * Counts what each fix changed, while a page is rendered for a scan, which
 * every page is from time to time. Counting visitors' page views would cost
 * a write on every one, which a fix must never do. Accessus keeps no record
 * of them: Runner hands the counts to add-ons on `accessus_fixes_counted`,
 * and Accessus Pro's fix log stores them (spec 06, PRO-26).
 */
final class FixLog {

	/**
	 * Whether this request counts.
	 *
	 * @var bool
	 */
	private $recording;

	/**
	 * Hits by fix ID.
	 *
	 * @var array<string, int>
	 */
	private $hits = array();

	/**
	 * Constructor.
	 *
	 * @param bool $recording Whether this request counts.
	 */
	public function __construct( bool $recording = false ) {
		$this->recording = $recording;
	}

	/**
	 * Whether this request counts.
	 *
	 * @return bool
	 */
	public function recording(): bool {
		return $this->recording;
	}

	/**
	 * A fix changed something.
	 *
	 * @param string $fix_id Fix ID.
	 * @param int    $count  How many things.
	 * @return void
	 */
	public function hit( string $fix_id, int $count = 1 ): void {
		if ( $this->recording ) {
			$this->hits[ $fix_id ] = ( $this->hits[ $fix_id ] ?? 0 ) + $count;
		}
	}

	/**
	 * What was counted, by fix ID.
	 *
	 * @return array<string, int>
	 */
	public function hits(): array {
		return $this->hits;
	}
}
