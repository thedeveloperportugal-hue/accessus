<?php
/**
 * When background jobs last ran.
 *
 * @package Accessus
 */

namespace Accessus\Jobs;

use Accessus\Options;

/**
 * The last run of each job, for the dashboard and Site Health (M2-14, M2-23),
 * and whether it's on time.
 *
 * WP-Cron runs only when the site gets requests, and Action Scheduler runs on
 * WP-Cron, so on quiet sites a job can be hours late. A job counts as "late"
 * from one interval (at least an hour) after it was due, and as "stalled" once
 * it's more than a day late: on a site with any traffic, every job runs at
 * least daily.
 */
final class JobStatus {

	/** Seconds in a day. */
	public const DAY = 86400;

	/** Shortest grace before a job counts as late, in seconds. */
	public const MIN_GRACE = 3600;

	/** A pending continuation older than this is treated as lost, in seconds. */
	public const CONTINUATION_TIMEOUT = self::DAY;

	/**
	 * Status of every job that has run, as stored.
	 *
	 * @return array<string, mixed> Job IDs to status arrays.
	 */
	public function all(): array {
		$stored = get_option( Options::JOBS, array() );
		return is_array( $stored ) ? $stored : array();
	}

	/**
	 * Status of one job.
	 *
	 * @param string $id Job ID.
	 * @return array<string, mixed> Empty when it has never run.
	 */
	public function get( string $id ): array {
		$all = $this->all();
		return isset( $all[ $id ] ) && is_array( $all[ $id ] ) ? $all[ $id ] : array();
	}

	/**
	 * Merge fields into a job's status.
	 *
	 * @param string               $id     Job ID.
	 * @param array<string, mixed> $fields Fields to set.
	 * @return void
	 */
	public function update( string $id, array $fields ): void {
		$all        = $this->all();
		$all[ $id ] = array_merge( isset( $all[ $id ] ) && is_array( $all[ $id ] ) ? $all[ $id ] : array(), $fields );
		update_option( Options::JOBS, $all, false );
	}

	/**
	 * Whether a job's work is split over runs and the next one is queued, so a
	 * scheduled run shouldn't start it over.
	 *
	 * @param string $id  Job ID.
	 * @param int    $now Current Unix time.
	 * @return bool
	 */
	public function continuing( string $id, int $now ): bool {
		$since = (int) ( $this->get( $id )['continuing_since'] ?? 0 );
		return $since > 0 && $now - $since < self::CONTINUATION_TIMEOUT;
	}

	/**
	 * Whether a job ran on time.
	 *
	 * @param string $id       Job ID.
	 * @param int    $interval Seconds between runs.
	 * @param int    $now      Current Unix time.
	 * @return string 'never' (no finished run yet), 'ok', 'late' or 'stalled'.
	 */
	public function health( string $id, int $interval, int $now ): string {
		$finished = (int) ( $this->get( $id )['last_finished'] ?? 0 );
		if ( $finished < 1 ) {
			return 'never';
		}
		$late_by = $now - ( $finished + $interval );
		if ( $late_by <= max( $interval, self::MIN_GRACE ) ) {
			return 'ok';
		}
		return $late_by <= self::DAY ? 'late' : 'stalled';
	}

	/**
	 * How WP-Cron is set up.
	 *
	 * @return string 'wp-cron' (runs on page requests) or 'disabled'
	 *                (DISABLE_WP_CRON: a server cron must call wp-cron.php).
	 */
	public static function cron_mode(): string {
		return defined( 'DISABLE_WP_CRON' ) && DISABLE_WP_CRON ? 'disabled' : 'wp-cron';
	}
}
