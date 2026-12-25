/**
 * The feedback form's script and styles, loaded only on pages with the form
 * (Feedback\Form).
 */

/**
 * Internal dependencies
 */
import registerEntry from '../shared/register-entry';
import { enhance } from './enhance';
import './form.scss';

registerEntry( 'feedback-form' );
if ( document.readyState === 'loading' ) {
	document.addEventListener( 'DOMContentLoaded', () =>
		enhance( document, window.location.href, document.referrer )
	);
} else {
	enhance( document, window.location.href, document.referrer );
}
