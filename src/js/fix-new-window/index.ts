/**
 * The new tab fix's script, loaded only when the fix is on.
 */

/**
 * Internal dependencies
 */
import { fixNewWindows } from './fix';
import type { NewWindowConfig } from './fix';

const config = ( window as Window & { accessusNewWindow?: NewWindowConfig } )
	.accessusNewWindow;
if ( config ) {
	fixNewWindows( document, config );
	new MutationObserver( () => fixNewWindows( document, config ) ).observe(
		document.body,
		{ childList: true, subtree: true }
	);
}
