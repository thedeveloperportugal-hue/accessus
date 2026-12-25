<?php
/**
 * Dismissing and reopening issues.
 *
 * @package Accessus
 */

namespace Accessus\Dismissals;

use Accessus\Repository\Contracts\DismissalStore;
use Accessus\Repository\Contracts\GroupStore;
use Accessus\Repository\Contracts\IssueStore;
use Accessus\Repository\Contracts\UrlStore;

// phpcs:disable WordPress.Security.EscapeOutput.ExceptionNotEscaped -- Messages go out as JSON REST errors, never as HTML.

/**
 * Dismissals (M1-17):
 *
 * - **One issue on one page** (dismiss_issue): covers that fingerprint on
 *   that URL, at both viewports.
 * - **A group, site-wide** (dismiss_group): covers the fingerprint on every
 *   page in one write, and on pages scanned later.
 * - Each stores a reason (Rules::REASONS), an optional plain-text comment
 *   (at most MAX_COMMENT characters), the user and the time.
 * - **Reopen** ends a dismissal (kept as history) and reopens its issues,
 *   except where another active dismissal still covers them.
 *
 * Policy decides who may; scans then apply dismissals with Rules.
 */
final class Service {

	/** Longest comment, in characters. */
	public const MAX_COMMENT = 1000;

	/**
	 * Dismissals.
	 *
	 * @var DismissalStore
	 */
	private $dismissals;

	/**
	 * Issues.
	 *
	 * @var IssueStore
	 */
	private $issues;

	/**
	 * Groups.
	 *
	 * @var GroupStore
	 */
	private $groups;

	/**
	 * URLs, for who owns a page.
	 *
	 * @var UrlStore
	 */
	private $urls;

	/**
	 * Permissions.
	 *
	 * @var Policy
	 */
	private $policy;

	/**
	 * Runs a callback in a database transaction.
	 *
	 * @var callable(callable): mixed
	 */
	private $transaction;

	/**
	 * Current UTC time as "Y-m-d H:i:s".
	 *
	 * @var callable(): string
	 */
	private $clock;

	/**
	 * Constructor.
	 *
	 * @param DismissalStore $dismissals  Dismissals.
	 * @param IssueStore     $issues      Issues.
	 * @param GroupStore     $groups      Groups.
	 * @param UrlStore       $urls        URLs.
	 * @param Policy         $policy      Permissions.
	 * @param callable       $transaction Runs a callback in a transaction.
	 * @param callable|null  $clock       Current UTC time; defaults to gmdate().
	 */
	public function __construct( DismissalStore $dismissals, IssueStore $issues, GroupStore $groups, UrlStore $urls, Policy $policy, callable $transaction, ?callable $clock = null ) {
		$this->dismissals  = $dismissals;
		$this->issues      = $issues;
		$this->groups      = $groups;
		$this->urls        = $urls;
		$this->policy      = $policy;
		$this->transaction = $transaction;
		$this->clock       = $clock ?? static function (): string {
			return gmdate( 'Y-m-d H:i:s' );
		};
	}

	/**
	 * Dismiss one issue on its page.
	 *
	 * @param int    $issue_id Issue ID.
	 * @param string $reason   One of Rules::REASONS.
	 * @param string $comment  Plain text.
	 * @param int    $user_id  Who.
	 * @throws DismissalException When not found, not allowed, or not open.
	 * @return array{dismissal: array<string, mixed>, issues: int} The dismissal, and how many issue rows it dismissed.
	 */
	public function dismiss_issue( int $issue_id, string $reason, string $comment, int $user_id ): array {
		$issue = $this->issues->find( $issue_id );
		if ( null === $issue ) {
			throw self::not_found();
		}
		if ( ! $this->policy->may_dismiss_page( (array) $this->urls->find( (int) $issue['url_id'] ), $user_id ) ) {
			throw self::forbidden();
		}
		self::check_open( (string) $issue['state'] );
		self::check_input( $reason, $comment );

		return $this->dismiss(
			array(
				'fingerprint'   => (string) $issue['fingerprint'],
				'scope'         => 'page',
				'url_id'        => (int) $issue['url_id'],
				'rule_id'       => (string) $issue['rule_id'],
				'snippet_hash'  => (string) $issue['snippet_hash'],
				'location_hash' => (string) ( $issue['location_hash'] ?? '' ),
				'reason'        => $reason,
				'comment'       => $comment,
				'user_id'       => $user_id,
			)
		);
	}

	/**
	 * Dismiss a group on every page.
	 *
	 * @param int    $group_id Group ID.
	 * @param string $reason   One of Rules::REASONS.
	 * @param string $comment  Plain text.
	 * @param int    $user_id  Who.
	 * @throws DismissalException When not found, not allowed, or not open.
	 * @return array{dismissal: array<string, mixed>, issues: int}
	 */
	public function dismiss_group( int $group_id, string $reason, string $comment, int $user_id ): array {
		if ( ! $this->policy->may_dismiss_sitewide( $user_id ) ) {
			throw self::forbidden();
		}
		$group = $this->groups->find( $group_id );
		if ( null === $group ) {
			throw self::not_found();
		}
		self::check_open( (string) $group['state'] );
		self::check_input( $reason, $comment );

		$sample = (array) $this->issues->first_by_fingerprint( (string) $group['fingerprint'] );
		return $this->dismiss(
			array(
				'fingerprint'   => (string) $group['fingerprint'],
				'scope'         => 'sitewide',
				'url_id'        => 0,
				'rule_id'       => (string) $group['rule_id'],
				'snippet_hash'  => (string) ( $sample['snippet_hash'] ?? '' ),
				'location_hash' => (string) ( $sample['location_hash'] ?? '' ),
				'reason'        => $reason,
				'comment'       => $comment,
				'user_id'       => $user_id,
			)
		);
	}

	/**
	 * Reopen a dismissal: end it and reopen the issues it covers, except
	 * those another active dismissal still covers.
	 *
	 * @param int $dismissal_id Dismissal ID.
	 * @param int $user_id      Who.
	 * @throws DismissalException When not found, not allowed, or already ended.
	 * @return array{dismissal: array<string, mixed>, issues: int} The ended dismissal, and how many issue rows reopened.
	 */
	public function reopen( int $dismissal_id, int $user_id ): array {
		$dismissal = $this->dismissals->find( $dismissal_id );
		if ( null === $dismissal ) {
			throw self::not_found();
		}
		$allowed = 'sitewide' === $dismissal['scope']
			? $this->policy->may_dismiss_sitewide( $user_id )
			: $this->policy->may_dismiss_page( (array) $this->urls->find( (int) $dismissal['url_id'] ), $user_id );
		if ( ! $allowed ) {
			throw self::forbidden();
		}
		if ( null !== ( $dismissal['reopened_at'] ?? null ) ) {
			throw self::already_reopened();
		}

		$now         = (string) call_user_func( $this->clock );
		$fingerprint = (string) $dismissal['fingerprint'];
		$reopened    = (int) call_user_func(
			$this->transaction,
			function () use ( $dismissal_id, $user_id, $now, $fingerprint ): int {
				if ( ! $this->dismissals->close( $dismissal_id, $now, $user_id, Rules::REOPENED ) ) {
					return 0;
				}
				$reopened = $this->issues->reopen_by_dismissal( $dismissal_id, Rules::REOPENED );
				foreach ( $this->dismissals->active_for_fingerprint( $fingerprint ) as $other ) {
					$reopened -= $this->issues->cover( (int) $other['id'], $fingerprint, 'page' === $other['scope'] ? (int) $other['url_id'] : 0 );
				}
				return max( 0, $reopened );
			}
		);
		$this->groups->recalculate( array( $fingerprint ), $now );
		/** This action is documented in src/Scan/ResultsIngestor.php */
		do_action( 'accessus_results_changed' );
		$ended = (array) $this->dismissals->find( $dismissal_id );

		/**
		 * A dismissal has ended: its issues are open again.
		 *
		 * @param int                  $dismissal_id The dismissal.
		 * @param array<string, mixed> $dismissal    Its row, as it is now.
		 */
		do_action( 'accessus_dismissal_removed', $dismissal_id, $ended );

		return array(
			'dismissal' => $ended,
			'issues'    => $reopened,
		);
	}

	/**
	 * Store a dismissal and dismiss what it covers, then update the group.
	 *
	 * @param array<string, mixed> $data Dismissal columns, without created_at.
	 * @throws DismissalException When it could not be stored.
	 * @return array{dismissal: array<string, mixed>, issues: int}
	 */
	private function dismiss( array $data ): array {
		$now                = (string) call_user_func( $this->clock );
		$data['created_at'] = $now;
		list( $id, $count ) = call_user_func(
			$this->transaction,
			function () use ( $data ): array {
				$id = $this->dismissals->insert( $data );
				return array( $id, $id > 0 ? $this->issues->cover( $id, (string) $data['fingerprint'], (int) $data['url_id'] ) : 0 );
			}
		);
		if ( $id <= 0 ) {
			throw new DismissalException( 'accessus_rest_dismiss_failed', __( 'The dismissal could not be saved.', 'accessus' ), 500 );
		}
		$this->groups->recalculate( array( (string) $data['fingerprint'] ), $now );
		/** This action is documented in src/Scan/ResultsIngestor.php */
		do_action( 'accessus_results_changed' );
		$dismissal = (array) $this->dismissals->find( $id );

		/**
		 * An issue, or a group across the site, has been dismissed.
		 *
		 * @param int                  $id        The dismissal.
		 * @param array<string, mixed> $dismissal Its row: fingerprint, url_id (0 across the site), reason, comment, created_by.
		 */
		do_action( 'accessus_dismissal_created', $id, $dismissal );

		return array(
			'dismissal' => $dismissal,
			'issues'    => (int) $count,
		);
	}

	/**
	 * Only open issues and groups can be dismissed.
	 *
	 * @param string $state Issue or group state.
	 * @throws DismissalException When it is dismissed or resolved.
	 * @return void
	 */
	private static function check_open( string $state ): void {
		if ( 'dismissed' === $state ) {
			throw new DismissalException( 'accessus_rest_already_dismissed', __( 'This is already dismissed.', 'accessus' ), 409 );
		}
		if ( 'open' !== $state ) {
			throw new DismissalException( 'accessus_rest_not_open', __( 'Only open issues can be dismissed.', 'accessus' ), 409 );
		}
	}

	/**
	 * A known reason and a comment that isn't too long.
	 *
	 * @param string $reason  Reason.
	 * @param string $comment Comment.
	 * @throws DismissalException When either is invalid.
	 * @return void
	 */
	private static function check_input( string $reason, string $comment ): void {
		if ( ! in_array( $reason, Rules::REASONS, true ) ) {
			throw new DismissalException( 'accessus_rest_invalid_reason', __( 'Unknown dismissal reason.', 'accessus' ), 400 );
		}
		if ( mb_strlen( $comment ) > self::MAX_COMMENT ) {
			throw new DismissalException(
				'accessus_rest_comment_too_long',
				/* translators: %d: maximum number of characters. */
				sprintf( __( 'Comments can be at most %d characters.', 'accessus' ), self::MAX_COMMENT ),
				400
			);
		}
	}

	/**
	 * Already reopened.
	 *
	 * @return DismissalException
	 */
	private static function already_reopened(): DismissalException {
		return new DismissalException( 'accessus_rest_not_dismissed', __( 'This dismissal was already reopened.', 'accessus' ), 409 );
	}

	/**
	 * Not found.
	 *
	 * @return DismissalException
	 */
	private static function not_found(): DismissalException {
		return new DismissalException( 'accessus_rest_not_found', __( 'Not found.', 'accessus' ), 404 );
	}

	/**
	 * Not allowed.
	 *
	 * @return DismissalException
	 */
	private static function forbidden(): DismissalException {
		return new DismissalException( 'accessus_rest_forbidden', __( 'Sorry, you are not allowed to do that.', 'accessus' ), 403 );
	}
}
