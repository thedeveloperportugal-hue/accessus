/**
 * What the highlighter reads: a page's open issues (Rest\IssuesController),
 * and, for dogfooding, where it sends false-positive reports.
 */

/**
 * Internal dependencies
 */
import type { RestClient } from '../scanner/rest';

/** An issue as GET /issues returns it. */
export interface PageIssue {
	id: number;
	url_id: number;
	rule_id: string;
	/** A fix that's off could help (M2-18). */
	fix_available?: boolean;
	type: string;
	severity: number;
	state: string;
	viewport: string;
	selector: string;
	ancestry: string;
	/** axe's XPath (M1-20); older servers don't send it. */
	xpath?: string;
	/** Raw HTML from the page: render as text only. */
	snippet: string;
	landmark: string;
	/** Selector of the landmark the issue is in (M1-20). */
	landmark_selector?: string;
	reopen_reason: string;
}

/** Most issues read for one page. */
export const MAX_ISSUES = 100;

export interface HighlighterApi {
	/** One issue, or null when it doesn't exist. */
	issue: ( id: number ) => Promise< PageIssue | null >;
	/** The URL row of a page, or null when it was never scanned (even if listed). */
	urlId: ( pageUrl: string ) => Promise< number | null >;
	/** Open issues of a URL (up to MAX_ISSUES), and how many there are. */
	issues: (
		urlId: number
	) => Promise< { issues: PageIssue[]; total: number } >;
	/** How many open issues a URL has. */
	count: ( urlId: number ) => Promise< number >;
	/** Report an issue as a false positive (dogfooding, M1-21). */
	reportFalsePositive: ( issueId: number, note: string ) => Promise< void >;
}

/**
 * The API over the REST client.
 *
 * @param rest REST client.
 * @return API.
 */
export function restHighlighterApi( rest: RestClient ): HighlighterApi {
	return {
		issue: async ( id ) => {
			try {
				return ( await rest.get< PageIssue >( `issues/${ id }` ) ).data;
			} catch ( error ) {
				if ( ( error as { status?: number } ).status === 404 ) {
					return null;
				}
				throw error;
			}
		},
		urlId: async ( pageUrl ) => {
			const [ row ] = (
				await rest.get<
					Array< { id: number; last_scan_at: string | null } >
				>( 'urls', {
					url: pageUrl,
					per_page: 1,
				} )
			).data;
			// Published pages are in the inventory before their first scan.
			return row?.last_scan_at ? row.id : null;
		},
		count: async ( urlId ) => {
			const response = await rest.get< PageIssue[] >( 'issues', {
				url_id: urlId,
				state: 'open',
				per_page: 1,
			} );
			return response.total ?? response.data.length;
		},
		reportFalsePositive: async ( issueId, note ) => {
			await rest.post( 'false-positives', { issue_id: issueId, note } );
		},
		issues: async ( urlId ) => {
			const response = await rest.get< PageIssue[] >( 'issues', {
				url_id: urlId,
				state: 'open',
				per_page: MAX_ISSUES,
				orderby: 'severity',
				order: 'asc',
			} );
			return {
				issues: response.data,
				total: response.total ?? response.data.length,
			};
		},
	};
}
