/**
 * Stored results for a URL: its passed-checks score and open issues. Used to
 * show the last scan when the editor opens, and after each scan.
 */

/**
 * Internal dependencies
 */
import { browserDeps } from '../scanner/deps';
import type { ScannerConfig } from '../scanner/deps';
import type { RestClient } from '../scanner/rest';
import { scanUrl } from '../scanner/scan';
import type { CheckScore, ScanOutcome, StoredIssue } from '../scanner/scan';
import type { IssueCounts, PageResult, RunScan } from './controller';

/** Response of GET /urls/{id}/score. */
interface ScoreResponse extends CheckScore {
	scanned_at: string | null;
}

/** Open issues on one page of results. */
export const PER_PAGE = 100;

/**
 * Open issues for a URL, most severe first, with counts by type.
 *
 * @param rest   REST client.
 * @param urlId  URL ID.
 * @param signal Cancellation signal.
 * @return First page, total and counts.
 */
export async function openIssues(
	rest: RestClient,
	urlId: number,
	signal?: AbortSignal
): Promise< { issues: StoredIssue[]; total: number; counts: IssueCounts } > {
	const query = {
		url_id: urlId,
		viewport: 'desktop',
		state: 'open',
	};
	const response = await rest.get< StoredIssue[] >(
		'issues',
		{ ...query, per_page: PER_PAGE, orderby: 'severity', order: 'asc' },
		signal
	);
	const issues = response.data;
	const total = response.total ?? issues.length;

	let counts: IssueCounts;
	if ( issues.length >= total ) {
		const problems = issues.filter(
			( i ) => i.type === 'violation'
		).length;
		counts = { problems, needsReview: issues.length - problems };
	} else {
		// More than one page: count violations on the server.
		const violations = await rest.get< StoredIssue[] >(
			'issues',
			{ ...query, type: 'violation', per_page: 1 },
			signal
		);
		const problems = violations.total ?? 0;
		counts = { problems, needsReview: total - problems };
	}
	return { issues, total, counts };
}

/**
 * The last stored results for a URL.
 *
 * @param rest   REST client.
 * @param url    Page URL.
 * @param signal Cancellation signal.
 * @return Results, or null when the URL was never scanned.
 */
export async function loadStoredResults(
	rest: RestClient,
	url: string,
	signal?: AbortSignal
): Promise< PageResult | null > {
	const urls = await rest.get< Array< { id: number } > >(
		'urls',
		{ url, per_page: 1 },
		signal
	);
	const urlId = urls.data[ 0 ]?.id;
	if ( ! urlId ) {
		return null;
	}
	const [ score, open ] = await Promise.all( [
		rest.get< ScoreResponse >(
			`urls/${ urlId }/score`,
			{ viewport: 'desktop' },
			signal
		),
		openIssues( rest, urlId, signal ),
	] );
	if ( ! score.data.scanned_at ) {
		return null;
	}
	const { scanned_at: scannedAt, ...checks } = score.data;
	return {
		...open,
		score: {
			applicable: checks.applicable,
			passed: checks.passed,
			failed: checks.failed,
			score: checks.score,
		},
		scannedAt,
		source: 'stored',
		url,
	};
}

/**
 * Results of a scan that just finished.
 *
 * @param outcome Scan outcome (issues listed with state=open).
 * @return Results.
 */
export function scanResult(
	outcome: ScanOutcome & { counts: IssueCounts }
): PageResult {
	return {
		issues: outcome.issues,
		total: outcome.total,
		counts: outcome.counts,
		score: outcome.summary.score ?? null,
		source: 'scan',
		url: outcome.url,
		blocked: outcome.blocked,
	};
}

/**
 * A scan of a post at desktop width, with its open issues and their counts,
 * as the block editor and the Classic editor run it.
 *
 * @param config Scanner config.
 * @param rest   REST client.
 * @return Runs a scan.
 */
export function desktopScan(
	config: ScannerConfig,
	rest: RestClient
): RunScan {
	const deps = browserDeps( config, rest );
	return async ( url, signal, onStatus ) => {
		let counts: IssueCounts = { problems: 0, needsReview: 0 };
		const outcome = await scanUrl(
			url,
			'desktop',
			{
				...deps,
				onStatus,
				// Open issues only, with counts by type.
				listIssues: async ( urlId, _viewport, listSignal ) => {
					const open = await openIssues( rest, urlId, listSignal );
					counts = open.counts;
					return open;
				},
			},
			signal
		);
		return scanResult( { ...outcome, counts } );
	};
}
