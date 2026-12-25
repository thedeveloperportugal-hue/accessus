/**
 * Accessus > EAA Center (R10): the scoping wizard (M3-02) and the
 * statement editor (M3-05).
 */

/**
 * Internal dependencies
 */
import { createRestClient } from '../scanner/rest';
import registerEntry from '../shared/register-entry';
import { restEaaApi } from './api';
import { initEaa } from './screen';
import './screen.scss';

/** Printed by PHP as window.accessusEaa (Admin\EaaScreen::config()). */
export interface EaaConfig {
	restUrl: string;
	nonce: string;
	/** The statement's language to open (from ?lang=). */
	lang: string;
}

/**
 * Start the screen when its config and markup are on the page.
 *
 * @param win Window.
 * @return Whether it started.
 */
export function bootEaa( win: Window ): boolean {
	const config = ( win as Window & { accessusEaa?: EaaConfig } ).accessusEaa;
	if ( ! config ) {
		return false;
	}
	return (
		null !==
		initEaa( win.document, {
			api: restEaaApi( createRestClient( config.restUrl, config.nonce ) ),
			confirm: ( message ) => win.confirm( message ),
			lang: config.lang,
		} )
	);
}

registerEntry( 'eaa' );
bootEaa( window );
