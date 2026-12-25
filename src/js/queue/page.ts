/**
 * Scans one queued URL for the full-site runner (M1-13): load it as a
 * logged-out visitor, let it settle, run the engine at 1280 px, resize to
 * 375 px and run it again, and say why when it can't be scanned.
 */

/**
 * Internal dependencies
 */
import type { NormalizedResult, Viewport } from '../engine/types';
import { abortError, isAbortError, untilAborted } from '../scanner/abort';
import {
	blockedScripts,
	FrameError,
	frameSize,
	REFLOW_SPACING_CSS,
	scanToken,
} from '../scanner/frame';
import type { EngineApi, FrameSize, ScanFrame } from '../scanner/frame';
import { toPayload } from '../scanner/scan';
import type { ScanPayload } from '../scanner/scan';

/** A URL leased from POST /runs/{id}/claim. */
export interface QueueItem {
	queue_id: number;
	url_id: number;
	url: string;
	/** Inventory source: 'post', 'term', 'home', '404', … */
	source: string;
	scan_url: string;
	attempt: number;
}

/** Why a URL could not be scanned, as reported to the queue. */
export type FailureReason =
	| 'frame_blocked'
	| 'redirected'
	| 'redirected_off_site'
	| 'timeout'
	| 'engine_blocked'
	| 'engine_failed'
	| 'scan_failed'
	| `http_${ number }`;

export type PageResult =
	| {
			ok: true;
			/** Desktop, then mobile (mobile-only issues). */
			payloads: ScanPayload[];
			durationMs: number;
			/** How long the server took to answer, when the browser says. */
			responseMs?: number;
	  }
	| {
			ok: false;
			reason: FailureReason;
			/** Retrying can't help: report it as final. */
			final: boolean;
			durationMs: number;
			responseMs?: number;
	  };

/** Where pages are loaded: a hidden frame per page, or a popup window. */
export interface Surface {
	open: (
		scanUrl: string,
		viewport: Viewport,
		signal?: AbortSignal
	) => Promise< ScanFrame >;
	/** Resize to a viewport, resolving once the page has laid out again. */
	resize: ( frame: ScanFrame, viewport: FrameSize ) => Promise< void >;
	loadEngine: ( frame: ScanFrame ) => Promise< EngineApi >;
}

export interface PageOptions {
	/** Most time to wait for the network to go quiet after load. */
	settleMs: number;
	/** No new resources for this long counts as quiet. */
	idleMs: number;
	/** Most time for the whole page, load to last scan. */
	timeoutMs: number;
	/** Whether to run the reflow pass after the mobile one (M2-02). */
	reflow?: boolean;
	fetchImpl?: typeof fetch;
	now?: () => number;
}

export const PAGE_DEFAULTS: PageOptions = {
	settleMs: 1500,
	idleMs: 500,
	timeoutMs: 30_000,
};

const wait = ( ms: number ) =>
	new Promise< void >( ( resolve ) => setTimeout( resolve, ms ) );

/**
 * Wait until the page stops loading resources (no new entries for idleMs), or
 * for at most settleMs. Measured in real time: background tabs run timers at
 * most once a second.
 *
 * @param win     Page window.
 * @param options Options.
 * @return Resolves when settled.
 */
export async function settle(
	win: Window,
	options: Pick< PageOptions, 'settleMs' | 'idleMs' | 'now' >
): Promise< void > {
	const now = options.now ?? ( () => Date.now() );
	const start = now();
	let quietSince = start;
	let seen = win.performance.getEntriesByType( 'resource' ).length;
	while ( now() - start < options.settleMs ) {
		await wait( 100 );
		const count = win.performance.getEntriesByType( 'resource' ).length;
		if ( count !== seen ) {
			seen = count;
			quietSince = now();
		} else if ( now() - quietSince >= options.idleMs ) {
			return;
		}
	}
}

/**
 * HTTP status of the loaded page, or 0 when the browser doesn't say.
 *
 * @param win Page window.
 * @return Status.
 */
export function httpStatus( win: Window ): number {
	const [ navigation ] = win.performance.getEntriesByType(
		'navigation'
	) as Array< PerformanceNavigationTiming & { responseStatus?: number } >;
	return navigation?.responseStatus ?? 0;
}

/**
 * How long the server took to answer the page request (request sent to first
 * byte), or undefined when the browser doesn't say.
 *
 * @param win Page window.
 * @return Milliseconds.
 */
export function responseTime( win: Window ): number | undefined {
	const [ navigation ] = win.performance.getEntriesByType(
		'navigation'
	) as PerformanceNavigationTiming[];
	if ( ! navigation || ! ( navigation.responseStart > 0 ) ) {
		return undefined;
	}
	return Math.max(
		0,
		Math.round( navigation.responseStart - navigation.requestStart )
	);
}

/**
 * Whether an HTTP status means the page can't be scanned, and whether a retry
 * could help. The 404 probe is meant to be a 404.
 *
 * @param status HTTP status.
 * @param source Inventory source.
 * @return Failure, or null to scan it.
 */
export function statusFailure(
	status: number,
	source: string
): { reason: FailureReason; final: boolean } | null {
	if ( status >= 500 ) {
		return { reason: `http_${ status }`, final: false };
	}
	if ( status >= 400 && ! ( source === '404' && status === 404 ) ) {
		return { reason: `http_${ status }`, final: true };
	}
	return null;
}

/**
 * Why a frame couldn't be read: a redirect to another site (the frame became
 * cross-origin), or headers that forbid framing (X-Frame-Options or CSP
 * frame-ancestors from a server, CDN or security plugin). A same-origin HEAD
 * request for the scan URL tells them apart (M0-14 spike, §5.5).
 *
 * @param scanUrl   Scan URL.
 * @param fetchImpl fetch().
 * @return Reason.
 */
export async function diagnoseBlocked(
	scanUrl: string,
	fetchImpl: typeof fetch = ( ...args ) => window.fetch( ...args )
): Promise< FailureReason > {
	try {
		const response = await fetchImpl( scanUrl, {
			method: 'HEAD',
			credentials: 'same-origin',
			redirect: 'manual',
			cache: 'no-store',
		} );
		if ( response.type === 'opaqueredirect' ) {
			return 'redirected_off_site';
		}
	} catch {
		// Unreachable from here too: say framing, the likelier cause.
	}
	return 'frame_blocked';
}

/**
 * Mobile issues not already found at desktop: these are stored for the
 * mobile viewport, so everything stored there is mobile-only.
 *
 * @param mobile  Mobile issues.
 * @param desktop Desktop issues.
 * @return Mobile-only issues.
 */
export function mobileOnly(
	mobile: NormalizedResult[],
	desktop: NormalizedResult[]
): NormalizedResult[] {
	const seen = new Set( desktop.map( ( issue ) => issue.fingerprint ) );
	return mobile.filter( ( issue ) => ! seen.has( issue.fingerprint ) );
}

/**
 * The reason and finality for a FrameError.
 *
 * @param error   Error.
 * @param scanUrl Scan URL, for diagnosing blocked frames.
 * @param options Options.
 * @return Failure.
 */
async function frameFailure(
	error: FrameError,
	scanUrl: string,
	options: PageOptions
): Promise< { reason: FailureReason; final: boolean } > {
	switch ( error.code ) {
		case 'blocked':
			return {
				reason: await diagnoseBlocked( scanUrl, options.fetchImpl ),
				final: true,
			};
		case 'redirected':
			return { reason: 'redirected', final: true };
		case 'timeout':
			return { reason: 'timeout', final: false };
		case 'engine_blocked':
			return { reason: 'engine_blocked', final: true };
		default:
			return { reason: 'engine_failed', final: false };
	}
}

/**
 * An abort signal that fires after a time (with a timeout FrameError) or when
 * the outer signal aborts.
 *
 * @param ms     Time allowed.
 * @param signal Outer signal.
 * @return Signal, its reason, and clear() to stop the timer.
 */
function pageDeadline(
	ms: number,
	signal?: AbortSignal
): { signal: AbortSignal; clear: () => void } {
	const controller = new AbortController();
	const timer = setTimeout(
		() =>
			controller.abort(
				new FrameError( 'timeout', 'The page took too long.' )
			),
		ms
	);
	const onAbort = () => controller.abort( abortError( signal! ) );
	signal?.addEventListener( 'abort', onAbort, { once: true } );
	return {
		signal: controller.signal,
		clear: () => {
			clearTimeout( timer );
			signal?.removeEventListener( 'abort', onAbort );
		},
	};
}

/**
 * Scan one queued URL at both viewports.
 *
 * @param item    Queue item.
 * @param runId   Run ID, set on the payloads.
 * @param surface Where to load it.
 * @param options Options.
 * @param signal  Cancels the scan (the frame is removed).
 * @return Result.
 */
export async function scanItem(
	item: QueueItem,
	runId: number,
	surface: Surface,
	options: PageOptions = PAGE_DEFAULTS,
	signal?: AbortSignal
): Promise< PageResult > {
	const now = options.now ?? ( () => Date.now() );
	const started = now();
	const elapsed = () => now() - started;

	// One deadline for the whole page: loading, settling and both scans.
	const deadline = pageDeadline( options.timeoutMs, signal );

	let frame: ScanFrame | null = null;
	try {
		frame = await surface.open( item.scan_url, 'desktop', deadline.signal );
		const responseMs = responseTime( frame.win );

		const failure = statusFailure( httpStatus( frame.win ), item.source );
		if ( failure ) {
			return { ok: false, ...failure, durationMs: elapsed(), responseMs };
		}

		await untilAborted( settle( frame.win, options ), deadline.signal );
		const engine = await untilAborted(
			surface.loadEngine( frame ),
			deadline.signal
		);
		const desktop = await untilAborted(
			engine.scanPage( frame.doc, { viewport: 'desktop' } ),
			deadline.signal
		);
		const fingerprint = engine.pageFingerprint( frame.doc );

		await untilAborted(
			surface.resize( frame, 'mobile' ),
			deadline.signal
		);
		const mobile = await untilAborted(
			engine.scanPage( frame.doc, { viewport: 'mobile' } ),
			deadline.signal
		);

		// The reflow pass (M2-02), on the page as it stands. Its issues are stored
		// with the mobile pass's.
		let narrow: Awaited< ReturnType< EngineApi[ 'scanPage' ] > > = {
			issues: [],
			applicable: [],
		};
		if ( options.reflow ) {
			await untilAborted(
				surface.resize( frame, 'reflow' ),
				deadline.signal
			);
			const spacing = frame.doc.createElement( 'style' );
			spacing.textContent = REFLOW_SPACING_CSS;
			spacing.setAttribute( 'data-accessus-ui', '' );
			frame.doc.head.append( spacing );
			narrow = await untilAborted(
				engine.scanPage( frame.doc, {
					viewport: 'mobile',
					reflow: true,
				} ),
				deadline.signal
			);
		}

		const token = scanToken( item.scan_url );
		const payloads = [
			{
				...toPayload(
					item.url,
					token,
					'desktop',
					fingerprint,
					desktop.issues,
					desktop.applicable
				),
				run_id: runId,
				blocked_scripts: blockedScripts( frame.win ),
			},
			{
				...toPayload(
					item.url,
					token,
					'mobile',
					fingerprint,
					[
						...mobileOnly( mobile.issues, desktop.issues ),
						...narrow.issues,
					],
					[ ...mobile.applicable, ...narrow.applicable ]
				),
				run_id: runId,
			},
		];
		return { ok: true, payloads, durationMs: elapsed(), responseMs };
	} catch ( error ) {
		if ( signal?.aborted && isAbortError( error ) ) {
			throw error;
		}
		const cause =
			deadline.signal.aborted &&
			deadline.signal.reason instanceof FrameError
				? deadline.signal.reason
				: error;
		if ( cause instanceof FrameError ) {
			return {
				ok: false,
				...( await frameFailure( cause, item.scan_url, options ) ),
				durationMs: elapsed(),
			};
		}
		return {
			ok: false,
			reason: 'scan_failed',
			final: false,
			durationMs: elapsed(),
		};
	} finally {
		deadline.clear();
		frame?.remove();
	}
}

/**
 * Resize an iframe to a viewport and wait for the page to lay out again (two
 * animation frames, then the page's resize handlers).
 *
 * @param frame    Frame.
 * @param viewport Viewport.
 * @return Resolves after layout.
 */
export async function resizeFrame(
	frame: ScanFrame,
	viewport: FrameSize
): Promise< void > {
	const { width, height } = frameSize( viewport );
	if ( frame.element ) {
		frame.element.style.width = `${ width }px`;
		frame.element.style.height = `${ height }px`;
	} else {
		// A popup: resize the window so its viewport is the target size.
		const chromeWidth = frame.win.outerWidth - frame.win.innerWidth;
		const chromeHeight = frame.win.outerHeight - frame.win.innerHeight;
		frame.win.resizeTo( width + chromeWidth, height + chromeHeight );
	}
	// Animation frames don't run in background tabs: don't wait for them there.
	const nextFrame = () =>
		Promise.race( [
			new Promise< void >( ( resolve ) =>
				frame.win.requestAnimationFrame( () => resolve() )
			),
			wait( 100 ),
		] );
	await nextFrame();
	await nextFrame();
	await wait( 300 );
}
