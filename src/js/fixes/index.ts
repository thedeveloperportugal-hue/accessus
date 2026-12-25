/**
 * Accessus > Fixes (M2-18).
 */

/**
 * Internal dependencies
 */
import { createRestClient } from '../scanner/rest';
import registerEntry from '../shared/register-entry';
import { restFixesApi } from './api';
import { initFixes } from './screen';
import './screen.scss';

/** Printed by PHP as window.accessusFixes (Admin\FixesScreen::config()). */
export interface FixesConfig {
	restUrl: string;
	nonce: string;
}

/**
 * Start the screen when its config and markup are on the page.
 *
 * @param win Window.
 * @return Whether it started.
 */
export function bootFixes( win: Window ): boolean {
	const config = ( win as Window & { accessusFixes?: FixesConfig } )
		.accessusFixes;
	if ( ! config ) {
		return false;
	}
	return (
		null !==
		initFixes( win.document, {
			api: restFixesApi(
				createRestClient( config.restUrl, config.nonce )
			),
		} )
	);
}

registerEntry( 'fixes' );
bootFixes( window );
