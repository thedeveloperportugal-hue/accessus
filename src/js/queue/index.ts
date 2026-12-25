/**
 * Full-site browser scan: the queue runner (M1-13) and the Scan site screen
 * (M1-14).
 */

/**
 * Internal dependencies
 */
import type { ScannerConfig } from '../scanner/deps';
import { detectIsolation } from '../scanner/isolation';
import { createRestClient } from '../scanner/rest';
import registerEntry from '../shared/register-entry';
import { frameSurface, restQueueApi } from './api';
import { initScreen } from './screen';
import './screen.scss';

/** Printed by PHP as window.accessusQueue (Admin\ScanScreen::config()). */
export interface QueueConfig extends ScannerConfig {
	concurrency: number;
	throttleMs: number;
	lease: number;
	/** Hosts scans blocked scripts from, for those who can allow them. */
	blockedHosts: number;
	settingsUrl: string;
	/** Whether scans run the reflow pass (M2-02). */
	reflow: boolean;
}

/**
 * Start the screen when its config and markup are on the page.
 *
 * @param win Window.
 * @return Whether it started.
 */
export function bootQueue( win: Window ): boolean {
	const config = ( win as Window & { accessusQueue?: QueueConfig } )
		.accessusQueue;
	if ( ! config ) {
		return false;
	}
	const isolation = detectIsolation( win );
	return (
		null !==
		initScreen( win.document, {
			api: restQueueApi(
				createRestClient( config.restUrl, config.nonce ),
				() => isolation
			),
			surface: frameSurface( config.engineUrl, config.timeoutMs ),
			runner: {
				concurrency: config.concurrency,
				lease: config.lease,
				page: {
					settleMs: 1500,
					idleMs: 500,
					timeoutMs: config.timeoutMs,
					reflow: config.reflow,
				},
			},
			engineUrl: config.engineUrl,
			timeoutMs: config.timeoutMs,
			throttleMs: config.throttleMs,
			blockedHosts: config.blockedHosts,
			settingsUrl: config.settingsUrl,
		} )
	);
}

registerEntry( 'queue' );
bootQueue( window );
