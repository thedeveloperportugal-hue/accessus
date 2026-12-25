/**
 * Scan steps backed by the REST API and a real frame, shared by the "Scan a
 * URL" screen and the block editor.
 */

/**
 * Internal dependencies
 */
import { injectEngine, openScanFrame } from './frame';
import { detectIsolation } from './isolation';
import type { RestClient } from './rest';
import type { IngestSummary, ScanDeps, StoredIssue } from './scan';

/** Printed by PHP for each screen that scans. */
export interface ScannerConfig {
	/** Namespace root URL, ending in /accessus/v1/ (or ?rest_route=/accessus/v1/). */
	restUrl: string;
	nonce: string;
	engineUrl: string;
	timeoutMs: number;
}

/**
 * Collaborators backed by the REST API and a real frame.
 *
 * @param config Screen config.
 * @param rest   REST client.
 * @return Dependencies for scanUrl().
 */
export function browserDeps(
	config: ScannerConfig,
	rest: RestClient
): ScanDeps {
	// Detected once per page load, starting now so the first scan doesn't
	// wait for it (in an isolated editor it's a request for the page).
	const isolation = detectIsolation( window );

	return {
		mintToken: async ( url, signal ) => {
			return (
				await rest.post< { scan_url: string } >(
					'scan/token',
					{ url, isolation: await isolation },
					signal
				)
			).data;
		},
		openFrame: ( scanLink, viewport, signal ) =>
			openScanFrame(
				scanLink,
				viewport,
				config.timeoutMs,
				document.body,
				signal
			),
		loadEngine: ( frame ) =>
			injectEngine( frame, config.engineUrl, config.timeoutMs ),
		postResults: async ( payload, signal ) =>
			(
				await rest.post< IngestSummary >(
					'scan/results',
					payload,
					signal
				)
			).data,
		listIssues: async ( urlId, viewport, signal ) => {
			const response = await rest.get< StoredIssue[] >(
				'issues',
				{
					url_id: urlId,
					viewport,
					per_page: 100,
					orderby: 'severity',
					order: 'asc',
				},
				signal
			);
			return {
				issues: response.data,
				total: response.total ?? response.data.length,
			};
		},
	};
}
