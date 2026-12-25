/**
 * Scan state for the editor: loads the last stored results when the editor
 * opens, then runs one scan at a time. A new scan (after another save, Scan
 * again or Retry) cancels the one in progress.
 */

/**
 * WordPress dependencies
 */
import { __ } from '@wordpress/i18n';

/**
 * Internal dependencies
 */
import { isAbortError } from '../scanner/abort';
import type { CheckScore, StoredIssue } from '../scanner/scan';

/**
 * What to scan: a URL (preview: a draft's preview URL, kept out of site-wide
 * lists until published), or why the post can't be scanned.
 */
export type ScanTarget =
	{ url: string; preview?: boolean } | { reason: string };

export interface IssueCounts {
	problems: number;
	needsReview: number;
}

/** Results for the post's URL (desktop viewport). */
export interface PageResult {
	/** Open issues, most severe first (first page of up to 100). */
	issues: StoredIssue[];
	/** All open issues. */
	total: number;
	/** Open issues by type: violations ("problems") and needs review. */
	counts: IssueCounts;
	score: CheckScore | null;
	/** When the results were stored (RFC 3339), if known. */
	scannedAt?: string;
	/** "scan": from a scan just now (announced); "stored": loaded on open. */
	source: 'scan' | 'stored';
	/** Results of a draft's preview URL (M1-10). */
	preview?: boolean;
	/** The page the results are for, for "View on page" (M1-19). */
	url?: string;
	/** Script origins the scan script policy blocked, after a scan (M2-01). */
	blocked?: string[];
}

export type ScanState =
	| { status: 'loading' }
	| { status: 'idle' }
	| { status: 'unavailable'; message: string }
	| { status: 'scanning'; message: string }
	| { status: 'done'; result: PageResult }
	| { status: 'error'; message: string };

export type RunScan = (
	url: string,
	signal: AbortSignal,
	onStatus: ( message: string ) => void
) => Promise< PageResult >;

/** Loads stored results for a URL, or null when it was never scanned. */
export type LoadResults = (
	url: string,
	signal: AbortSignal
) => Promise< PageResult | null >;

export interface ScanController {
	getState: () => ScanState;
	/** Listener is called after every state change; returns an unsubscribe. */
	subscribe: ( listener: () => void ) => () => void;
	/** Show the last stored results, if any. Does nothing once a scan started. */
	load: () => void;
	/** Start a scan, cancelling any in progress. Also used for Retry. */
	scan: () => void;
	/** Cancel the scan in progress, if any. */
	cancel: () => void;
}

/**
 * Create the controller.
 *
 * @param run    Scans a URL.
 * @param target Works out what to scan, read when each scan starts.
 * @param load   Loads stored results.
 * @return Controller.
 */
export function createScanController(
	run: RunScan,
	target: () => ScanTarget,
	load: LoadResults = async () => null
): ScanController {
	let state: ScanState = { status: 'idle' };
	let current: AbortController | null = null;
	let scanned = false;
	const listeners = new Set< () => void >();

	const set = ( next: ScanState ) => {
		state = next;
		listeners.forEach( ( listener ) => listener() );
	};

	const cancel = () => {
		current?.abort();
		current = null;
	};

	/**
	 * Run a task as the current one; its updates are dropped once replaced.
	 *
	 * @param task    Work to do.
	 * @param onError What to show when it fails (not when it's cancelled).
	 */
	const start = (
		task: (
			signal: AbortSignal,
			isCurrent: () => boolean
		) => Promise< ScanState >,
		onError: ( error: unknown ) => ScanState
	) => {
		cancel();
		const controller = new AbortController();
		current = controller;
		const isCurrent = () => current === controller;
		task( controller.signal, isCurrent ).then(
			( next ) => {
				if ( isCurrent() ) {
					current = null;
					set( next );
				}
			},
			( error: unknown ) => {
				// A newer task replaced this one: its result no longer matters.
				if ( ! isCurrent() || isAbortError( error ) ) {
					return;
				}
				current = null;
				set( onError( error ) );
			}
		);
	};

	const scan = () => {
		scanned = true;
		const what = target();
		if ( 'reason' in what ) {
			cancel();
			set( { status: 'unavailable', message: what.reason } );
			return;
		}
		set( {
			status: 'scanning',
			message: __( 'Starting the scan…', 'accessus' ),
		} );
		start(
			async ( signal, isCurrent ) => ( {
				status: 'done',
				result: {
					...( await run( what.url, signal, ( message ) => {
						if ( isCurrent() ) {
							set( { status: 'scanning', message } );
						}
					} ) ),
					preview: !! what.preview,
				},
			} ),
			( error ) => ( {
				status: 'error',
				message:
					error instanceof Error && error.message
						? error.message
						: __( 'The scan failed.', 'accessus' ),
			} )
		);
	};

	return {
		getState: () => state,
		subscribe: ( listener ) => {
			listeners.add( listener );
			return () => listeners.delete( listener );
		},
		load: () => {
			if ( scanned ) {
				return;
			}
			const what = target();
			if ( 'reason' in what ) {
				set( { status: 'unavailable', message: what.reason } );
				return;
			}
			set( { status: 'loading' } );
			start(
				async ( signal ) => {
					const result = await load( what.url, signal );
					return result
						? {
								status: 'done',
								result: { ...result, preview: !! what.preview },
							}
						: { status: 'idle' };
				},
				// Not being able to show old results isn't worth an error.
				() => ( { status: 'idle' } )
			);
		},
		scan,
		cancel: () => {
			if ( current ) {
				cancel();
				set( { status: 'idle' } );
			}
		},
	};
}
