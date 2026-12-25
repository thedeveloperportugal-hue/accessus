/**
 * Accessus > Settings (M2-21).
 */

/**
 * Internal dependencies
 */
import { createRestClient } from '../scanner/rest';
import registerEntry from '../shared/register-entry';
import { restSettingsApi } from './api';
import { initSettings } from './screen';
import './screen.scss';

/** Printed by PHP as window.accessusSettings (Admin\SettingsScreen::config()). */
export interface SettingsConfig {
	restUrl: string;
	nonce: string;
	canTrustHosts: boolean;
}

/**
 * Start the screen when its config and markup are on the page.
 *
 * @param win Window.
 * @return Whether it started.
 */
export function bootSettings( win: Window ): boolean {
	const config = ( win as Window & { accessusSettings?: SettingsConfig } )
		.accessusSettings;
	if ( ! config ) {
		return false;
	}
	return (
		null !==
		initSettings( win.document, {
			api: restSettingsApi(
				createRestClient( config.restUrl, config.nonce )
			),
			canTrustHosts: config.canTrustHosts,
			confirm: ( message ) => win.confirm( message ),
		} )
	);
}

registerEntry( 'settings' );
bootSettings( window );
