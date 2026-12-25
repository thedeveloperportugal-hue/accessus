/**
 * One page speed check: load the page as a logged-out visitor in a frame the
 * browser draws (a small preview in the corner, hidden from assistive
 * technology), let it settle, measure it, ask for the cache headers of the
 * site's files, and save the result.
 */

/**
 * WordPress dependencies
 */
import { __ } from '@wordpress/i18n';

/**
 * Internal dependencies
 */
import { abortError } from '../scanner/abort';
import { frameSize, openScanFrame } from '../scanner/frame';
import type { SpeedApi } from './api';
import { audits, metrics } from './audits';
import type { Snapshot } from './audits';
import { cacheCandidates, cacheHeaders } from './cache';
import { observe, settle, snapshot } from './collect';
import type { Check } from './constants';

/** How much of the page the preview shows. */
export const PREVIEW_SCALE = 0.25;

/** The steps, for the screen to say where it is. */
export type Step = 'loading' | 'measuring' | 'caching' | 'saving';

export class SpeedError extends Error {
	readonly code: 'hidden' | 'failed';

	constructor( code: 'hidden' | 'failed', message: string ) {
		super( message );
		this.name = 'SpeedError';
		this.code = code;
	}
}

export interface RunDeps {
	api: SpeedApi;
	doc: Document;
	timeoutMs: number;
	onStep?: ( step: Step ) => void;
	signal?: AbortSignal;
	/** For tests: measuring and the headers. */
	measure?: (
		win: Window,
		url: string,
		signal?: AbortSignal
	) => Promise< Snapshot >;
	cache?: typeof cacheHeaders;
}

/**
 * Measure a loaded page.
 *
 * @param win    Window of the page.
 * @param url    The page.
 * @param signal Cancels.
 * @return Snapshot.
 */
async function measureFrame(
	win: Window,
	url: string,
	signal?: AbortSignal
): Promise< Snapshot > {
	const watch = observe( win );
	try {
		await settle( win, watch.entries, {}, signal );
	} finally {
		watch.stop();
	}
	return snapshot( win, url, watch.entries );
}

/**
 * The preview the page loads in, fixed in the corner of the screen.
 *
 * @param doc Admin document.
 * @return The box.
 */
function preview( doc: Document ): HTMLElement {
	const { width, height } = frameSize( 'desktop' );
	const box = doc.createElement( 'div' );
	box.className = 'accessus-speed-preview';
	box.setAttribute( 'aria-hidden', 'true' );
	box.setAttribute( 'inert', '' );
	box.style.width = `${ width * PREVIEW_SCALE }px`;
	box.style.height = `${ height * PREVIEW_SCALE }px`;
	const caption = doc.createElement( 'p' );
	caption.className = 'accessus-speed-preview-caption';
	caption.textContent = __( 'Measuring this page…', 'accessus' );
	box.appendChild( caption );
	doc.body.appendChild( box );
	return box;
}

/**
 * Check a page.
 *
 * @param url  The page.
 * @param deps API, document and options.
 * @return The saved check.
 */
export async function checkPage(
	url: string,
	deps: RunDeps
): Promise< Check > {
	const { api, doc, signal } = deps;
	const step = ( name: Step ) => deps.onStep?.( name );
	const hidden = () =>
		new SpeedError(
			'hidden',
			__(
				'The check stopped because this tab was in the background, where the browser doesn’t draw pages. Keep the tab in front while it runs, then check again.',
				'accessus'
			)
		);
	if ( doc.visibilityState === 'hidden' ) {
		throw hidden();
	}
	let wentHidden = false;
	const onVisibility = () => {
		wentHidden = wentHidden || doc.visibilityState === 'hidden';
	};
	doc.addEventListener( 'visibilitychange', onVisibility );

	step( 'loading' );
	const scanUrl = await api.scanUrl( url, signal );
	const box = preview( doc );
	let snap: Snapshot;
	try {
		const frame = await openScanFrame(
			scanUrl,
			'desktop',
			deps.timeoutMs,
			box,
			signal,
			{
				position: 'absolute',
				left: '0',
				top: '0',
				transform: `scale(${ PREVIEW_SCALE })`,
				transformOrigin: '0 0',
			}
		);
		try {
			step( 'measuring' );
			snap = await ( deps.measure ?? measureFrame )(
				frame.win,
				url,
				signal
			);
		} finally {
			frame.remove();
		}
	} finally {
		box.remove();
		doc.removeEventListener( 'visibilitychange', onVisibility );
	}
	if ( wentHidden ) {
		throw hidden();
	}
	if ( signal?.aborted ) {
		throw abortError( signal );
	}

	step( 'caching' );
	snap.cache = await ( deps.cache ?? cacheHeaders )(
		cacheCandidates( snap.resources ),
		undefined,
		signal
	);

	step( 'saving' );
	return api.save( url, metrics( snap ), audits( snap ), signal );
}
