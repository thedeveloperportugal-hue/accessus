<?php
/**
 * Moves a draft's preview results to its permalink when it is published.
 *
 * @package Accessus
 */

namespace Accessus\Scan;

use Accessus\Contracts\Registrable;
use Accessus\Repository\CheckRepository;
use Accessus\Repository\IssueRepository;
use Accessus\Repository\UrlRepository;

/**
 * When a draft or pending post is published, its preview URL row (M1-10)
 * becomes the permalink row: the URL changes and is_preview is cleared, so the
 * issues and score it holds join the site-wide lists. Earlier results stored
 * for the permalink (a post that was published, unpublished and scanned as a
 * draft) are older than the preview's, so they are deleted.
 */
final class PreviewPromotion implements Registrable {

	/**
	 * URL storage.
	 *
	 * @var UrlRepository
	 */
	private $urls;

	/**
	 * Issue storage.
	 *
	 * @var IssueRepository
	 */
	private $issues;

	/**
	 * Applicable-rule storage.
	 *
	 * @var CheckRepository
	 */
	private $checks;

	/**
	 * Runs a callback in a database transaction.
	 *
	 * @var callable(callable): mixed
	 */
	private $transaction;

	/**
	 * Constructor.
	 *
	 * @param UrlRepository   $urls        URL storage.
	 * @param IssueRepository $issues      Issue storage.
	 * @param CheckRepository $checks      Applicable-rule storage.
	 * @param callable        $transaction Runs a callback in a transaction.
	 */
	public function __construct( UrlRepository $urls, IssueRepository $issues, CheckRepository $checks, callable $transaction ) {
		$this->urls        = $urls;
		$this->issues      = $issues;
		$this->checks      = $checks;
		$this->transaction = $transaction;
	}

	/**
	 * Hook post status changes (from the editor, REST, cron for scheduled posts).
	 *
	 * @return void
	 */
	public function register(): void {
		add_action( 'transition_post_status', array( $this, 'on_transition' ), 10, 3 );
	}

	/**
	 * Promote when a post becomes published.
	 *
	 * @param string $new_status New status.
	 * @param string $old_status Old status.
	 * @param mixed  $post       Post.
	 * @return void
	 */
	public function on_transition( $new_status, $old_status, $post ): void {
		if ( 'publish' !== $new_status || 'publish' === $old_status || ! $post instanceof \WP_Post ) {
			return;
		}
		$this->promote( (int) $post->ID, (string) get_permalink( $post ) );
	}

	/**
	 * Move a post's preview results to its permalink.
	 *
	 * @param int    $post_id   Post ID.
	 * @param string $permalink Published permalink.
	 * @return bool Whether a preview was promoted.
	 */
	public function promote( int $post_id, string $permalink ): bool {
		if ( '' === $permalink ) {
			return false;
		}
		$previews = $this->urls->paginate(
			array(
				'object_type' => 'post',
				'object_id'   => $post_id,
				'is_preview'  => 1,
			),
			1,
			10,
			'id',
			'DESC'
		);
		if ( empty( $previews ) ) {
			return false;
		}

		$keep     = (int) $previews[0]['id'];
		$existing = $this->urls->find_by_url( $permalink );
		$stale    = array_map( 'intval', array_column( array_slice( $previews, 1 ), 'id' ) );
		if ( null !== $existing && (int) $existing['id'] !== $keep ) {
			$stale[] = (int) $existing['id'];
		}

		call_user_func(
			$this->transaction,
			function () use ( $keep, $stale, $permalink ): void {
				foreach ( $stale as $url_id ) {
					$this->issues->delete_for_url( $url_id );
					$this->checks->delete_for_url( $url_id );
					$this->urls->delete( $url_id );
				}
				$this->urls->update(
					$keep,
					array(
						'url'        => UrlRepository::normalize( $permalink ),
						'url_hash'   => UrlRepository::hash( $permalink ),
						'is_preview' => 0,
						'updated_at' => UrlRepository::now(),
					)
				);
			}
		);
		/** This action is documented in src/Scan/ResultsIngestor.php */
		do_action( 'accessus_results_changed' );
		return true;
	}
}
