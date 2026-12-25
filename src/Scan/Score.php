<?php
/**
 * Passed-checks score.
 *
 * @package Accessus
 */

namespace Accessus\Scan;

use Accessus\Rules\RuleRegistry;

/**
 * The passed-checks score of one URL and viewport: rules that applied and
 * passed, divided by rules that applied.
 *
 * - Only violation rules count. Needs-review rules can't fail, so counting them
 *   would only raise the score; their issues are shown as "needs review".
 * - A rule fails when it has an open violation. axe-core "incomplete" results
 *   (stored as needs-review) and dismissed issues don't fail a rule.
 * - A rule with an open violation counts as applicable even if the scan's list
 *   missed it, so the score never exceeds what the issues show.
 */
final class Score {

	/**
	 * Compute the score.
	 *
	 * @param string[]                            $applicable Rules that applied in the last scan.
	 * @param string[]                            $failed     Rules with an open violation.
	 * @param array<string, array<string, mixed>> $rules      Registry, keyed by rule ID; defaults to RuleRegistry::all().
	 * @return array{applicable: int, passed: int, failed: string[], score: int|null}
	 */
	public static function compute( array $applicable, array $failed, ?array $rules = null ): array {
		$rules  = $rules ?? RuleRegistry::all();
		$counts = static function ( string $id ) use ( $rules ): bool {
			return 'violation' === ( $rules[ $id ]['type'] ?? null );
		};

		$failed = array_values( array_unique( array_filter( array_map( 'strval', $failed ), $counts ) ) );
		sort( $failed );
		$checks = array_unique( array_merge( array_filter( array_map( 'strval', $applicable ), $counts ), $failed ) );
		$total  = count( $checks );
		$passed = $total - count( $failed );

		return array(
			'applicable' => $total,
			'passed'     => $passed,
			'failed'     => $failed,
			'score'      => $total > 0 ? (int) floor( 100 * $passed / $total ) : null,
		);
	}
}
