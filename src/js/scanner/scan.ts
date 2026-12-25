/**
 * Scans one URL end to end: mint a token, load the page as a logged-out visitor
 * in a hidden frame, run the engine there, store the results, read them back.
 */

/**
 * WordPress dependencies
 */
import { __, _n, sprintf } from '@wordpress/i18n';

/**
 * Internal dependencies
 */
import type { IssueDetails, NormalizedResult, Viewport } from '../engine/types';
import { untilAborted } from './abort';
import { ISSUE_KEYS } from './constants';
import { blockedScripts, FrameError, scanToken } from './frame';
import type { EngineApi, ScanFrame } from './frame';

export type PayloadIssue = Partial<
	Record<
		Exclude< ( typeof ISSUE_KEYS )[ number ], 'details' >,
		string | number
	>
> & { details?: IssueDetails };

export interface ScanPayload {
	url: string;
	/** Scan token the page was loaded with (scanToken()). */
	token: string;
	/** Origins whose scripts the scan script policy blocked (desktop only). */
	blocked_scripts?: string[];
	/** Run the scan belongs to (full-site queue), or absent. */
	run_id?: number;
	viewport: Viewport;
	content_fp: string;
	issues: PayloadIssue[];
	/** Registry rules that applied to the page, for the passed-checks score. */
	applicable_rules: string[];
}

/** Passed-checks score for one URL and viewport (Scan\Score). */
export interface CheckScore {
	/** Violation rules that applied to the page. */
	applicable: number;
	/** Of those, rules with no open violation. */
	passed: number;
	/** Rules with an open violation. */
	failed: string[];
	/** passed ÷ applicable as a whole percentage, or null when nothing applied. */
	score: number | null;
}

/** Response of POST /scan/results. */
export interface IngestSummary {
	url_id: number;
	new: number;
	still_present: number;
	reopened: number;
	resolved: number;
	skipped_unknown_rules: number;
	fingerprint_mismatches: number;
	/** Issues dropped by server-side checks (e.g. images confirmed static). */
	dropped_by_checks?: number;
	score?: CheckScore;
}

/** An issue as returned by GET /issues. */
export interface StoredIssue {
	/** A fix that's off could help (M2-18). */
	fix_available?: boolean;
	id: number;
	rule_id: string;
	type: string;
	severity: number;
	/** definite, likely, or manual (a person must decide). */
	confidence: string;
	state: string;
	selector: string;
	snippet: string;
	landmark: string;
	fingerprint: string;
	viewport: string;
	/** Measured values, e.g. contrast ratio and colors (empty object when none). */
	details?: IssueDetails;
}

export interface ScanOutcome {
	/** URL that was scanned (after following one redirect). */
	url: string;
	viewport: Viewport;
	/** Issues the engine found and sent. */
	found: number;
	summary: IngestSummary;
	/** Stored issues for this URL and viewport (first page). */
	issues: StoredIssue[];
	/** Total stored issues for this URL and viewport. */
	total: number;
	/**
	 * Origins whose scripts didn't run during the scan (the scan script
	 * policy): content they add wasn't checked.
	 */
	blocked: string[];
}

/** Each step takes the scan's cancellation signal, when there is one. */
export interface ScanDeps {
	mintToken: (
		url: string,
		signal?: AbortSignal
	) => Promise< { scan_url: string } >;
	openFrame: (
		scanUrl: string,
		viewport: Viewport,
		signal?: AbortSignal
	) => Promise< ScanFrame >;
	loadEngine: ( frame: ScanFrame ) => Promise< EngineApi >;
	postResults: (
		payload: ScanPayload,
		signal?: AbortSignal
	) => Promise< IngestSummary >;
	listIssues: (
		urlId: number,
		viewport: Viewport,
		signal?: AbortSignal
	) => Promise< { issues: StoredIssue[]; total: number } >;
	onStatus?: ( message: string ) => void;
}

/**
 * Build the POST /scan/results body, keeping only the fields the schema accepts.
 *
 * @param url        Scanned URL.
 * @param token      Scan token the page was loaded with.
 * @param viewport   Viewport.
 * @param contentFp  Content fingerprint of the page.
 * @param results    Engine results.
 * @param applicable Rules that applied to the page.
 * @return Payload.
 */
export function toPayload(
	url: string,
	token: string,
	viewport: Viewport,
	contentFp: string,
	results: NormalizedResult[],
	applicable: string[] = []
): ScanPayload {
	return {
		url,
		token,
		viewport,
		content_fp: contentFp,
		applicable_rules: applicable,
		issues: results.map( ( result ) => {
			const issue: PayloadIssue = {};
			for ( const key of ISSUE_KEYS ) {
				const value = (
					result as unknown as Record< string, unknown >
				 )[ key ];
				if ( key === 'details' ) {
					if ( value && typeof value === 'object' ) {
						issue.details = value as IssueDetails;
					}
				} else if (
					typeof value === 'string' ||
					typeof value === 'number'
				) {
					issue[ key ] = value;
				}
			}
			return issue;
		} ),
	};
}

/**
 * The note shown when the scan script policy blocked scripts from other
 * sites (Scan\ScriptPolicy), or an empty string.
 *
 * @param blocked Blocked origins.
 * @return Text.
 */
export function blockedText( blocked: string[] ): string {
	if ( ! blocked.length ) {
		return '';
	}
	const hosts = blocked.map( ( origin ) => {
		try {
			return new URL( origin ).host;
		} catch {
			return origin;
		}
	} );
	return sprintf(
		/* translators: %s: comma-separated host names. */
		_n(
			'Scripts from another site did not run during the scan, so content they add was not checked: %s.',
			'Scripts from other sites did not run during the scan, so content they add was not checked: %s.',
			hosts.length,
			'accessus'
		),
		hosts.join( ', ' )
	);
}

/**
 * Scan one URL.
 *
 * A redirect is followed once: the token is only valid for the URL it was
 * minted for, so a new one is minted for the page the frame ended up on.
 *
 * Aborting the signal cancels the scan: the frame is removed and the promise
 * rejects with an AbortError (see isAbortError()). Results already sent are
 * kept; the next scan replaces them.
 *
 * @param url      URL on this site.
 * @param viewport Viewport.
 * @param deps     Collaborators.
 * @param signal   Cancellation signal.
 * @return Outcome.
 */
export async function scanUrl(
	url: string,
	viewport: Viewport,
	deps: ScanDeps,
	signal?: AbortSignal
): Promise< ScanOutcome > {
	const status = ( message: string ) => deps.onStatus?.( message );
	let target = url;

	for ( let attempt = 0; ; attempt++ ) {
		signal?.throwIfAborted();
		status( __( 'Requesting a scan token…', 'accessus' ) );
		const { scan_url: scanLink } = await deps.mintToken( target, signal );

		status( __( 'Loading the page as a logged-out visitor…', 'accessus' ) );
		let frame: ScanFrame;
		try {
			frame = await deps.openFrame( scanLink, viewport, signal );
		} catch ( error ) {
			if (
				error instanceof FrameError &&
				error.code === 'redirected' &&
				attempt === 0 &&
				error.finalUrl
			) {
				target = error.finalUrl;
				status(
					sprintf(
						/* translators: %s: URL. */
						__(
							'The page redirected. Scanning %s instead…',
							'accessus'
						),
						target
					)
				);
				continue;
			}
			throw error;
		}

		let payload: ScanPayload;
		let blocked: string[];
		try {
			status( __( 'Running the accessibility checks…', 'accessus' ) );
			const engine = await untilAborted(
				deps.loadEngine( frame ),
				signal
			);
			const page = await untilAborted(
				engine.scanPage( frame.doc, { viewport } ),
				signal
			);
			blocked = blockedScripts( frame.win );
			payload = {
				...toPayload(
					target,
					scanToken( scanLink ),
					viewport,
					engine.pageFingerprint( frame.doc ),
					page.issues,
					page.applicable
				),
				blocked_scripts: blocked,
			};
		} finally {
			frame.remove();
		}

		signal?.throwIfAborted();
		status( __( 'Saving the results…', 'accessus' ) );
		const summary = await deps.postResults( payload, signal );
		const stored = await deps.listIssues(
			summary.url_id,
			viewport,
			signal
		);

		return {
			url: target,
			viewport,
			found: payload.issues.length,
			summary,
			issues: stored.issues,
			total: stored.total,
			blocked,
		};
	}
}
