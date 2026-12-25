/**
 * "Scan a URL" developer screen (Tools menu, behind ACCESSUS_DEV_TOOLS).
 * Proves the scan pipeline end to end; replaced by the real scanner UI in M1.
 */

/**
 * WordPress dependencies
 */
import { __, _n, sprintf } from '@wordpress/i18n';

/**
 * Internal dependencies
 */
import type { Viewport } from '../../engine/types';
import { browserDeps } from '../../scanner/deps';
import type { ScannerConfig } from '../../scanner/deps';
import { createRestClient } from '../../scanner/rest';
import { scanUrl } from '../../scanner/scan';
import type { ScanDeps } from '../../scanner/scan';
import { IDS, VIEWPORT_FIELD } from './constants';
import { renderError, renderOutcome } from './table';

/** Printed by PHP as window.accessusHarness. */
export type HarnessConfig = ScannerConfig;

/**
 * Wire up the form.
 *
 * @param doc  Document containing the screen.
 * @param deps Collaborators.
 * @return Whether the screen was found.
 */
export function initHarness( doc: Document, deps: ScanDeps ): boolean {
	const form = doc.getElementById( IDS.form );
	const input = doc.getElementById( IDS.url );
	const submit = doc.getElementById( IDS.submit );
	const status = doc.getElementById( IDS.status );
	const results = doc.getElementById( IDS.results );
	if (
		! ( form instanceof HTMLFormElement ) ||
		! ( input instanceof HTMLInputElement ) ||
		! submit ||
		! status ||
		! results
	) {
		return false;
	}

	let busy = false;
	const setStatus = ( message: string ) => {
		status.textContent = message;
	};

	form.addEventListener( 'submit', async ( event ) => {
		event.preventDefault();
		if ( busy ) {
			return;
		}
		if ( ! form.reportValidity() ) {
			return;
		}

		const checked = form.querySelector< HTMLInputElement >(
			`input[name="${ VIEWPORT_FIELD }"]:checked`
		);
		const viewport: Viewport =
			checked?.value === 'mobile' ? 'mobile' : 'desktop';

		busy = true;
		submit.setAttribute( 'aria-disabled', 'true' );
		results.replaceChildren();

		try {
			const outcome = await scanUrl( input.value.trim(), viewport, {
				...deps,
				onStatus: setStatus,
			} );
			const heading = renderOutcome( results, outcome );
			setStatus(
				sprintf(
					/* translators: %d: number of issues. */
					_n(
						'Scan complete: %d issue found.',
						'Scan complete: %d issues found.',
						outcome.found,
						'accessus'
					),
					outcome.found
				)
			);
			heading.focus();
		} catch ( error ) {
			const message =
				error instanceof Error && error.message
					? error.message
					: __( 'The scan failed.', 'accessus' );
			renderError( results, message );
			setStatus(
				sprintf(
					/* translators: %s: error message. */
					__( 'Scan failed: %s', 'accessus' ),
					message
				)
			);
		} finally {
			busy = false;
			submit.removeAttribute( 'aria-disabled' );
		}
	} );

	return true;
}

/**
 * Start the screen when its config and form are on the page.
 *
 * @param win Window.
 * @return Whether the screen was started.
 */
export function bootHarness( win: Window ): boolean {
	const config = ( win as Window & { accessusHarness?: HarnessConfig } )
		.accessusHarness;
	if ( ! config ) {
		return false;
	}
	return initHarness(
		win.document,
		browserDeps( config, createRestClient( config.restUrl, config.nonce ) )
	);
}
