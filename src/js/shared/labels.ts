/**
 * Labels for issue fields, shared by the admin screens and the editor.
 */

/**
 * WordPress dependencies
 */
import { __ } from '@wordpress/i18n';

/**
 * Severity label.
 *
 * @param severity 1 critical, 2 high, 3 medium, 4 low.
 * @return Label.
 */
export function severityLabel( severity: number ): string {
	switch ( severity ) {
		case 1:
			return __( 'Critical', 'accessus' );
		case 2:
			return __( 'High', 'accessus' );
		case 3:
			return __( 'Medium', 'accessus' );
		default:
			return __( 'Low', 'accessus' );
	}
}

/**
 * Confidence label.
 *
 * @param confidence definite, likely or manual.
 * @return Label.
 */
export function confidenceLabel( confidence: string ): string {
	switch ( confidence ) {
		case 'definite':
			return __( 'Definite', 'accessus' );
		case 'likely':
			return __( 'Likely', 'accessus' );
		default:
			return __( 'Needs a person', 'accessus' );
	}
}

/**
 * Issue type label.
 *
 * @param type violation or needs-review.
 * @return Label.
 */
export function typeLabel( type: string ): string {
	return 'needs-review' === type
		? __( 'Needs review', 'accessus' )
		: __( 'Violation', 'accessus' );
}

/**
 * Why an open issue reopened (Dismissals\Rules), or ''.
 *
 * @param reason Reopen reason.
 * @return Label.
 */
export function reopenLabel( reason: string ): string {
	switch ( reason ) {
		case 'changed_since_dismissed':
			return __( 'Changed since dismissed', 'accessus' );
		case 'still_found_after_fix':
			return __( 'Still found after fix', 'accessus' );
		case 'reopened':
			return __( 'Reopened', 'accessus' );
		default:
			return '';
	}
}
