<?php
/**
 * The plugin's general settings.
 *
 * @package Accessus
 */

namespace Accessus\Settings;

use Accessus\Options;

/**
 * The settings in accessus_settings (M2-21): how fast scans go, the reflow
 * checks, how long feedback is kept, the feedback inbox (M3-09 to M3-12),
 * and whether uninstalling removes the data.
 * Other settings have their own stores: the digest (Digest\Settings), the
 * inventory (Inventory\InventorySettings) and the trusted script hosts
 * (Scan\ScriptPolicy).
 */
final class GeneralSettings {

	/** Scan speeds, and the time between page loads each means, in milliseconds. */
	public const SPEEDS = array(
		'gentle' => 2000,
		'normal' => 1000,
		'fast'   => 250,
	);

	/** Default speed. */
	public const DEFAULT_SPEED = 'normal';

	/** Months feedback requests are kept, by default (M3-09). */
	public const FEEDBACK_RETENTION_MONTHS = 24;

	/** Longest time feedback requests are kept, in months. */
	public const MAX_FEEDBACK_RETENTION_MONTHS = 120;

	/**
	 * Settings, with defaults.
	 *
	 * @return array{scan_speed: string, reflow_checks: bool, rescan_after_days: int, feedback_retention_months: int, feedback_acknowledge: bool, feedback_notify: bool, pro_mentions: bool, delete_data_on_uninstall: bool}
	 */
	public function get(): array {
		$stored = get_option( Options::SETTINGS, array() );
		$stored = is_array( $stored ) ? $stored : array();
		$speed  = (string) ( $stored['scan_speed'] ?? self::DEFAULT_SPEED );
		return array(
			'scan_speed'                => isset( self::SPEEDS[ $speed ] ) ? $speed : self::DEFAULT_SPEED,
			'reflow_checks'             => (bool) ( $stored['reflow_checks'] ?? false ),
			'rescan_after_days'         => self::within( $stored['rescan_after_days'] ?? Options::RESCAN_AFTER_DAYS, 0, Options::MAX_RESCAN_AFTER_DAYS ),
			'feedback_retention_months' => self::within( $stored['feedback_retention_months'] ?? self::FEEDBACK_RETENTION_MONTHS, 1, self::MAX_FEEDBACK_RETENTION_MONTHS ),
			'feedback_acknowledge'      => (bool) ( $stored['feedback_acknowledge'] ?? true ),
			'feedback_notify'           => (bool) ( $stored['feedback_notify'] ?? true ),
			'pro_mentions'              => (bool) ( $stored['pro_mentions'] ?? true ),
			'delete_data_on_uninstall'  => (bool) ( $stored['delete_data_on_uninstall'] ?? false ),
		);
	}

	/**
	 * Change the fields given. Unknown fields are ignored, and numbers are
	 * kept within their limits.
	 *
	 * @param array<string, mixed> $changes Fields.
	 * @return array{scan_speed: string, reflow_checks: bool, rescan_after_days: int, feedback_retention_months: int, feedback_acknowledge: bool, feedback_notify: bool, pro_mentions: bool, delete_data_on_uninstall: bool}
	 */
	public function save( array $changes ): array {
		$stored = get_option( Options::SETTINGS, array() );
		$stored = is_array( $stored ) ? $stored : array();
		update_option( Options::SETTINGS, array_intersect_key( $changes, $this->get() ) + $stored );
		return $this->get();
	}

	/**
	 * The time between page loads in a scan.
	 *
	 * @return int Milliseconds.
	 */
	public function throttle_ms(): int {
		return self::SPEEDS[ $this->get()['scan_speed'] ];
	}

	/**
	 * A number within limits.
	 *
	 * @param mixed $value Value.
	 * @param int   $min   Lowest.
	 * @param int   $max   Highest.
	 * @return int
	 */
	private static function within( $value, int $min, int $max ): int {
		return max( $min, min( $max, is_numeric( $value ) ? (int) $value : $min ) );
	}
}
