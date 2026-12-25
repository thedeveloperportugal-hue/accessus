/**
 * Accessus > Dashboard (M2-14).
 */

/**
 * Internal dependencies
 */
import { createRestClient } from '../scanner/rest';
import registerEntry from '../shared/register-entry';
import { restDashboardApi } from './api';
import { initDashboard } from './screen';
import './screen.scss';

/** Printed by PHP as window.accessusDashboard (Admin\DashboardScreen::config()). */
export interface DashboardConfig {
	restUrl: string;
	nonce: string;
	issuesUrl: string;
	scanUrl: string;
	canScan: boolean;
}

/**
 * Start the screen when its config and markup are on the page.
 *
 * @param win Window.
 * @return Whether it started.
 */
export function bootDashboard( win: Window ): boolean {
	const config = ( win as Window & { accessusDashboard?: DashboardConfig } )
		.accessusDashboard;
	if ( ! config ) {
		return false;
	}
	return (
		null !==
		initDashboard( win.document, {
			api: restDashboardApi(
				createRestClient( config.restUrl, config.nonce )
			),
			issuesUrl: config.issuesUrl,
			scanUrl: config.scanUrl,
			canScan: config.canScan,
		} )
	);
}

registerEntry( 'dashboard' );
bootDashboard( window );
