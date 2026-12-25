/**
 * The Classic editor's box (M2-05): the block editor's results panel, and a
 * scan after each save. Saving reloads the page, so the server says when one
 * is due (Editor\ClassicMetabox).
 */

/**
 * WordPress dependencies
 */
import {
	createElement,
	createRoot,
	useSyncExternalStore,
} from '@wordpress/element';

/**
 * Internal dependencies
 */
import { createScanController } from '../editor/controller';
import type { ScanController } from '../editor/controller';
import { ScanPanel } from '../editor/panel';
import { desktopScan, loadStoredResults } from '../editor/results';
import { targetFor } from '../editor/target';
import type { SavedPost } from '../editor/target';
import type { ScannerConfig } from '../scanner/deps';
import { createRestClient } from '../scanner/rest';
import registerEntry from '../shared/register-entry';
import '../editor/sidebar.scss';

/** Printed by PHP as window.accessusClassic (Editor\ClassicMetabox). */
export type ClassicConfig = ScannerConfig & {
	post: SavedPost;
	/** The post was just saved: scan it. */
	pendingScan: boolean;
};

/** Element the panel is built in (Editor\ClassicMetabox::render()). */
export const ROOT_ID = 'accessus-classic-app';

/**
 * The panel, following the controller.
 *
 * @param props            Props.
 * @param props.controller Scan controller.
 * @return Element.
 */
function ClassicPanel( { controller }: { controller: ScanController } ) {
	const state = useSyncExternalStore(
		controller.subscribe,
		controller.getState
	);
	return createElement( ScanPanel, { state, onScan: controller.scan } );
}

/**
 * Start the box when its config and markup are on the page.
 *
 * @param win Window.
 * @return The controller, or null without them.
 */
export function bootClassic( win: Window ): ScanController | null {
	const config = ( win as Window & { accessusClassic?: ClassicConfig } )
		.accessusClassic;
	const root = win.document.getElementById( ROOT_ID );
	if ( ! config || ! root ) {
		return null;
	}
	const rest = createRestClient( config.restUrl, config.nonce );
	const controller = createScanController(
		desktopScan( config, rest ),
		() => targetFor( config.post ),
		( url, signal ) => loadStoredResults( rest, url, signal )
	);
	createRoot( root ).render( createElement( ClassicPanel, { controller } ) );
	if ( config.pendingScan ) {
		controller.scan();
	} else {
		controller.load();
	}
	return controller;
}

registerEntry( 'classic' );
bootClassic( window );
