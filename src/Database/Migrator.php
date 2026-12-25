<?php
/**
 * Runs pending database migrations.
 *
 * @package Accessus
 */

namespace Accessus\Database;

use Accessus\Options;

/**
 * Applies migrations newer than the stored schema version, in order.
 *
 * - The stored version advances after each successful migration, so a failure
 *   keeps the version of the last good step and the failed step is retried later.
 * - A failure is recorded in Options::MIGRATION_ERROR and retried no sooner than
 *   RETRY_AFTER seconds, so a broken migration doesn't run on every request.
 * - A lock option prevents two requests from migrating at the same time.
 */
final class Migrator {

	/** Seconds after which a lock left by a crashed request may be taken over. */
	public const LOCK_TTL = 600;

	/** Seconds to wait before retrying after a failure. */
	public const RETRY_AFTER = 3600;

	/**
	 * Migrations sorted by version, ascending.
	 *
	 * @var Migration[]
	 */
	private $migrations;

	/**
	 * Constructor.
	 *
	 * @param Migration[] $migrations Migrations, in any order.
	 * @throws \InvalidArgumentException When two migrations share a version or a version is not positive.
	 */
	public function __construct( array $migrations ) {
		$versions = array();
		foreach ( $migrations as $migration ) {
			$version = $migration->version();
			if ( $version < 1 || isset( $versions[ $version ] ) ) {
				throw new \InvalidArgumentException(
					sprintf( 'Migration versions must be unique positive integers; got %d twice or invalid.', (int) $version )
				);
			}
			$versions[ $version ] = true;
		}

		usort(
			$migrations,
			static function ( Migration $a, Migration $b ): int {
				return $a->version() <=> $b->version();
			}
		);

		$this->migrations = $migrations;
	}

	/**
	 * Highest version known to this code.
	 *
	 * @return int
	 */
	public function latest_version(): int {
		$last = end( $this->migrations );
		return $last ? $last->version() : 0;
	}

	/**
	 * Version stored in the database.
	 *
	 * @return int
	 */
	public function current_version(): int {
		return (int) get_option( Options::DB_VERSION, 0 );
	}

	/**
	 * Whether migrations are pending.
	 *
	 * @return bool
	 */
	public function needs_update(): bool {
		return $this->current_version() < $this->latest_version();
	}

	/**
	 * Whether an automatic attempt is allowed now (no recent failure).
	 *
	 * @return bool
	 */
	public function may_attempt(): bool {
		$error = get_option( Options::MIGRATION_ERROR );
		if ( ! is_array( $error ) || empty( $error['time'] ) ) {
			return true;
		}
		return ( time() - (int) $error['time'] ) >= self::RETRY_AFTER;
	}

	/**
	 * Run pending migrations.
	 *
	 * @return bool True when the database is up to date afterwards.
	 */
	public function run(): bool {
		if ( ! $this->needs_update() ) {
			delete_option( Options::MIGRATION_ERROR );
			return true;
		}

		if ( ! $this->acquire_lock() ) {
			return false;
		}

		try {
			$current = $this->current_version();

			foreach ( $this->migrations as $migration ) {
				if ( $migration->version() <= $current ) {
					continue;
				}

				try {
					$migration->up();
				} catch ( \Throwable $e ) {
					update_option(
						Options::MIGRATION_ERROR,
						array(
							'version'     => $migration->version(),
							'description' => $migration->description(),
							'message'     => $e->getMessage(),
							'time'        => time(),
						),
						false
					);
					return false;
				}

				update_option( Options::DB_VERSION, $migration->version(), true );
			}

			delete_option( Options::MIGRATION_ERROR );
			return true;
		} finally {
			delete_option( Options::MIGRATION_LOCK );
		}
	}

	/**
	 * Take the migration lock, or take over a lock older than LOCK_TTL.
	 *
	 * @return bool True if this request holds the lock.
	 */
	private function acquire_lock(): bool {
		if ( add_option( Options::MIGRATION_LOCK, time(), '', false ) ) {
			return true;
		}

		$locked_at = (int) get_option( Options::MIGRATION_LOCK, 0 );
		if ( ( time() - $locked_at ) > self::LOCK_TTL ) {
			update_option( Options::MIGRATION_LOCK, time(), false );
			return true;
		}

		return false;
	}
}
