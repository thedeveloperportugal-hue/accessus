<?php
/**
 * Option names and defaults.
 *
 * @package Accessus
 */

namespace Accessus;

/**
 * Every option the plugin stores. All names start with Options::PREFIX so uninstall
 * can remove them by prefix.
 */
final class Options {

	public const PREFIX = 'accessus_';

	/** General settings array. */
	public const SETTINGS = 'accessus_settings';

	/** Schema version of the plugin's tables (int). */
	public const DB_VERSION = 'accessus_db_version';

	/** Last migration failure: array{version:int, message:string, time:int}. */
	public const MIGRATION_ERROR = 'accessus_migration_error';

	/** Unix time a migration run started; prevents concurrent runs. */
	public const MIGRATION_LOCK = 'accessus_migration_lock';

	/** Unix time the plugin was first activated on this site. */
	public const INSTALLED_AT = 'accessus_installed_at';

	/** Highest capability grant version applied to this site's roles (int). */
	public const CAPS_VERSION = 'accessus_caps_version';

	/** HMAC secret for scan tokens (64 hex characters). Not autoloaded. */
	public const SCAN_SECRET = 'accessus_scan_secret';

	/** Hosts whose scripts run during scans, besides the site's own (M2-01). Not autoloaded. */
	public const SCAN_SCRIPT_HOSTS = 'accessus_scan_script_hosts';

	/** Script origins the scan script policy blocked, with page counts (M2-01). Not autoloaded. */
	public const BLOCKED_SCRIPT_HOSTS = 'accessus_blocked_script_hosts';

	/** Last run of each background job (M2-07, Jobs\JobStatus). Not autoloaded. */
	public const JOBS = 'accessus_jobs';

	/** Site-wide changes waiting for the watchdog sample (M2-08, Watchdog\ChangeDetector). Not autoloaded. */
	public const WATCH_PENDING = 'accessus_watch_pending';

	/** The last watchdog sample: when, why, how many URLs, and the template signature (M2-08). Not autoloaded. */
	public const WATCH_SAMPLE = 'accessus_watch_sample';

	/** The last round of watchdog checks: when, how many URLs, preliminary issues and errors (M2-10). Not autoloaded. */
	public const WATCH_CHECK = 'accessus_watch_check';

	/** Email digest settings: on or off, recipients, frequency (M2-11). Not autoloaded. */
	public const DIGEST_SETTINGS = 'accessus_digest_settings';

	/** Email digest state: the last slot checked, the last one sent, and the result (M2-11). Not autoloaded. */
	public const DIGEST_STATE = 'accessus_digest_state';

	/** Secret the digest's unsubscribe links are signed with (M2-11). Not autoloaded. */
	public const DIGEST_SECRET = 'accessus_digest_secret';

	/** Which fixes are on, and their options (M2-18). Autoloaded: read on every front-end request. */
	public const FIXES = 'accessus_fixes';

	/** The dashboard's cached aggregates, cleared when results change (M2-14). Not autoloaded. */
	public const DASHBOARD_CACHE = 'accessus_dashboard_cache';

	/** URL inventory settings: custom URLs and exclude patterns (M1-11). Not autoloaded. */
	public const INVENTORY_SETTINGS = 'accessus_inventory_settings';

	/** State of the current or last inventory build (M1-11). Not autoloaded. */
	public const INVENTORY_BUILD = 'accessus_inventory_build';

	/** The beta channel's last check (M2-25). */
	public const BETA_LATEST = 'accessus_beta_latest';

	/** The scoping wizard's answers and result (M3-02). Not autoloaded. */
	public const SCOPING = 'accessus_scoping';

	/** Today's salt for the feedback form's rate limit, replaced daily (M3-10). Not autoloaded. */
	public const FEEDBACK_SALT = 'accessus_feedback_salt';

	/** When the feedback form was first shown: until then, nothing sent to the site is taken as a request (M3-16, S14). */
	public const FEEDBACK_FORM_SEEN = 'accessus_feedback_form_seen';

	/** Default for rescan_after_days. */
	public const RESCAN_AFTER_DAYS = 30;

	/** Longest rescan_after_days. */
	public const MAX_RESCAN_AFTER_DAYS = 365;

	/**
	 * Default general settings.
	 *
	 * @return array<string, mixed>
	 */
	public static function default_settings(): array {
		return array(
			// Uninstall removes data only when the site owner opts in.
			'delete_data_on_uninstall' => false,
			// "Scan changed pages" also takes pages last scanned longer ago than
			// this (M1-15); 0 turns that off.
			'rescan_after_days'        => self::RESCAN_AFTER_DAYS,
		);
	}

	/**
	 * Days after which a page counts as changed even if nothing else says so;
	 * 0 for never. Filterable with accessus_rescan_after_days.
	 *
	 * @return int 0 to MAX_RESCAN_AFTER_DAYS.
	 */
	public static function rescan_after_days(): int {
		$settings = get_option( self::SETTINGS, array() );
		$days     = is_array( $settings ) && isset( $settings['rescan_after_days'] ) && is_numeric( $settings['rescan_after_days'] )
			? (int) $settings['rescan_after_days']
			: self::RESCAN_AFTER_DAYS;
		/**
		 * Filters the days after which "Scan changed pages" rescans a page anyway.
		 *
		 * @param int $days Days; 0 for never.
		 */
		$days = (int) apply_filters( 'accessus_rescan_after_days', $days );
		return max( 0, min( self::MAX_RESCAN_AFTER_DAYS, $days ) );
	}

	/**
	 * Whether the site owner opted in to deleting all data on uninstall.
	 *
	 * @return bool
	 */
	public static function delete_data_on_uninstall(): bool {
		$settings = get_option( self::SETTINGS, array() );
		return is_array( $settings ) && ! empty( $settings['delete_data_on_uninstall'] );
	}
}
