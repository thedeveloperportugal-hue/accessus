<?php
/**
 * Plugin deactivation.
 *
 * @package Accessus
 */

namespace Accessus\Lifecycle;

use Accessus\Jobs\Scheduler;
use Accessus\Options;

/**
 * Stops background work. Never deletes data: that only happens on uninstall,
 * and only when the site owner opted in.
 */
final class Deactivator {

	/**
	 * Deactivation hook callback.
	 *
	 * @return void
	 */
	public static function deactivate(): void {
		delete_option( Options::MIGRATION_LOCK );
		// Pending jobs would fail without their callbacks if another plugin runs
		// Action Scheduler meanwhile. Recurring jobs are scheduled again by the next
		// admin or cron request once the plugin is active (Jobs\Scheduler).
		Scheduler::unschedule_all();

		/**
		 * Fires when the plugin is deactivated, so modules can unschedule their jobs.
		 */
		do_action( 'accessus_deactivated' );
	}
}
