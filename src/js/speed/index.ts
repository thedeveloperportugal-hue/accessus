/**
 * Accessus > Scan > Page speed (Admin\SpeedScreen).
 */

/**
 * Internal dependencies
 */
import { createRestClient } from '../scanner/rest';
import registerEntry from '../shared/register-entry';
import { restSpeedApi } from './api';
import { initSpeed } from './screen';
import './screen.scss';

/** Printed by PHP as window.accessusSpeed (Admin\SpeedScreen::config()). */
export interface SpeedConfig {
	restUrl: string;
	nonce: string;
	timeoutMs: number;
	home: string;
	anyPage: boolean;
	pagespeedUrl: string;
}

/**
 * Start the screen when its config and markup are on the page.
 *
 * @param win Window.
 * @return Whether it started.
 */
export function bootSpeed( win: Window ): boolean {
	const config = ( win as Window & { accessusSpeed?: SpeedConfig } )
		.accessusSpeed;
	if ( ! config ) {
		return false;
	}
	return (
		null !==
		initSpeed( win.document, {
			api: restSpeedApi(
				createRestClient( config.restUrl, config.nonce )
			),
			timeoutMs: config.timeoutMs,
			pagespeedUrl: config.pagespeedUrl,
		} )
	);
}

registerEntry( 'speed' );
bootSpeed( window );
