/**
 * The browser queue runner (M1-13): a pool of workers that claim URLs from a
 * run, scan them, post the results and report each one.
 *
 * - Each worker claims one URL at a time, so the server throttle spaces page
 *   loads across every worker and browser tab.
 * - 429 and an empty claim with retry_after mean "wait"; a run that is no
 *   longer running (paused, cancelled, done) stops the workers.
 * - Network errors and server errors are retried with backoff, never thrown.
 * - A report refused because the lease expired is dropped: another worker owns
 *   that URL now.
 */

/**
 * Internal dependencies
 */
import { isAbortError } from '../scanner/abort';
import { RestError } from '../scanner/rest';
import type { ScanPayload } from '../scanner/scan';
import { PAGE_DEFAULTS, scanItem } from './page';
import type { PageOptions, PageResult, QueueItem, Surface } from './page';

/** Run stats from GET /runs/{id} (Queue\RunService::stats()). */
export interface RunStats {
	id: number;
	mode: string;
	state: string;
	total: number;
	done: number;
	failed: number;
	cancelled: number;
	remaining: number;
	leased: number;
	issues_found: number;
	rate: number;
	eta_minutes: number | null;
	page_ms: {
		average_ms: number | null;
		slowest_ms: number | null;
		average_response_ms: number | null;
		slowest_response_ms: number | null;
	};
	/** The latest failures (at most 20). */
	errors: Array< { url_id: number; url: string; error: string } >;
	/** Failed pages per reason. */
	error_counts?: Record< string, number >;
	/** UTC "Y-m-d H:i:s". */
	started_at?: string | null;
	finished_at?: string | null;
}

export interface Claim {
	state: string;
	lease: string;
	items: QueueItem[];
	retry_after: number;
}

/** What the runner needs from the server. */
export interface QueueApi {
	claim: ( runId: number, count: number, lease: number ) => Promise< Claim >;
	postResults: ( payload: ScanPayload ) => Promise< void >;
	report: (
		runId: number,
		body: {
			queue_id: number;
			lease: string;
			outcome: 'ok' | 'error';
			error?: string;
			final?: boolean;
			duration_ms: number;
			response_ms?: number;
		}
	) => Promise< RunStats | null >;
}

export interface RunnerOptions {
	/** Workers loading pages at once. */
	concurrency: number;
	/** Lease per URL, in seconds. */
	lease: number;
	page: PageOptions;
	/** Longest wait between server retries, in ms. */
	maxBackoffMs: number;
	sleep?: ( ms: number ) => Promise< void >;
}

export const RUNNER_DEFAULTS: RunnerOptions = {
	concurrency: 2,
	lease: 120,
	page: PAGE_DEFAULTS,
	maxBackoffMs: 30_000,
};

export interface RunnerEvents {
	/** After each page, with the run's stats. */
	onProgress?: ( stats: RunStats ) => void;
	/** Each page's outcome. */
	onPage?: ( item: QueueItem, result: PageResult ) => void;
	/** The workers stopped: the run's final state, or 'stopped'. */
	onStop?: ( state: string ) => void;
	/** A server call failed and will be retried. */
	onRetry?: ( error: unknown, delayMs: number ) => void;
}

const sleepFor = ( ms: number ) =>
	new Promise< void >( ( resolve ) => setTimeout( resolve, ms ) );

/**
 * Whether an error is worth retrying: network failures, 5xx and 429.
 *
 * @param error Error.
 * @return True to retry.
 */
function retryable( error: unknown ): boolean {
	if ( error instanceof RestError ) {
		return error.status >= 500 || error.status === 429;
	}
	// fetch() network failures are TypeErrors.
	return error instanceof TypeError;
}

export class QueueRunner {
	private readonly api: QueueApi;
	private readonly surface: Surface;
	private readonly options: RunnerOptions;
	private readonly events: RunnerEvents;
	private readonly sleep: ( ms: number ) => Promise< void >;
	private active = false;
	private draining = false;
	private current: Promise< string > | null = null;
	private controller: AbortController | null = null;
	private workers: Array< Promise< string > > = [];

	constructor(
		api: QueueApi,
		surface: Surface,
		options: Partial< RunnerOptions > = {},
		events: RunnerEvents = {}
	) {
		this.api = api;
		this.surface = surface;
		this.options = { ...RUNNER_DEFAULTS, ...options };
		this.events = events;
		this.sleep = this.options.sleep ?? sleepFor;
	}

	/** Whether workers are running. */
	get running(): boolean {
		return this.active;
	}

	/**
	 * Work on a run until it's finished, paused or cancelled, or stop() is called.
	 *
	 * @param runId Run ID.
	 * @return The run's state when the workers stopped, or 'stopped'.
	 */
	start( runId: number ): Promise< string > {
		if ( this.active ) {
			throw new Error( 'The runner is already working.' );
		}
		this.current = this.run( runId );
		return this.current;
	}

	/**
	 * Run the workers until they all stop.
	 *
	 * @param runId Run ID.
	 * @return Final state.
	 */
	private async run( runId: number ): Promise< string > {
		this.active = true;
		this.draining = false;
		this.controller = new AbortController();
		this.workers = Array.from(
			{ length: Math.max( 1, this.options.concurrency ) },
			() => this.work( runId, this.controller!.signal )
		);
		const states = await Promise.all( this.workers );
		this.active = false;
		const state =
			states.find( ( s ) => s !== 'stopped' && s !== 'running' ) ??
			'stopped';
		this.events.onStop?.( state );
		return state;
	}

	/**
	 * Stop: the page being scanned is abandoned (its lease expires and it goes
	 * back to the queue) and no more are claimed.
	 */
	stop(): void {
		this.active = false;
		this.controller?.abort();
	}

	/**
	 * Finish the pages being scanned, claim no more, and resolve once the
	 * workers have stopped. Unlike stop(), nothing is left leased.
	 *
	 * @return Resolves when stopped.
	 */
	async drain(): Promise< void > {
		this.draining = true;
		await this.current?.catch( () => undefined );
	}

	/**
	 * Call the server, retrying network and server errors with backoff.
	 *
	 * @param call   Call.
	 * @param signal Stop signal.
	 * @return Result, or null when stopped.
	 */
	private async withRetry< T >(
		call: () => Promise< T >,
		signal: AbortSignal
	): Promise< T | null > {
		for ( let attempt = 0; ; attempt++ ) {
			if ( signal.aborted ) {
				return null;
			}
			try {
				return await call();
			} catch ( error ) {
				if ( ! retryable( error ) ) {
					throw error;
				}
				const hinted =
					error instanceof RestError && error.retryAfter > 0
						? error.retryAfter * 1000
						: 0;
				const delay = Math.min(
					this.options.maxBackoffMs,
					hinted || 1000 * 2 ** attempt
				);
				this.events.onRetry?.( error, delay );
				await this.sleep( delay );
			}
		}
	}

	/**
	 * One worker's loop.
	 *
	 * @param runId  Run ID.
	 * @param signal Stop signal.
	 * @return Final state.
	 */
	private async work(
		runId: number,
		signal: AbortSignal
	): Promise< string > {
		while ( this.active && ! this.draining && ! signal.aborted ) {
			let claim: Claim | null;
			try {
				claim = await this.withRetry(
					() => this.api.claim( runId, 1, this.options.lease ),
					signal
				);
			} catch ( error ) {
				// A claim refused for good (e.g. the run was deleted).
				if ( error instanceof RestError && error.status === 404 ) {
					return 'missing';
				}
				throw error;
			}
			if ( null === claim ) {
				return 'stopped';
			}
			if ( claim.state !== 'running' ) {
				return claim.state;
			}
			if ( ! claim.items.length ) {
				if ( claim.retry_after <= 0 ) {
					return 'done';
				}
				await this.sleep(
					Math.min(
						this.options.maxBackoffMs,
						claim.retry_after * 1000
					)
				);
				continue;
			}
			for ( const item of claim.items ) {
				if (
					! ( await this.scanAndReport(
						runId,
						claim.lease,
						item,
						signal
					) )
				) {
					return 'stopped';
				}
			}
		}
		return 'stopped';
	}

	/**
	 * Scan one item, post its results and report it.
	 *
	 * @param runId  Run ID.
	 * @param lease  Lease token.
	 * @param item   Item.
	 * @param signal Stop signal.
	 * @return False when stopped.
	 */
	private async scanAndReport(
		runId: number,
		lease: string,
		item: QueueItem,
		signal: AbortSignal
	): Promise< boolean > {
		let result: PageResult;
		try {
			result = await scanItem(
				item,
				runId,
				this.surface,
				this.options.page,
				signal
			);
		} catch ( error ) {
			if ( isAbortError( error ) ) {
				return false;
			}
			throw error;
		}

		let ok = result.ok;
		if ( result.ok ) {
			for ( const payload of result.payloads ) {
				try {
					const posted = await this.withRetry(
						() =>
							this.api.postResults( payload ).then( () => true ),
						signal
					);
					if ( null === posted ) {
						return false;
					}
				} catch {
					// Rejected for good (e.g. too many issues): report it as failed.
					ok = false;
					break;
				}
			}
		}
		this.events.onPage?.( item, result );

		const timing = {
			duration_ms: result.durationMs,
			...( undefined === result.responseMs
				? {}
				: { response_ms: result.responseMs } ),
		};
		const body = ok
			? {
					queue_id: item.queue_id,
					lease,
					outcome: 'ok' as const,
					...timing,
				}
			: {
					queue_id: item.queue_id,
					lease,
					outcome: 'error' as const,
					error: result.ok ? 'results_rejected' : result.reason,
					final: result.ok ? true : result.final,
					...timing,
				};
		try {
			const stats = await this.withRetry(
				() => this.api.report( runId, body ),
				signal
			);
			if ( null === stats ) {
				return false;
			}
			this.events.onProgress?.( stats );
		} catch ( error ) {
			// The lease expired and another worker has the URL: not ours to report.
			if ( ! ( error instanceof RestError && error.status === 409 ) ) {
				throw error;
			}
		}
		return true;
	}
}
