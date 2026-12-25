/**
 * Block editor: scan on save (M1-07) and the sidebar (M1-08).
 *
 * When the editor opens, the last stored results for the post are shown. After
 * each completed save (not autosaves) the published post is scanned as a
 * logged-out visitor in a hidden frame. Saving is never blocked or delayed,
 * and a new save cancels the scan in progress.
 */

/**
 * WordPress dependencies
 */
import { dispatch, select, subscribe } from '@wordpress/data';
import { store as editorStore } from '@wordpress/editor';
import { createElement } from '@wordpress/element';
import { __ } from '@wordpress/i18n';
import { registerPlugin } from '@wordpress/plugins';

/**
 * Internal dependencies
 */
import type { ScannerConfig } from '../scanner/deps';
import { createRestClient } from '../scanner/rest';
import registerEntry from '../shared/register-entry';
import { createScanController } from './controller';
import type { ScanController } from './controller';
import { desktopScan, loadStoredResults } from './results';
import { watchSaves } from './save-watcher';
import type { SaveState } from './save-watcher';
import { Sidebar } from './sidebar';
import { AltTextWarning } from './alt-warning';
import { targetFor } from './target';
import './sidebar.scss';

/** Printed by PHP as window.accessusEditor (Editor\EditorScan). */
export type EditorConfig = ScannerConfig & {
	/** Whether to warn about images without alt text before publishing (M2-19). */
	altTextWarning?: boolean;
};

/** Snackbar shown when a scan fails, replaced by the next one. */
export const ERROR_NOTICE_ID = 'accessus-scan-error';

/**
 * Save state from the editor stores.
 *
 * @return State.
 */
function readSaveState(): SaveState {
	const editor = select( editorStore );
	// Meta boxes are an edit-post feature; the store may not exist.
	const editPost = select( 'core/edit-post' ) as
		{ isSavingMetaBoxes?: () => boolean } | undefined;
	return {
		saving: editor.isSavingPost(),
		autosaving: editor.isAutosavingPost(),
		succeeded: editor.didPostSaveRequestSucceed(),
		savingMetaBoxes: !! editPost?.isSavingMetaBoxes?.(),
	};
}

/**
 * Call back once the editor has loaded the post (the editor script can run
 * before the post is set up).
 *
 * @param callback Called once.
 */
function whenPostReady( callback: () => void ): void {
	const ready = () => !! select( editorStore ).getCurrentPostId();
	if ( ready() ) {
		callback();
		return;
	}
	const unsubscribe = subscribe( () => {
		if ( ready() ) {
			unsubscribe();
			callback();
		}
	} );
}

/**
 * Mirror failures as a snackbar, so they're seen with the sidebar closed.
 *
 * @param controller Scan controller.
 */
function showErrorsAsNotices( controller: ScanController ): void {
	const notices = dispatch( 'core/notices' ) as {
		createNotice: ( ...args: unknown[] ) => void;
		removeNotice: ( id: string ) => void;
	};
	let previous = controller.getState().status;
	controller.subscribe( () => {
		const state = controller.getState();
		if ( state.status === 'error' && previous !== 'error' ) {
			notices.createNotice(
				'error',
				__( 'The accessibility scan failed.', 'accessus' ),
				{
					id: ERROR_NOTICE_ID,
					type: 'snackbar',
					actions: [
						{
							label: __( 'Retry', 'accessus' ),
							onClick: controller.scan,
						},
					],
				}
			);
		} else if ( state.status !== 'error' && previous === 'error' ) {
			notices.removeNotice( ERROR_NOTICE_ID );
		}
		previous = state.status;
	} );
}

/**
 * Start scanning on save and register the sidebar.
 *
 * @param win Window.
 * @return The controller, or null without config (the user can't run scans).
 */
export function bootEditor( win: Window ): ScanController | null {
	const config = ( win as Window & { accessusEditor?: EditorConfig } )
		.accessusEditor;
	if ( ! config ) {
		return null;
	}

	const rest = createRestClient( config.restUrl, config.nonce );
	const controller = createScanController(
		desktopScan( config, rest ),
		() => {
			const editor = select( editorStore );
			return targetFor( {
				status: editor.getCurrentPostAttribute( 'status' ) ?? '',
				link: editor.getCurrentPostAttribute( 'link' ) ?? '',
				password: editor.getCurrentPostAttribute( 'password' ) ?? '',
			} );
		},
		( url, signal ) => loadStoredResults( rest, url, signal )
	);

	whenPostReady( controller.load );
	watchSaves( subscribe, readSaveState, controller.scan );
	showErrorsAsNotices( controller );
	registerPlugin( 'accessus', {
		render: () => createElement( Sidebar, { controller } ),
	} );
	if ( config.altTextWarning ) {
		registerPlugin( 'accessus-alt-warning', {
			render: () => createElement( AltTextWarning ),
		} );
	}
	return controller;
}

registerEntry( 'editor' );
bootEditor( window );
