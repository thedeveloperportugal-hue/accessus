<?php
/**
 * Stores scan results and works out what changed.
 *
 * @package Accessus
 */

namespace Accessus\Scan;

use Accessus\Dismissals\Rules;
use Accessus\Fingerprint\Fingerprint;
use Accessus\Repository\Contracts\CheckStore;
use Accessus\Repository\Contracts\DismissalStore;
use Accessus\Repository\Contracts\GroupStore;
use Accessus\Repository\Contracts\IssueStore;
use Accessus\Repository\Contracts\RunStore;
use Accessus\Repository\Contracts\UrlStore;
use Accessus\Repository\UrlRepository;
use Accessus\Rules\RuleRegistry;

/**
 * Ingests one page scan (one URL, one viewport):
 *
 * - The server is authoritative for snippet_hash and fingerprint: both are
 *   recomputed with the PHP twin of the engine's fingerprinting. Client values
 *   that differ are counted as fingerprint_mismatches (a parity monitor).
 * - Severity comes from the rule registry; unknown rules are skipped and counted.
 * - An optional per-issue check can confirm, update or drop issues using
 *   server-side information (e.g. AnimatedImageCheck reads uploaded images).
 * - Issues present now are inserted or refreshed (resolved ones reopen); open
 *   issues no longer present are resolved. Dismissed issues keep their state.
 * - With a DismissalStore, dismissals apply to the issues found
 *   (Dismissals\Rules): covered ones are dismissed, and remediated or
 *   changed ones are reopened with the reason.
 * - With a GroupStore, the groups of the fingerprints this scan changed are
 *   updated after the write (template-level issues, M1-16).
 * - The rules that applied to the page are stored, and the passed-checks
 *   score (Score) is returned with the summary.
 * - Re-sending the same payload changes nothing except timestamps.
 */
final class ResultsIngestor {

	/** Maximum issues per payload. */
	public const MAX_ISSUES = 2000;

	/** Maximum request body size in bytes. */
	public const MAX_BYTES = 2097152;

	/** Most details per issue. */
	public const MAX_DETAILS = 10;

	/** Longest detail value, in characters. */
	public const MAX_DETAIL_LENGTH = 200;

	/**
	 * URL storage.
	 *
	 * @var UrlStore
	 */
	private $urls;

	/**
	 * Issue storage.
	 *
	 * @var IssueStore
	 */
	private $issues;

	/**
	 * Run storage.
	 *
	 * @var RunStore
	 */
	private $runs;

	/**
	 * Site home URL; only URLs on this site are accepted.
	 *
	 * @var string
	 */
	private $home_url;

	/**
	 * Maps a URL to its WordPress object: array{object_type, object_subtype, object_id}.
	 *
	 * @var callable(string): array{object_type: string, object_subtype: string, object_id: int, is_preview?: int}
	 */
	private $resolve_object;

	/**
	 * Runs a callback in a database transaction.
	 *
	 * @var callable(callable): mixed
	 */
	private $transaction;

	/**
	 * Per-issue check: returns the (maybe updated) row, or null to drop it.
	 *
	 * @var callable(array<string, mixed>, string): (array<string, mixed>|null)|null
	 */
	private $check;

	/**
	 * Applicable-rule storage, for the passed-checks score.
	 *
	 * @var CheckStore|null
	 */
	private $checks;

	/**
	 * Issue groups, updated for the fingerprints each scan changes (M1-16).
	 *
	 * @var GroupStore|null
	 */
	private $groups;

	/**
	 * Dismissals, applied to each scan's issues (M1-17).
	 *
	 * @var DismissalStore|null
	 */
	private $dismissals;

	/**
	 * Returns the current template signature, stored with each scan (M1-15).
	 *
	 * @var callable(): string|null
	 */
	private $template_fp;

	/**
	 * Constructor.
	 *
	 * @param UrlStore            $urls           URL storage.
	 * @param IssueStore          $issues         Issue storage.
	 * @param RunStore            $runs           Run storage.
	 * @param string              $home_url       Site home URL.
	 * @param callable            $resolve_object URL => object fields, used for new URLs.
	 * @param callable            $transaction    Runs a callback in a transaction.
	 * @param callable|null       $check          Per-issue check (row, page URL) => row or null to drop.
	 * @param CheckStore|null     $checks         Applicable-rule storage; without it no score is kept.
	 * @param callable|null       $template_fp    Returns the current template signature; without it none is stored.
	 * @param GroupStore|null     $groups     Issue groups; without it none are kept.
	 * @param DismissalStore|null $dismissals Dismissals; without them, only stored states are kept.
	 */
	public function __construct( UrlStore $urls, IssueStore $issues, RunStore $runs, string $home_url, callable $resolve_object, callable $transaction, ?callable $check = null, ?CheckStore $checks = null, ?callable $template_fp = null, ?GroupStore $groups = null, ?DismissalStore $dismissals = null ) {
		$this->urls           = $urls;
		$this->issues         = $issues;
		$this->runs           = $runs;
		$this->home_url       = $home_url;
		$this->resolve_object = $resolve_object;
		$this->transaction    = $transaction;
		$this->check          = $check;
		$this->checks         = $checks;
		$this->template_fp    = $template_fp;
		$this->groups         = $groups;
		$this->dismissals     = $dismissals;
	}

	/**
	 * Ingest one scan.
	 *
	 * @param array<string, mixed> $payload Validated payload: url, run_id, viewport, content_fp, issues[], applicable_rules[].
	 * @throws IngestException When the payload is rejected.
	 * @return array<string, mixed> Summary counts, the URL ID and, with a CheckStore, the score.
	 */
	public function ingest( array $payload ): array {
		$url      = (string) $payload['url'];
		$viewport = (string) $payload['viewport'];
		$run_id   = (int) ( $payload['run_id'] ?? 0 );
		$incoming = is_array( $payload['issues'] ?? null ) ? $payload['issues'] : array();

		if ( count( $incoming ) > self::MAX_ISSUES ) {
			throw new IngestException(
				'accessus_rest_payload_too_large',
				sprintf( 'At most %d issues per page.', self::MAX_ISSUES ), // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- Returned as a JSON REST error, not HTML.
				413
			);
		}
		if ( ! self::is_same_site( $url, $this->home_url ) ) {
			throw new IngestException( 'accessus_rest_foreign_url', 'Only URLs on this site can be scanned.', 400 );
		}
		if ( $run_id > 0 && null === $this->runs->find( $run_id ) ) {
			throw new IngestException( 'accessus_rest_unknown_run', 'Unknown scan run.', 400 );
		}

		list( $rows, $skipped, $mismatches, $dropped ) = $this->prepare_issues( $incoming, $url );

		$url_id = $this->url_id( $url );
		$before = $this->issues->fingerprint_states( $url_id, $viewport );
		$now    = gmdate( 'Y-m-d H:i:s' );

		$present    = array_column( $rows, 'fingerprint' );
		$applicable = self::applicable( $payload['applicable_rules'] ?? array() );
		// The desktop pass gives the page's content fingerprint; the mobile one
		// keeps it.
		$content_fp  = 'mobile' === $viewport ? null : (string) $payload['content_fp'];
		$template_fp = null === $this->template_fp ? null : (string) call_user_func( $this->template_fp );
		$resolved    = call_user_func(
			$this->transaction,
			function () use ( $url_id, $viewport, $rows, $present, $now, $applicable, $content_fp, $template_fp ): int {
				$this->issues->bulk_upsert( $url_id, $viewport, $rows, $now );
				if ( null !== $this->checks ) {
					$this->checks->record( $url_id, $viewport, $applicable, $now );
				}
				$resolved = $this->issues->resolve_missing( $url_id, $viewport, $present, $now );
				$this->apply_dismissals( $url_id, $viewport, $rows, $now );
				$this->urls->record_scan( $url_id, $content_fp, 'ok', '', $template_fp );
				return $resolved;
			}
		);

		// After the transaction: scans of other pages add to the same row at the
		// same time, which MariaDB refuses inside one under snapshot isolation.
		// The run's done count comes from POST /runs/{id}/report, once per URL;
		// a URL is posted once per viewport.
		if ( $run_id > 0 ) {
			$this->runs->increment( $run_id, 'issues_found', count( $rows ) );
		}

		// Template-level groups (M1-16) of what changed here: the issues
		// present now, and open ones this scan resolved.
		if ( null !== $this->groups ) {
			$open = array_keys(
				array_filter(
					$before,
					static function ( string $state ): bool {
						return 'open' === $state;
					}
				)
			);
			$this->groups->recalculate( array_merge( $present, array_diff( $open, $present ) ), $now );
		}

		$new      = 0;
		$still    = 0;
		$reopened = 0;
		foreach ( $present as $fingerprint ) {
			if ( ! isset( $before[ $fingerprint ] ) ) {
				++$new;
			} elseif ( 'resolved' === $before[ $fingerprint ] ) {
				++$reopened;
			} else {
				++$still;
			}
		}

		$summary = array(
			'url_id'                 => $url_id,
			'new'                    => $new,
			'still_present'          => $still,
			'reopened'               => $reopened,
			'resolved'               => (int) $resolved,
			'skipped_unknown_rules'  => $skipped,
			'fingerprint_mismatches' => $mismatches,
			'dropped_by_checks'      => $dropped,
		);
		if ( null !== $this->checks ) {
			$summary['score'] = Score::compute( $applicable, $this->checks->failed_rules( $url_id, $viewport ) );
		}
		/**
		 * Filters the summary of a page's scan results, once they're saved.
		 * Add-ons settle their own findings on the page here: Accessus Pro
		 * confirms or drops its possible issues on the desktop pass.
		 *
		 * @param array<string, mixed>             $summary  The summary.
		 * @param int                              $url_id   The page's URL ID.
		 * @param string                           $viewport desktop or mobile.
		 * @param array<int, array<string, mixed>> $rows     The issues found: rule_id, fingerprint, landmark, path, snippet_hash, among others.
		 */
		$summary = (array) apply_filters( 'accessus_scan_results_saved', $summary, $url_id, $viewport, $rows );
		/** Fires after scan results, dismissals or the URL inventory change, e.g. to clear the dashboard's cache (M2-14). */
		do_action( 'accessus_results_changed' );
		return $summary;
	}

	/**
	 * Known rule IDs from the payload's applicable_rules, sorted and unique.
	 *
	 * @param mixed $ids Value from the payload.
	 * @return string[]
	 */
	private static function applicable( $ids ): array {
		if ( ! is_array( $ids ) ) {
			return array();
		}
		$known = array_values( array_unique( array_filter( array_map( 'strval', $ids ), array( RuleRegistry::class, 'exists' ) ) ) );
		sort( $known );
		return $known;
	}

	/**
	 * Apply the dismissals that may cover this page's issues (Dismissals\Rules).
	 *
	 * @param int                              $url_id   URL ID.
	 * @param string                           $viewport Viewport.
	 * @param array<int, array<string, mixed>> $rows     Issues found.
	 * @param string                           $now      UTC time of the scan.
	 * @return void
	 */
	private function apply_dismissals( int $url_id, string $viewport, array $rows, string $now ): void {
		if ( null === $this->dismissals || empty( $rows ) ) {
			return;
		}
		$found = $this->dismissals->applicable( $url_id, array_column( $rows, 'fingerprint' ), array_column( $rows, 'location_hash' ) );
		if ( empty( $found ) ) {
			return;
		}
		$result = Rules::apply( $found, $rows, $now );
		foreach ( $result['marks'] as list( $what, $dismissal_id, $fingerprints ) ) {
			$dismissed = Rules::DISMISSED === $what;
			$this->issues->mark_dismissal( $url_id, $viewport, $fingerprints, $dismissed ? 'dismissed' : 'open', $dismissal_id, $dismissed ? '' : $what );
		}
		foreach ( $result['close'] as $dismissal_id => $reason ) {
			if ( $this->dismissals->close( $dismissal_id, $now, 0, $reason ) ) {
				$this->issues->reopen_by_dismissal( $dismissal_id, $reason );
			}
		}
	}

	/**
	 * Recompute hashes and fingerprints, apply registry severity, drop unknown rules.
	 *
	 * Occurrence indexes follow the payload order. Issues sharing a fingerprint
	 * base are identical for fingerprinting, so any order gives the same set of
	 * fingerprints; mismatches are therefore counted as a multiset difference.
	 *
	 * @param array<int, array<string, mixed>> $incoming Issues from the payload.
	 * @param string                           $page_url Scanned URL, for the per-issue check.
	 * @return array{0: array<int, array<string, mixed>>, 1: int, 2: int, 3: int} Rows, skipped, mismatches, dropped by the check.
	 */
	private function prepare_issues( array $incoming, string $page_url ): array {
		$rows        = array();
		$skipped     = 0;
		$dropped     = 0;
		$occurrences = array();
		$locations   = array();
		$client      = array();

		foreach ( $incoming as $issue ) {
			$rule = RuleRegistry::get( (string) ( $issue['rule_id'] ?? '' ) );
			if ( null === $rule ) {
				++$skipped;
				continue;
			}

			$snippet  = (string) ( $issue['snippet'] ?? '' );
			$selector = (string) ( $issue['selector'] ?? '' );
			$landmark = (string) ( $issue['landmark'] ?? '' );

			$row = array(
				'rule_id'           => $rule['id'],
				'fingerprint'       => '',
				'snippet_hash'      => '',
				'type'              => 'needs-review' === ( $issue['type'] ?? '' ) ? 'needs-review' : $rule['type'],
				'severity'          => (int) $rule['severity'],
				'confidence'        => (string) ( $issue['confidence'] ?? $rule['confidence'] ),
				'source'            => 'engine',
				'selector'          => $selector,
				'ancestry'          => (string) ( $issue['ancestry'] ?? '' ),
				'xpath'             => (string) ( $issue['xpath'] ?? '' ),
				'snippet'           => $snippet,
				'landmark'          => $landmark,
				'landmark_selector' => (string) ( $issue['landmark_selector'] ?? '' ),
				'path'              => (string) ( $issue['path'] ?? '' ),
				'details'           => self::details( $issue['details'] ?? null ),
			);

			if ( null !== $this->check ) {
				$row = call_user_func( $this->check, $row, $page_url );
				if ( null === $row ) {
					++$dropped;
					continue;
				}
			}

			// Fingerprints are computed after the check, so dropped issues don't
			// shift the occurrence index of the ones that stay.
			$snippet_hash = Fingerprint::snippet_hash( $snippet );
			$base         = implode( '|', array( $rule['id'], $landmark, Fingerprint::normalize_selector( $selector ), $snippet_hash ) );
			$occurrence   = $occurrences[ $base ] ?? 0;

			$occurrences[ $base ] = $occurrence + 1;
			$client[]             = (string) ( $issue['fingerprint'] ?? '' );

			$place               = implode( '|', array( $rule['id'], $landmark, Fingerprint::normalize_selector( $selector ) ) );
			$location            = $locations[ $place ] ?? 0;
			$locations[ $place ] = $location + 1;

			$row['snippet_hash']  = $snippet_hash;
			$row['fingerprint']   = Fingerprint::issue_fingerprint( $rule['id'], $landmark, $selector, $snippet_hash, $occurrence );
			$row['location_hash'] = Fingerprint::location_hash( $rule['id'], $landmark, $selector, $location );
			$rows[]               = $row;
		}

		// Multiset difference between client and server fingerprints.
		$server_counts = array_count_values( array_column( $rows, 'fingerprint' ) );
		$mismatches    = 0;
		foreach ( array_count_values( $client ) as $fingerprint => $count ) {
			$matched                       = min( $count, $server_counts[ $fingerprint ] ?? 0 );
			$mismatches                   += $count - $matched;
			$server_counts[ $fingerprint ] = ( $server_counts[ $fingerprint ] ?? 0 ) - $matched;
		}

		return array( $rows, $skipped, $mismatches, $dropped );
	}

	/**
	 * Issue details as stored: JSON of at most MAX_DETAILS scalar values with
	 * snake_case keys, strings cut to MAX_DETAIL_LENGTH; "" when there are none.
	 *
	 * @param mixed $details Details from the payload.
	 * @return string
	 */
	public static function details( $details ): string {
		if ( ! is_array( $details ) ) {
			return '';
		}
		$clean = array();
		foreach ( $details as $key => $value ) {
			if ( count( $clean ) >= self::MAX_DETAILS ) {
				break;
			}
			if ( ! is_string( $key ) || ! preg_match( '/^[a-z][a-z0-9_]{0,31}$/', $key ) ) {
				continue;
			}
			if ( is_int( $value ) || is_float( $value ) ) {
				$clean[ $key ] = is_float( $value ) && is_finite( $value ) ? round( $value, 2 ) : $value;
			} elseif ( is_string( $value ) ) {
				$clean[ $key ] = function_exists( 'mb_substr' ) ? mb_substr( $value, 0, self::MAX_DETAIL_LENGTH ) : substr( $value, 0, self::MAX_DETAIL_LENGTH );
			}
		}
		return $clean ? (string) wp_json_encode( $clean ) : '';
	}

	/**
	 * ID of the URL row, creating it (with its WordPress object) when new.
	 *
	 * @param string $url URL.
	 * @throws IngestException When the URL cannot be stored.
	 * @return int
	 */
	private function url_id( string $url ): int {
		$existing = $this->urls->find_by_url( $url );
		if ( null !== $existing ) {
			return (int) $existing['id'];
		}

		$object = call_user_func( $this->resolve_object, $url );
		$id     = $this->urls->upsert(
			array(
				'url'            => $url,
				'object_type'    => $object['object_type'],
				'object_subtype' => $object['object_subtype'],
				'object_id'      => $object['object_id'],
				'is_preview'     => (int) ( $object['is_preview'] ?? 0 ),
				'status'         => 'active',
			)
		);
		if ( $id < 1 ) {
			throw new IngestException( 'accessus_rest_storage_failed', 'Could not store the URL.', 500 );
		}
		return $id;
	}

	/**
	 * Whether a URL has the same scheme, host and port as the site.
	 *
	 * @param string $url      URL.
	 * @param string $home_url Home URL.
	 * @return bool
	 */
	public static function is_same_site( string $url, string $home_url ): bool {
		$a = wp_parse_url( UrlRepository::normalize( $url ) );
		$b = wp_parse_url( UrlRepository::normalize( $home_url ) );
		if ( ! is_array( $a ) || ! is_array( $b ) || empty( $a['host'] ) || empty( $b['host'] ) ) {
			return false;
		}
		return ( $a['scheme'] ?? '' ) === ( $b['scheme'] ?? '' )
			&& $a['host'] === $b['host']
			&& ( $a['port'] ?? null ) === ( $b['port'] ?? null );
	}
}
