<?php
/**
 * Runs the fixes that are on.
 *
 * @package Accessus
 */

namespace Accessus\Fixes;

use Accessus\Contracts\Registrable;
use Accessus\Scan\ScanMode;

/**
 * Registers the hooks of the fixes that are on, on the front end. With none on,
 * this adds no hook at all, and a fix that's off never runs a line.
 */
final class Runner implements Registrable {

	/**
	 * Settings.
	 *
	 * @var Settings
	 */
	private $settings;

	/**
	 * Constructor.
	 *
	 * @param Settings $settings Settings.
	 */
	public function __construct( Settings $settings ) {
		$this->settings = $settings;
	}

	/**
	 * Apply the fixes that are on, on init: their options have translated
	 * defaults, and translations can't load before then (WordPress 6.7 warns,
	 * and with WP_DEBUG_DISPLAY prints the warning into the page). With none
	 * on, or in the admin, nothing is hooked.
	 *
	 * @return void
	 */
	public function register(): void {
		if ( ! $this->settings->enabled_ids() || is_admin() ) {
			return;
		}
		add_action( 'init', array( $this, 'apply' ), 0 );
	}

	/**
	 * On init: apply the fixes that are on.
	 *
	 * @return void
	 */
	public function apply(): void {
		$enabled = $this->settings->enabled_ids();

		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Only whether it's there; ScanMode verifies the token.
		$mode     = isset( $_GET[ ScanMode::PARAM ] ) ? ScanMode::from_globals() : null;
		$scanning = null !== $mode && $mode->is_active();
		$log      = new FixLog( $scanning );
		foreach ( Registry::all() as $fix ) {
			if ( $fix->front_end() && in_array( $fix->id(), $enabled, true ) ) {
				$fix->apply( $this->settings->options( $fix ), $log );
			}
		}
		if ( $scanning ) {
			add_action(
				'shutdown',
				static function () use ( $log, $mode ): void {
					if ( ! $log->hits() ) {
						return;
					}
					/**
					 * What the fixes changed on a page rendered for a scan,
					 * for an add-on's record of them (Accessus Pro's fix log).
					 *
					 * @param array<string, int> $hits Changes, by fix ID.
					 * @param string             $url  The page.
					 * @param string             $date The day, Y-m-d in the site's time zone.
					 */
					do_action( 'accessus_fixes_counted', $log->hits(), $mode->current_url(), (string) wp_date( 'Y-m-d' ) );
				}
			);
		}
	}
}
