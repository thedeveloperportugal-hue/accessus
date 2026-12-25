/**
 * The skip link fix's script, loaded only when the fix is on.
 */

/**
 * Internal dependencies
 */
import { addSkipLink } from './fix';
import type { SkipLinkConfig } from './fix';

const config = ( window as Window & { accessusSkipLink?: SkipLinkConfig } )
	.accessusSkipLink;
if ( config ) {
	addSkipLink( document, config );
}
