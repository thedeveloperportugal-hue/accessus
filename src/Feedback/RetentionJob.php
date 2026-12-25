<?php
/**
 * Deletes old feedback requests.
 *
 * @package Accessus
 */

namespace Accessus\Feedback;

use Accessus\Jobs\Budget;
use Accessus\Jobs\Job;
use Accessus\Repository\FeedbackRepository;
use Accessus\Settings\GeneralSettings;

/**
 * Once a day, deletes the feedback requests sent longer ago than the
 * retention setting (M3-09, 24 months by default), in batches.
 */
final class RetentionJob implements Job {

	/** Job ID. */
	public const ID = 'feedback_retention';

	/** Requests deleted per query. */
	public const BATCH = 500;

	/**
	 * Requests.
	 *
	 * @var FeedbackRepository
	 */
	private $feedback;

	/**
	 * Settings.
	 *
	 * @var GeneralSettings
	 */
	private $settings;

	/**
	 * Current Unix time.
	 *
	 * @var callable(): int
	 */
	private $clock;

	/**
	 * Constructor.
	 *
	 * @param FeedbackRepository   $feedback Requests.
	 * @param GeneralSettings      $settings Settings.
	 * @param callable(): int|null $clock    Current Unix time; defaults to time().
	 */
	public function __construct( FeedbackRepository $feedback, GeneralSettings $settings, ?callable $clock = null ) {
		$this->feedback = $feedback;
		$this->settings = $settings;
		$this->clock    = $clock ?? 'time';
	}

	/**
	 * Job ID.
	 *
	 * @return string
	 */
	public function id(): string {
		return self::ID;
	}

	/**
	 * Once a day.
	 *
	 * @return int
	 */
	public function interval(): int {
		return DAY_IN_SECONDS;
	}

	/**
	 * The oldest time kept: the retention setting's months before now.
	 *
	 * @param int $now Unix time.
	 * @return string UTC, Y-m-d H:i:s.
	 */
	public function cutoff( int $now ): string {
		$months = $this->settings->get()['feedback_retention_months'];
		return gmdate( 'Y-m-d H:i:s', (int) strtotime( '-' . $months . ' months', $now ) );
	}

	/**
	 * Delete in batches until none are left or the budget is spent.
	 *
	 * @param array<string, mixed> $cursor Unused: each run starts from the oldest.
	 * @param Budget               $budget Time and memory.
	 * @return array<string, mixed>|null
	 */
	public function run( array $cursor, Budget $budget ): ?array { // phpcs:ignore Generic.CodeAnalysis.UnusedFunctionParameter.Found -- Job signature.
		$before = $this->cutoff( (int) ( $this->clock )() );
		do {
			$deleted = $this->feedback->delete_created_before( $before, self::BATCH );
			if ( self::BATCH === $deleted && $budget->exhausted() ) {
				return array( 'more' => true );
			}
		} while ( self::BATCH === $deleted );
		return null;
	}
}
