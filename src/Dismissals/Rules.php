<?php
/**
 * How dismissals apply to a scan's issues.
 *
 * @package Accessus
 */

namespace Accessus\Dismissals;

/**
 * What a page scan does to dismissed issues (M1-17). Pure: it takes the
 * active dismissals that may apply to the page and the issues found, and
 * returns what to write.
 *
 * - **Covered:** an issue whose fingerprint has a dismissal (for this page, or
 *   site-wide) stays or becomes dismissed. A page dismissal wins over a
 *   site-wide one. Fingerprints ignore volatile markup (fingerprinting.md),
 *   so re-renders with new nonces or IDs keep it dismissed.
 * - **Remediated, pending rescan:** if a scan after the dismissal still finds
 *   the issue, the fix didn't work: the issue reopens as
 *   still_found_after_fix. A page dismissal ends; a site-wide one stays for
 *   the pages not scanned yet.
 * - **Changed since dismissed:** an issue no dismissal covers, found where a
 *   dismissed one was (same location: rule, landmark, selector) while the
 *   dismissed one is gone from the page, stays open as
 *   changed_since_dismissed. The dismissal stays, in case the old markup
 *   comes back. Of several dismissed there, the newest.
 */
final class Rules {

	public const REASONS = array( 'confirmed_accessible', 'false_positive', 'not_applicable', 'remediated_pending' );

	/** Reason whose dismissal ends when a later scan still finds the issue. */
	public const REMEDIATED = 'remediated_pending';

	/** Issue states and reopen reasons written by apply(). */
	public const DISMISSED   = 'dismissed';
	public const STILL_FOUND = 'still_found_after_fix';
	public const CHANGED     = 'changed_since_dismissed';
	public const REOPENED    = 'reopened';

	/**
	 * What to write for one page scan.
	 *
	 * @param array<int, array<string, mixed>> $dismissals Active dismissals that may apply: id, scope, fingerprint, location_hash, snippet_hash, reason, created_at.
	 * @param array<int, array<string, mixed>> $issues     Issues found: fingerprint, location_hash, snippet_hash.
	 * @param string                           $now        UTC "Y-m-d H:i:s" of the scan.
	 * @return array{marks: array<int, array{0: string, 1: int, 2: string[]}>, close: array<int, string>}
	 *         marks: [what (DISMISSED, STILL_FOUND or CHANGED), dismissal ID, fingerprints]; close: dismissal ID => reason.
	 */
	public static function apply( array $dismissals, array $issues, string $now ): array {
		$by_fingerprint = array();
		$by_location    = array();
		foreach ( $dismissals as $dismissal ) {
			$fingerprint = (string) $dismissal['fingerprint'];
			// Page dismissals first, so they win over site-wide ones.
			if ( ! isset( $by_fingerprint[ $fingerprint ] ) || 'page' === $dismissal['scope'] ) {
				$by_fingerprint[ $fingerprint ] = $dismissal;
			}
			$location = (string) ( $dismissal['location_hash'] ?? '' );
			if ( '' !== $location ) {
				$by_location[ $location ][] = $dismissal;
			}
		}

		// Newest first: the latest dismissal at a location is the one about the
		// markup that was there last.
		foreach ( $by_location as &$at_location ) {
			usort(
				$at_location,
				static fn( array $a, array $b ): int => array( (string) $b['created_at'], (int) $b['id'] ) <=> array( (string) $a['created_at'], (int) $a['id'] )
			);
		}
		unset( $at_location );

		$present = array();
		foreach ( $issues as $issue ) {
			$present[ (string) $issue['fingerprint'] ] = true;
		}

		$marks = array();
		$close = array();
		foreach ( $issues as $issue ) {
			$fingerprint = (string) $issue['fingerprint'];
			$dismissal   = $by_fingerprint[ $fingerprint ] ?? null;
			if ( null !== $dismissal ) {
				$found_again                               = self::REMEDIATED === $dismissal['reason'] && (string) $dismissal['created_at'] < $now;
				$what                                      = $found_again ? self::STILL_FOUND : self::DISMISSED;
				$marks[ $what . ':' . $dismissal['id'] ][] = $fingerprint;
				if ( $found_again && 'page' === $dismissal['scope'] ) {
					$close[ (int) $dismissal['id'] ] = self::STILL_FOUND;
				}
				continue;
			}

			foreach ( $by_location[ (string) ( $issue['location_hash'] ?? '' ) ] ?? array() as $moved ) {
				if ( ! isset( $present[ (string) $moved['fingerprint'] ] ) && ( $issue['snippet_hash'] ?? '' ) !== $moved['snippet_hash'] ) {
					$marks[ self::CHANGED . ':' . $moved['id'] ][] = $fingerprint;
					break;
				}
			}
		}

		$out = array();
		foreach ( $marks as $key => $fingerprints ) {
			list( $what, $id ) = explode( ':', $key );
			$out[]             = array( $what, (int) $id, $fingerprints );
		}
		return array(
			'marks' => $out,
			'close' => $close,
		);
	}
}
