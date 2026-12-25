<?php
/**
 * Database transactions.
 *
 * @package Accessus
 */

namespace Accessus\Database;

/**
 * Runs a callback in a transaction: commit on success, roll back on any error.
 * The plugin's tables are InnoDB by default; on MyISAM the statements are
 * accepted and simply have no effect.
 */
final class Transaction {

	/** Tries of work that conflicts with other requests. */
	private const MAX_ATTEMPTS = 3;

	/**
	 * Whether a transaction is open on this request.
	 *
	 * @var bool
	 */
	private static $open = false;

	/**
	 * Database handle.
	 *
	 * @var \wpdb
	 */
	private $wpdb;

	/**
	 * Constructor.
	 *
	 * @param \wpdb $wpdb Database handle.
	 */
	public function __construct( \wpdb $wpdb ) {
		$this->wpdb = $wpdb;
	}

	/**
	 * Whether a transaction is open on this request. Inside one, a conflict has
	 * undone everything so far, so a repository must stop at once.
	 *
	 * @return bool
	 */
	public static function open(): bool {
		return self::$open;
	}

	/**
	 * Whether a database error means another request got in the way.
	 *
	 * @param string $error The error.
	 * @return bool
	 */
	public static function is_conflict( string $error ): bool {
		return (bool) preg_match( '/deadlock|try restarting transaction/i', $error );
	}

	/**
	 * Run a callback in a transaction, and again when it conflicts with another
	 * request's. The callback must be safe to run again: all its writes were
	 * undone. Its errors stay out of the response, and still reach the log.
	 *
	 * @param callable $callback Work to do.
	 * @throws ConflictException When it still conflicts after the last try.
	 * @throws \Throwable Re-throws whatever the callback threw, after rolling back.
	 * @return mixed The callback's return value.
	 */
	public function __invoke( callable $callback ) {
		$shown      = $this->wpdb->hide_errors();
		self::$open = true;
		try {
			// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Transaction control statements.
			for ( $attempt = 1; ; $attempt++ ) {
				$this->wpdb->query( 'START TRANSACTION' );
				try {
					$result = $callback();
					$this->wpdb->query( 'COMMIT' );
					return $result;
				} catch ( ConflictException $e ) {
					$this->wpdb->query( 'ROLLBACK' );
					if ( $attempt >= self::MAX_ATTEMPTS ) {
						throw $e;
					}
					usleep( 50000 * $attempt );
				} catch ( \Throwable $e ) {
					$this->wpdb->query( 'ROLLBACK' );
					throw $e;
				}
			}
			// phpcs:enable
		} finally {
			self::$open = false;
			$this->wpdb->show_errors( $shown );
		}
	}
}
