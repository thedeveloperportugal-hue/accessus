/**
 * The dashboard API (Rest\DashboardController).
 */

/**
 * Internal dependencies
 */
import type { RestClient } from '../scanner/rest';

/** The site's totals (Repository\SnapshotRepository::COUNTS). */
export interface Totals {
	pages: number;
	scanned: number;
	clean: number;
	open_issues: number;
	critical: number;
	high: number;
	medium: number;
	low: number;
	dismissed: number;
	preliminary: number;
	site_wide: number;
}

/** A rule in the top list: pages with it open × the severity's weight. */
export interface TopRule {
	rule_id: string;
	severity: number;
	pages: number;
	issues: number;
	impact: number;
}

export interface RunSummary {
	id: number;
	mode: string;
	/** running, paused, done or cancelled. */
	state: string;
	total: number;
	done: number;
	failed: number;
	started_at: string | null;
	finished_at: string | null;
}

/** GET /dashboard. */
export interface Summary {
	totals: Totals;
	preliminary: { issues: number; pages: number; critical: number };
	top: TopRule[];
	last_scan: { run: RunSummary | null; page_scan: string | null };
	computed_at: string;
}

export interface DashboardApi {
	summary: ( signal?: AbortSignal ) => Promise< Summary >;
}

/**
 * The API over the REST client.
 *
 * @param rest REST client.
 * @return API.
 */
export function restDashboardApi( rest: RestClient ): DashboardApi {
	return {
		summary: async ( signal ) =>
			( await rest.get< Summary >( 'dashboard', {}, signal ) ).data,
	};
}
