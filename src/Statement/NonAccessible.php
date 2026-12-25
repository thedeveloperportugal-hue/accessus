<?php
/**
 * What the scans say the statement should list, and its suggested status.
 *
 * @package Accessus
 */

namespace Accessus\Statement;

use Accessus\Repository\SnapshotRepository;
use Accessus\Rules\RuleRegistry;

/**
 * The statement's suggestions from the scan results (M3-04).
 *
 * - **Non-accessible content:** one item per rule with open issues that
 *   the scans confirmed: violations on pages in the inventory, each counted
 *   once per page whatever the viewport. Dismissed issues, possible issues
 *   from the background checks, and rules that need a person to decide
 *   (needs-review) are left out. Each item is keyed `rule:<id>`, so it's
 *   the same item from one scan to the next, and gone once fixed.
 * - **The wording** is the rule's plain-language summary, where it was
 *   found, and the WCAG and EN 301 549 criteria it fails, in the
 *   statement's language (Wording, M3-08).
 * - **Suggested status:** "Not compliant" while any critical issue is open
 *   (it stops some people using the content at all); otherwise "Partially
 *   compliant". Automated checks can't show full compliance, so "Fully
 *   compliant" is never suggested.
 */
final class NonAccessible {

	/** Key prefix of the items made from scan results. */
	public const KEY_PREFIX = 'rule:';

	/**
	 * Issue counts.
	 *
	 * @var SnapshotRepository
	 */
	private $issues;

	/**
	 * Constructor.
	 *
	 * @param SnapshotRepository $issues Issue counts.
	 */
	public function __construct( SnapshotRepository $issues ) {
		$this->issues = $issues;
	}

	/**
	 * The items and the suggested status.
	 *
	 * @param Wording|null $words The statement's language; English by default.
	 * @return array{items: array<int, array<string, string>>, compliance: array{suggested: string, reason: string, critical: int, high: int, scanned: int}}
	 */
	public function suggestions( ?Wording $words = null ): array {
		$words  = $words ?? Wording::for( Languages::DEFAULT, new LegalContent() );
		$counts = $this->issues->rule_counts();
		$rules  = self::open_rules( $counts );
		usort(
			$rules,
			static function ( array $a, array $b ): int {
				return array( (int) $a[1]['severity'], - (int) $a[1]['pages'], (string) $a[0]['id'] ) <=> array( (int) $b[1]['severity'], - (int) $b[1]['pages'], (string) $b[0]['id'] );
			}
		);

		$items    = array();
		$critical = 0;
		$high     = 0;
		foreach ( $rules as list( $rule, $row ) ) {
			$critical += (int) $row['critical'];
			$high     += (int) $row['high'];
			$items[]   = array(
				'key'         => self::KEY_PREFIX . $rule['id'],
				'description' => self::description( $rule, (int) $row['issues'], (int) $row['pages'], $words ),
				'criteria'    => self::criteria( $rule, $words ),
				'reason'      => 'non_compliance',
				'fix_by'      => '',
				'alternative' => '',
			);
		}
		$scanned = (int) ( $this->issues->totals( $counts )['scanned'] ?? 0 );
		return array(
			'items'      => $items,
			'compliance' => self::compliance( $critical, $high, $scanned ),
		);
	}

	/**
	 * The types of issue the statement lists, open now: each rule's ID and
	 * the severity of its worst open issue (1 critical to 4 low). What a
	 * statement was published with, to tell when it goes stale (M3-07).
	 *
	 * @return array<string, int> By rule ID.
	 */
	public function groups(): array {
		$groups = array();
		foreach ( self::open_rules( $this->issues->rule_counts() ) as list( $rule, $row ) ) {
			$groups[ (string) $rule['id'] ] = (int) $row['severity'];
		}
		ksort( $groups );
		return $groups;
	}

	/**
	 * The rules with open, confirmed violations, with their counts.
	 *
	 * @param array<int, array<string, mixed>> $counts From SnapshotRepository::rule_counts().
	 * @return array<int, array{0: array<string, mixed>, 1: array<string, mixed>}>
	 */
	private static function open_rules( array $counts ): array {
		$rules = array();
		foreach ( $counts as $row ) {
			$rule = RuleRegistry::get( (string) $row['rule_id'] );
			if ( 'open' !== $row['state'] || null === $rule || 'violation' !== ( $rule['type'] ?? '' ) ) {
				continue;
			}
			$rules[] = array( $rule, $row );
		}
		return $rules;
	}

	/**
	 * An item's wording: the rule's summary and where it was found.
	 *
	 * @param array<string, mixed> $rule   Rule.
	 * @param int                  $issues Open issues.
	 * @param int                  $pages  Pages they're on.
	 * @param Wording              $words  The statement's language.
	 * @return string
	 */
	public static function description( array $rule, int $issues, int $pages, Wording $words ): string {
		$summary = (array) ( $rule['summary'] ?? array() );
		$one     = (string) ( $summary['one'] ?? '' );
		$other   = (string) ( $summary['other'] ?? '' );
		$text    = '' === $one || '' === $other
			? $words->t( (string) $rule['title'] . '.' )
			: str_replace( '%d', $words->number( $issues ), $words->n( $one, $other, $issues ) );
		return $text . ' ' . sprintf( $words->phrase_n( 'found_on_pages', $pages ), $words->number( $pages ) );
	}

	/**
	 * The criteria a rule's issues fail.
	 *
	 * @param array<string, mixed> $rule  Rule.
	 * @param Wording              $words The statement's language.
	 * @return string
	 */
	public static function criteria( array $rule, Wording $words ): string {
		$parts = array();
		$wcag  = array_map( 'strval', (array) ( $rule['wcag'] ?? array() ) );
		$en    = array_map( 'strval', (array) ( $rule['en301549'] ?? array() ) );
		if ( $wcag ) {
			$parts[] = sprintf( $words->phrase( 'wcag_criteria' ), implode( ', ', $wcag ), (string) ( $rule['level'] ?? '' ) );
		}
		if ( $en ) {
			$parts[] = sprintf( $words->phrase( 'en301549_clauses' ), implode( ', ', $en ) );
		}
		return implode( '; ', $parts );
	}

	/**
	 * The suggested status, and why.
	 *
	 * @param int $critical Open critical issues.
	 * @param int $high     Open high issues.
	 * @param int $scanned  Pages scanned.
	 * @return array{suggested: string, reason: string, critical: int, high: int, scanned: int}
	 */
	public static function compliance( int $critical, int $high, int $scanned ): array {
		if ( 0 === $scanned ) {
			$suggested = 'partial';
			$reason    = __( 'No pages have been scanned yet, so this is only a starting point. Scan the site to base it on the results.', 'accessus' );
		} elseif ( $critical > 0 ) {
			$suggested = 'none';
			$reason    = sprintf(
				/* translators: 1: number of critical issues, 2: number of high issues. */
				__( '%1$s critical and %2$s high issues are open. Critical issues stop some people from using the content at all.', 'accessus' ),
				number_format_i18n( $critical ),
				number_format_i18n( $high )
			);
		} else {
			$suggested = 'partial';
			$reason    = sprintf(
				/* translators: %s: number of high issues. */
				__( 'No critical issues are open, and %s high ones are. Automated checks can’t show full compliance, so the site is at best partially compliant until a person has checked the rest.', 'accessus' ),
				number_format_i18n( $high )
			);
		}
		return array(
			'suggested' => $suggested,
			'reason'    => $reason,
			'critical'  => $critical,
			'high'      => $high,
			'scanned'   => $scanned,
		);
	}

	/**
	 * What "Fully compliant" claims, for the confirmation before choosing it.
	 *
	 * @return string
	 */
	public static function full_confirmation(): string {
		return __( 'Choosing “Fully compliant” says that every page meets every requirement of the standard, including those automated checks can’t test, such as keyboard use, captions and the meaning of alternative text. Choose it only after a full check by a person.', 'accessus' );
	}

	/**
	 * A draft's data with the suggestions applied:
	 *
	 * - items made from the scans are updated: an item still open keeps its
	 *   edited wording, reason, date and alternative, with its criteria
	 *   refreshed; one no longer open is removed (fixed); a new one is added;
	 * - items someone added themselves are kept;
	 * - the status is filled in only when it's empty.
	 *
	 * @param array<string, mixed> $data        Draft data.
	 * @param array<string, mixed> $suggestions From suggestions().
	 * @return array{data: array<string, mixed>, added: string[], removed: string[]}
	 */
	public static function apply( array $data, array $suggestions ): array {
		$fresh   = array_column( (array) $suggestions['items'], null, 'key' );
		$items   = array();
		$removed = array();
		$kept    = array();
		foreach ( (array) ( $data['non_accessible'] ?? array() ) as $item ) {
			$key = (string) ( $item['key'] ?? '' );
			if ( 0 !== strpos( $key, self::KEY_PREFIX ) ) {
				$items[] = $item;
			} elseif ( isset( $fresh[ $key ] ) ) {
				$items[]      = array( 'criteria' => $fresh[ $key ]['criteria'] ) + $item;
				$kept[ $key ] = true;
			} else {
				$removed[] = $key;
			}
		}
		$added = array();
		foreach ( $fresh as $key => $item ) {
			if ( ! isset( $kept[ $key ] ) ) {
				$items[] = $item;
				$added[] = (string) $key;
			}
		}
		$data['non_accessible'] = $items;
		if ( '' === (string) ( $data['compliance_status'] ?? '' ) ) {
			$data['compliance_status'] = (string) $suggestions['compliance']['suggested'];
		}
		return array(
			'data'    => $data,
			'added'   => $added,
			'removed' => $removed,
		);
	}
}
