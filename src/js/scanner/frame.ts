/**
 * Loads a page in a hidden same-origin frame and injects the scan engine into it.
 *
 * The frame is sandboxed without allow-top-navigation, allow-popups,
 * allow-modals or allow-forms, so the scanned page can't navigate the admin
 * screen away, open windows, block on alert() or submit forms.
 */

/**
 * WordPress dependencies
 */
import { __, sprintf } from '@wordpress/i18n';

/**
 * Internal dependencies
 */
import type { NormalizedResult, ScanOptions, Viewport } from '../engine/types';
import { abortError } from './abort';
import { SCAN_PARAMS } from './constants';

export type FrameErrorCode =
	'blocked' | 'timeout' | 'redirected' | 'engine_blocked' | 'engine_missing';

export class FrameError extends Error {
	readonly code: FrameErrorCode;
	/** For 'redirected': the page the frame ended up on, without scan parameters. */
	readonly finalUrl: string;

	constructor( code: FrameErrorCode, message: string, finalUrl = '' ) {
		super( message );
		this.name = 'FrameError';
		this.code = code;
		this.finalUrl = finalUrl;
	}
}

/** Frame sizes. Media queries see these widths; there is no touch or UA emulation. */
export const VIEWPORTS: Record< Viewport, { width: number; height: number } > =
	{
		desktop: { width: 1280, height: 900 },
		mobile: { width: 375, height: 812 },
	};

/** The widths a frame is set to: the scan's, and the reflow pass's (M2-02). */
export type FrameSize = Viewport | 'reflow';

const FRAME_SIZES: Record< FrameSize, { width: number; height: number } > = {
	...VIEWPORTS,
	reflow: { width: 320, height: 640 },
};

/**
 * Size of a frame.
 *
 * @param size Which.
 * @return Width and height.
 */
export const frameSize = ( size: FrameSize ) => FRAME_SIZES[ size ];

/** The spacing WCAG 1.4.12 asks pages to cope with, for the reflow pass. */
export const REFLOW_SPACING_CSS =
	'*{line-height:1.5!important;letter-spacing:.12em!important;word-spacing:.16em!important}p{margin-block-end:2em!important}';

export interface ScanFrame {
	win: Window;
	doc: Document;
	remove: () => void;
	/** The iframe, to resize it (absent for a popup). */
	element?: HTMLIFrameElement;
}

/** What the engine bundle exposes as window.accessusEngine. */
export interface EngineApi {
	scanPage: (
		doc: Document,
		options: ScanOptions
	) => Promise< { issues: NormalizedResult[]; applicable: string[] } >;
	pageFingerprint: ( doc: Document ) => string;
}

/**
 * A URL without its fragment and scan parameters, as the browser serializes it.
 *
 * @param url URL.
 * @return Normalized URL.
 */
export function withoutScanParams( url: string ): string {
	const parsed = new URL( url );
	parsed.hash = '';
	for ( const param of SCAN_PARAMS ) {
		parsed.searchParams.delete( param );
	}
	return parsed.href;
}

/**
 * The scan token in a scan URL (its a11y_scan parameter), which POST
 * /scan/results needs.
 *
 * @param scanUrl Scan URL.
 * @return Token, or an empty string.
 */
export function scanToken( scanUrl: string ): string {
	try {
		return new URL( scanUrl ).searchParams.get( SCAN_PARAMS[ 0 ] ) ?? '';
	} catch {
		return '';
	}
}

/** Most blocked origins sent per page (Scan\ScriptPolicy::MAX_BLOCKED). */
export const MAX_BLOCKED = 20;

/**
 * Origins whose scripts the scan script policy blocked on a loaded page, as
 * recorded by the page itself (Scan\ScriptPolicy::recorder()). Content those
 * scripts add wasn't there to check.
 *
 * @param win Window of the scanned page.
 * @return Origins, at most MAX_BLOCKED.
 */
export function blockedScripts( win: Window ): string[] {
	let list: unknown;
	try {
		list = ( win as Window & { accessusBlocked?: unknown } )
			.accessusBlocked;
	} catch {
		return [];
	}
	if ( ! Array.isArray( list ) ) {
		return [];
	}
	const origins = new Set< string >();
	for ( const entry of list ) {
		if ( typeof entry !== 'string' || origins.size >= MAX_BLOCKED ) {
			continue;
		}
		try {
			const { origin, protocol } = new URL( entry );
			if ( protocol === 'http:' || protocol === 'https:' ) {
				origins.add( origin );
			}
		} catch {
			// Not a URL.
		}
	}
	return [ ...origins ];
}

/**
 * Load a scan URL in a hidden frame.
 *
 * Rejects with a FrameError when the frame can't be read (framing blocked by
 * X-Frame-Options or CSP frame-ancestors, or a cross-origin redirect), when the
 * page redirects (the token is only valid for the requested URL, so the page
 * would render as the logged-in user), or when it doesn't load in time.
 *
 * @param scanUrl   Scan URL from POST /scan/token.
 * @param viewport  Viewport to size the frame for.
 * @param timeoutMs Load timeout.
 * @param container Element to attach the frame to.
 * @param signal    Cancels loading: the frame is removed and the promise
 *                  rejects with an AbortError.
 * @param style     Styles over the off-screen ones, e.g. to show the frame
 *                  while it loads: the browser times paints only of frames
 *                  it draws (the page speed check, src/js/speed).
 * @return The loaded frame.
 */
export function openScanFrame(
	scanUrl: string,
	viewport: Viewport,
	timeoutMs: number,
	container: HTMLElement = document.body,
	signal?: AbortSignal,
	style: Partial<
		Record<
			'position' | 'left' | 'top' | 'transform' | 'transformOrigin',
			string
		>
	> = {}
): Promise< ScanFrame > {
	const { width, height } = VIEWPORTS[ viewport ];
	const frame = document.createElement( 'iframe' );
	frame.title = __( 'Accessibility scan frame', 'accessus' );
	frame.setAttribute( 'aria-hidden', 'true' );
	frame.setAttribute( 'tabindex', '-1' );
	frame.setAttribute( 'sandbox', 'allow-scripts allow-same-origin' );
	frame.setAttribute( 'data-accessus-scan-frame', viewport );
	// Rendered off-screen at full size: display:none would skip layout and break
	// visibility checks.
	Object.assign( frame.style, {
		position: 'fixed',
		left: '-20000px',
		top: '0',
		width: `${ width }px`,
		height: `${ height }px`,
		border: '0',
		...style,
	} );

	const remove = () => frame.remove();

	return new Promise( ( resolve, reject ) => {
		const fail = ( error: unknown ) => {
			window.clearTimeout( timer );
			signal?.removeEventListener( 'abort', onAbort );
			remove();
			reject( error );
		};
		const onAbort = () => fail( abortError( signal! ) );
		if ( signal?.aborted ) {
			reject( abortError( signal ) );
			return;
		}

		const timer = window.setTimeout(
			() =>
				fail(
					new FrameError(
						'timeout',
						sprintf(
							/* translators: %d: number of seconds. */
							__(
								'The page did not finish loading within %d seconds.',
								'accessus'
							),
							Math.round( timeoutMs / 1000 )
						)
					)
				),
			timeoutMs
		);

		frame.addEventListener(
			'load',
			() => {
				window.clearTimeout( timer );
				signal?.removeEventListener( 'abort', onAbort );

				let href = '';
				let doc: Document | null = null;
				try {
					href = frame.contentWindow?.location.href ?? '';
					doc = frame.contentDocument;
				} catch {
					doc = null;
				}

				if (
					! doc ||
					! frame.contentWindow ||
					! href ||
					href === 'about:blank'
				) {
					fail(
						new FrameError(
							'blocked',
							__(
								'The page could not be loaded in a frame. A security plugin, CDN or server header (X-Frame-Options or Content-Security-Policy frame-ancestors) may block it, or the page redirected to another site.',
								'accessus'
							)
						)
					);
					return;
				}

				if (
					withoutScanParams( href ) !== withoutScanParams( scanUrl )
				) {
					const finalUrl = withoutScanParams( href );
					fail(
						new FrameError(
							'redirected',
							sprintf(
								/* translators: %s: URL. */
								__( 'The page redirected to %s.', 'accessus' ),
								finalUrl
							),
							finalUrl
						)
					);
					return;
				}

				resolve( {
					win: frame.contentWindow,
					doc,
					remove,
					element: frame,
				} );
			},
			{ once: true }
		);

		signal?.addEventListener( 'abort', onAbort, { once: true } );
		frame.src = scanUrl;
		container.appendChild( frame );
	} );
}

/**
 * Inject the engine bundle into a loaded frame.
 *
 * @param frame     Loaded frame.
 * @param engineUrl URL of build/engine.js.
 * @param timeoutMs Load timeout.
 * @return The engine running in the frame's window.
 */
export function injectEngine(
	frame: ScanFrame,
	engineUrl: string,
	timeoutMs: number
): Promise< EngineApi > {
	return new Promise( ( resolve, reject ) => {
		const script = frame.doc.createElement( 'script' );
		// Excluded from scans and the content fingerprint, like all plugin UI.
		script.setAttribute( 'data-accessus-ui', '' );

		const fail = ( code: FrameErrorCode, message: string ) => {
			window.clearTimeout( timer );
			reject( new FrameError( code, message ) );
		};

		const timer = window.setTimeout(
			() =>
				fail(
					'engine_blocked',
					__( 'The scan engine did not load in time.', 'accessus' )
				),
			timeoutMs
		);

		script.addEventListener( 'load', () => {
			window.clearTimeout( timer );
			const engine = (
				frame.win as Window & { accessusEngine?: EngineApi }
			 ).accessusEngine;
			if ( engine ) {
				resolve( engine );
			} else {
				fail(
					'engine_missing',
					__(
						'The scan engine loaded but did not start.',
						'accessus'
					)
				);
			}
		} );
		script.addEventListener( 'error', () =>
			fail(
				'engine_blocked',
				__(
					'The page blocked the scan engine. Its Content-Security-Policy may not allow scripts from this site.',
					'accessus'
				)
			)
		);

		script.src = engineUrl;
		( frame.doc.head ?? frame.doc.documentElement ).appendChild( script );
	} );
}
