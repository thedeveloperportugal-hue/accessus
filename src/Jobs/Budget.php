<?php
/**
 * Time and memory budget for one job run.
 *
 * @package Accessus
 */

namespace Accessus\Jobs;

/**
 * How much time and memory one run may use (R5: each run finishes within
 * 20 s and uses under 128 MB). A job checks exhausted() between steps and
 * stops, returning a cursor, once it's true.
 */
final class Budget {

	/** Default time for a run, in seconds, leaving room before 20 s. */
	public const SECONDS = 15.0;

	/** Default memory ceiling, in bytes, leaving room before 128 MB. */
	public const BYTES = 96 * 1024 * 1024;

	/**
	 * Growth allowed above the memory in use at the start, in bytes, when that
	 * is already near the ceiling (sites with many plugins): every run still
	 * gets some work done.
	 */
	public const MIN_GROWTH = 16 * 1024 * 1024;

	/**
	 * When the run stops, as a clock reading.
	 *
	 * @var float
	 */
	private $deadline;

	/**
	 * Memory ceiling, in bytes.
	 *
	 * @var int
	 */
	private $memory_limit;

	/**
	 * Clock, in seconds.
	 *
	 * @var callable(): float
	 */
	private $clock;

	/**
	 * Memory in use, in bytes.
	 *
	 * @var callable(): int
	 */
	private $memory;

	/**
	 * Start a budget now.
	 *
	 * @param float                    $seconds Time allowed.
	 * @param int                      $bytes   Memory ceiling.
	 * @param (callable(): float)|null $clock   Clock in seconds; defaults to microtime(true).
	 * @param (callable(): int)|null   $memory  Memory in use; defaults to memory_get_usage().
	 */
	public function __construct( float $seconds = self::SECONDS, int $bytes = self::BYTES, ?callable $clock = null, ?callable $memory = null ) {
		$this->clock  = $clock ?? static function (): float {
			return microtime( true );
		};
		$this->memory = $memory ?? static function (): int {
			return memory_get_usage();
		};

		$this->deadline     = ( $this->clock )() + $seconds;
		$this->memory_limit = max( $bytes, ( $this->memory )() + self::MIN_GROWTH );
	}

	/**
	 * Whether the run should stop now.
	 *
	 * @return bool
	 */
	public function exhausted(): bool {
		return ( $this->clock )() >= $this->deadline || ( $this->memory )() >= $this->memory_limit;
	}

	/**
	 * Memory ceiling for this run, in bytes.
	 *
	 * @return int
	 */
	public function memory_limit(): int {
		return $this->memory_limit;
	}
}
