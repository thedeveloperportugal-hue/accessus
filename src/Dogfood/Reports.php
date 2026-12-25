<?php
/**
 * Dogfooding: false-positive reports and the triage report.
 *
 * @package Accessus
 */

namespace Accessus\Dogfood;

use Accessus\Repository\FalsePositiveRepository;
use Accessus\Repository\IssueRepository;
use Accessus\Repository\UrlRepository;

/**
 * The M1-21 feedback loop: someone looking at an issue on the page reports it
 * as a false positive, with an optional note; the report keeps a copy of the
 * issue so triage still has it after rescans. The triage report puts the
 * false-positive rate per rule next to the site's setup, for the weekly
 * triage across the dogfooding sites. Everything stays in the site's own
 * database until someone downloads the report.
 */
final class Reports {

	/** Longest note, in characters. */
	public const MAX_NOTE = 1000;

	/** Reports listed in the triage report. */
	public const LATEST = 200;

	/**
	 * Reports.
	 *
	 * @var FalsePositiveRepository
	 */
	private $reports;

	/**
	 * Issues.
	 *
	 * @var IssueRepository
	 */
	private $issues;

	/**
	 * URLs.
	 *
	 * @var UrlRepository
	 */
	private $urls;

	/**
	 * Returns the site's setup: theme, plugins and versions.
	 *
	 * @var callable(): array<string, mixed>
	 */
	private $setup;

	/**
	 * Constructor.
	 *
	 * @param FalsePositiveRepository $reports Reports.
	 * @param IssueRepository         $issues  Issues.
	 * @param UrlRepository           $urls    URLs.
	 * @param callable                $setup   Returns the site's setup (Scan\TemplateSignature::parts()).
	 */
	public function __construct( FalsePositiveRepository $reports, IssueRepository $issues, UrlRepository $urls, callable $setup ) {
		$this->reports = $reports;
		$this->issues  = $issues;
		$this->urls    = $urls;
		$this->setup   = $setup;
	}

	/**
	 * Report an issue as a false positive.
	 *
	 * @param int    $issue_id Issue ID.
	 * @param string $note     Plain-text note.
	 * @param int    $user_id  Who.
	 * @return array<string, mixed>|\WP_Error The stored report, or why not.
	 */
	public function report( int $issue_id, string $note, int $user_id ) {
		$issue = $this->issues->find( $issue_id );
		if ( null === $issue ) {
			return new \WP_Error( 'accessus_rest_not_found', __( 'Not found.', 'accessus' ), array( 'status' => 404 ) );
		}
		if ( mb_strlen( $note ) > self::MAX_NOTE ) {
			return new \WP_Error(
				'accessus_rest_note_too_long',
				/* translators: %d: maximum number of characters. */
				sprintf( __( 'Notes can be at most %d characters.', 'accessus' ), self::MAX_NOTE ),
				array( 'status' => 400 )
			);
		}
		$url = (array) $this->urls->find( (int) $issue['url_id'] );
		// Reports are listed to every report viewer, and a draft's snippets are
		// unpublished content (M1-24).
		if ( ! empty( $url['is_preview'] ) ) {
			return new \WP_Error(
				'accessus_rest_preview_report',
				__( 'Issues on draft previews can’t be reported. Publish the post, scan it, and report the issue on the published page.', 'accessus' ),
				array( 'status' => 400 )
			);
		}
		$id = $this->reports->insert(
			array(
				'issue_id'       => $issue_id,
				'url_id'         => (int) $issue['url_id'],
				'rule_id'        => (string) $issue['rule_id'],
				'fingerprint'    => (string) $issue['fingerprint'],
				'viewport'       => (string) $issue['viewport'],
				'page_url'       => (string) ( $url['url'] ?? '' ),
				'selector'       => (string) $issue['selector'],
				'snippet'        => (string) $issue['snippet'],
				'note'           => $note,
				'user_id'        => $user_id,
				'plugin_version' => ACCESSUS_VERSION,
				'created_at'     => gmdate( 'Y-m-d H:i:s' ),
			)
		);
		if ( $id <= 0 ) {
			return new \WP_Error( 'accessus_rest_report_failed', __( 'The report could not be saved.', 'accessus' ), array( 'status' => 500 ) );
		}
		return (array) $this->reports->find( $id );
	}

	/**
	 * The false-positive rate per rule, most flagged first.
	 *
	 * @return array<int, array{rule_id: string, issues: int, pages: int, reported: int, dismissed: int, flagged: int, rate: float}>
	 */
	public function rates(): array {
		return array_map(
			static function ( array $row ): array {
				$row['rate'] = $row['issues'] > 0 ? round( $row['flagged'] / $row['issues'], 4 ) : 0.0;
				return $row;
			},
			$this->reports->rule_rates()
		);
	}

	/**
	 * The triage report: when, which site setup, the rates, and the latest
	 * reports.
	 *
	 * @return array<string, mixed>
	 */
	public function triage(): array {
		global $wp_version;

		$rates = $this->rates();
		return array(
			'generated_at'   => gmdate( 'c' ),
			'site'           => home_url( '/' ),
			'plugin_version' => ACCESSUS_VERSION,
			'wordpress'      => (string) $wp_version,
			'php'            => PHP_VERSION,
			'multilingual'   => array(
				'wpml'     => defined( 'ICL_SITEPRESS_VERSION' ),
				'polylang' => defined( 'POLYLANG_VERSION' ),
			),
			'setup'          => call_user_func( $this->setup ),
			'totals'         => array(
				'issues'  => array_sum( array_column( $rates, 'issues' ) ),
				'flagged' => array_sum( array_column( $rates, 'flagged' ) ),
				'reports' => $this->reports->count(),
			),
			'rules'          => $rates,
			'reports'        => array_map(
				static function ( array $row ): array {
					return array(
						'id'         => (int) $row['id'],
						'issue_id'   => (int) $row['issue_id'],
						'rule_id'    => (string) $row['rule_id'],
						'page_url'   => (string) $row['page_url'],
						'viewport'   => (string) $row['viewport'],
						'selector'   => (string) $row['selector'],
						'snippet'    => (string) $row['snippet'],
						'note'       => (string) $row['note'],
						'created_at' => (string) $row['created_at'],
					);
				},
				$this->reports->latest( self::LATEST )
			),
		);
	}
}
