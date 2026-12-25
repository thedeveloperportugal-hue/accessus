<?php
/**
 * Which pages an incremental run takes.
 *
 * @package Accessus
 */

namespace Accessus\Queue;

/**
 * A URL is stale, and an incremental run takes it, when (M1-15):
 *
 * - it was never scanned, or its last scan failed
 * - its post was modified after its last scan
 * - the template signature changed since its last scan (Scan\TemplateSignature)
 * - its last scan is older than rescan_after_days (0 turns this off)
 *
 * UrlRepository::stale_condition() holds the SQL; this gives it the current
 * values. A full run takes every URL.
 */
final class Staleness {

	/**
	 * Current template signature.
	 *
	 * @var callable(): string
	 */
	private $signature;

	/**
	 * Days after which a scan is too old; 0 for never.
	 *
	 * @var int
	 */
	private $max_age_days;

	/**
	 * Constructor.
	 *
	 * @param callable $signature    Returns the current template signature.
	 * @param int      $max_age_days Days after which a scan is too old; 0 for never.
	 */
	public function __construct( callable $signature, int $max_age_days ) {
		$this->signature    = $signature;
		$this->max_age_days = max( 0, $max_age_days );
	}

	/**
	 * Days after which a scan is too old; 0 for never.
	 *
	 * @return int
	 */
	public function max_age_days(): int {
		return $this->max_age_days;
	}

	/**
	 * The values for UrlRepository::stale_condition().
	 *
	 * @param float $now Unix time.
	 * @return array{template_fp: string, scanned_before: string} Current signature; scans before this UTC "Y-m-d H:i:s" are too old ('' for no limit).
	 */
	public function criteria( float $now ): array {
		return array(
			'template_fp'    => (string) call_user_func( $this->signature ),
			'scanned_before' => $this->max_age_days > 0
				? gmdate( 'Y-m-d H:i:s', (int) floor( $now ) - $this->max_age_days * 86400 )
				: '',
		);
	}
}
