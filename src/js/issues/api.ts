/**
 * The issues list API (Rest\IssueListController).
 */

/**
 * Internal dependencies
 */

import type { RestClient } from '../scanner/rest';

/** One row of GET /issue-list: a page issue or a template-level group. */
export interface ListRow {
	kind: 'issue' | 'group';
	id: number;
	rule_id: string;
	severity: number;
	type: string;
	scope: 'page' | 'template';
	state: string;
	/** 1 for a page issue; the group's page count. */
	pages: number;
	url_id: number;
	url: string;
	post_type: string;
	landmark: string;
	/** Raw HTML from the page: render as text only. */
	snippet: string;
	viewport: string;
	reopen_reason: string;
	last_seen: string | null;
	/** A fix that's off could help (M2-18). */
	fix_available: boolean;
	/** The same across scans, unlike the ID (docs/dev/fingerprinting.md). */
	fingerprint: string;
}

export type SortColumn = 'severity' | 'pages' | 'state' | 'last_seen';

export interface ListQuery {
	rule_id?: string;
	severity?: number;
	type?: string;
	scope?: string;
	state?: string;
	post_type?: string;
	wcag?: string;
	confidence?: string;
	group_id?: number;
	orderby: SortColumn;
	order: 'asc' | 'desc';
	page: number;
	per_page: number;
}

export interface ListApi {
	list: (
		query: ListQuery,
		signal?: AbortSignal
	) => Promise< { rows: ListRow[]; total: number } >;
}

/**
 * A query without its empty filters.
 *
 * @param query Query.
 * @return Parameters.
 */
function parameters(
	query: Partial< ListQuery >
): Record< string, string | number > {
	const params: Record< string, string | number > = {};
	for ( const [ key, value ] of Object.entries( query ) ) {
		if ( value !== undefined && value !== '' ) {
			params[ key ] = value;
		}
	}
	return params;
}

/**
 * The API over the REST client. Empty filters are left out of the query.
 *
 * @param rest REST client.
 * @return API.
 */
export function restListApi( rest: RestClient ): ListApi {
	return {
		list: async ( query, signal ) => {
			const response = await rest.get< ListRow[] >(
				'issue-list',
				parameters( query ),
				signal
			);
			return {
				rows: response.data,
				total: response.total ?? response.data.length,
			};
		},
	};
}
