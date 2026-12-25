/**
 * The queue endpoints (Rest\RunsController) and the page surfaces the runner
 * scans in: a hidden frame, or a popup window for pages that can't be framed.
 */

/**
 * Internal dependencies
 */
import type { Viewport } from '../engine/types';
import type { Isolation } from '../scanner/constants';
import { injectEngine, openScanFrame } from '../scanner/frame';
import type { ScanFrame } from '../scanner/frame';
import { RestError } from '../scanner/rest';
import type { RestClient } from '../scanner/rest';
import { resizeFrame } from './page';
import type { Surface } from './page';
import type { Claim, QueueApi, RunStats } from './runner';

/** GET /inventory (Rest\InventoryController). */
export interface InventoryStatus {
	/** Days after which a page is scanned again anyway; 0 for never. */
	rescan_after_days: number;
	build: {
		stage: string;
		done: boolean;
		started_at: string | null;
		listed: number;
		excluded: number;
		gone: number;
	} | null;
	counts: {
		active: number;
		gone: number;
		excluded: Record< string, number >;
		/** Pages "Scan changed pages" would take; 0 until a build is done. */
		stale: number;
		/** How many of them were scanned under another template signature. */
		template_changed: number;
	};
}

/**
 * The queue API over the REST client. A 429 claim (throttle) is returned as
 * an empty claim with retry_after, not thrown.
 *
 * @param rest      REST client.
 * @param isolation How this page is cross-origin isolated, for scan URLs.
 * @return API.
 */
export function restQueueApi(
	rest: RestClient,
	isolation: () => Promise< Isolation >
): QueueApi & {
	start: ( mode: string, throttleMs?: number ) => Promise< RunStats >;
	get: ( runId: number ) => Promise< RunStats >;
	active: () => Promise< RunStats | null >;
	latest: () => Promise< RunStats | null >;
	inventory: () => Promise< InventoryStatus >;
	buildInventory: ( restart: boolean ) => Promise< InventoryStatus >;
	control: (
		runId: number,
		action: 'pause' | 'resume' | 'cancel'
	) => Promise< RunStats >;
	retry: ( runId: number, errors?: string[] ) => Promise< RunStats >;
} {
	return {
		claim: async ( runId, count, lease ) => {
			try {
				return (
					await rest.post< Claim >( `runs/${ runId }/claim`, {
						count,
						lease,
						isolation: await isolation(),
					} )
				).data;
			} catch ( error ) {
				if ( error instanceof RestError && error.status === 429 ) {
					const body = ( error.body ?? {} ) as Partial< Claim >;
					return {
						state: body.state ?? 'running',
						lease: '',
						items: [],
						retry_after:
							body.retry_after ?? Math.max( 1, error.retryAfter ),
					};
				}
				throw error;
			}
		},
		postResults: async ( payload ) => {
			await rest.post( 'scan/results', payload );
		},
		report: async ( runId, body ) =>
			(
				await rest.post< { run: RunStats } >(
					`runs/${ runId }/report`,
					body
				)
			).data.run,
		start: async ( mode, throttleMs ) => {
			try {
				return (
					await rest.post< RunStats >( 'runs', {
						mode,
						...( undefined === throttleMs
							? {}
							: { throttle_ms: throttleMs } ),
					} )
				).data;
			} catch ( error ) {
				// A run is already in progress: join it.
				const run = (
					error instanceof RestError &&
					error.status === 409 &&
					( error.body as { data?: { run?: RunStats } } )?.data?.run
						? ( error.body as { data: { run: RunStats } } ).data.run
						: null
				) as RunStats | null;
				if ( run ) {
					return run;
				}
				throw error;
			}
		},
		get: async ( runId ) =>
			( await rest.get< RunStats >( `runs/${ runId }` ) ).data,
		active: async () => {
			for ( const state of [ 'running', 'paused' ] ) {
				const [ run ] = (
					await rest.get< RunStats[] >( 'runs', {
						state,
						per_page: 1,
					} )
				).data;
				if ( run ) {
					return run;
				}
			}
			return null;
		},
		latest: async () =>
			(
				await rest.get< RunStats[] >( 'runs', {
					per_page: 1,
				} )
			).data[ 0 ] ?? null,
		inventory: async () =>
			( await rest.get< InventoryStatus >( 'inventory' ) ).data,
		buildInventory: async ( restart ) =>
			(
				await rest.post< InventoryStatus >( 'inventory/build', {
					restart,
				} )
			).data,
		control: async ( runId, action ) =>
			( await rest.post< RunStats >( `runs/${ runId }/${ action }`, {} ) )
				.data,
		retry: async ( runId, errors = [] ) =>
			(
				await rest.post< { run: RunStats } >( `runs/${ runId }/retry`, {
					errors,
				} )
			).data.run,
	};
}

/**
 * Pages load in a new hidden frame each time (so nothing builds up over a long
 * run), sized for the viewport.
 *
 * @param engineUrl URL of build/engine.js.
 * @param timeoutMs Load timeout.
 * @param container Element the frames go in.
 * @return Surface.
 */
export function frameSurface(
	engineUrl: string,
	timeoutMs: number,
	container: HTMLElement = document.body
): Surface {
	return {
		open: ( scanUrl, viewport, signal ) =>
			openScanFrame( scanUrl, viewport, timeoutMs, container, signal ),
		resize: resizeFrame,
		loadEngine: ( frame ) => injectEngine( frame, engineUrl, timeoutMs ),
	};
}

/**
 * Pages that refuse framing load in a popup window instead (M0-14 spike, §3):
 * framing headers don't apply to top-level windows. The window must be opened
 * by a click (openPopup()), then it's reused for every page, so no further
 * clicks are needed.
 *
 * @param popup     Window from openPopup().
 * @param engineUrl URL of build/engine.js.
 * @param timeoutMs Load timeout.
 * @return Surface.
 */
export function popupSurface(
	popup: Window,
	engineUrl: string,
	timeoutMs: number
): Surface {
	return {
		open: ( scanUrl, viewport, signal ) =>
			new Promise< ScanFrame >( ( resolve, reject ) => {
				const started = Date.now();
				popup.location.href = scanUrl;
				// The popup's load event can't be listened to across navigations:
				// poll until the new page is complete.
				const check = () => {
					if ( signal?.aborted ) {
						reject( signal.reason );
						return;
					}
					if ( popup.closed ) {
						reject( new Error( 'The scan window was closed.' ) );
						return;
					}
					let doc: Document | null = null;
					try {
						doc =
							popup.location.href === scanUrl
								? popup.document
								: null;
					} catch {
						// Navigated elsewhere (a redirect off the site): unreadable.
						reject( new Error( 'The scan window left the site.' ) );
						return;
					}
					if ( doc && doc.readyState === 'complete' ) {
						resolve( {
							win: popup,
							doc,
							remove: () => {},
						} );
						return;
					}
					if ( Date.now() - started > timeoutMs ) {
						reject( new Error( 'The page did not load in time.' ) );
						return;
					}
					setTimeout( check, 100 );
				};
				setTimeout( check, 100 );
				void viewport;
			} ),
		resize: resizeFrame,
		loadEngine: ( frame ) => injectEngine( frame, engineUrl, timeoutMs ),
	};
}

/**
 * Open the scan window. Call it directly in a click handler: browsers block
 * popups opened later (M0-14 spike, P4, P7).
 *
 * @param viewport First viewport.
 * @return The window, or null when it was blocked.
 */
export function openPopup( viewport: Viewport = 'desktop' ): Window | null {
	const width = viewport === 'mobile' ? 375 : 1280;
	return window.open(
		'about:blank',
		'accessus-scan-window',
		`popup,width=${ width },height=900`
	);
}
