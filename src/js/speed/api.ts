/**
 * The page speed API (Rest\SpeedController) and the scan token it needs.
 */

/**
 * Internal dependencies
 */
import type { RestClient } from '../scanner/rest';
import type { Audit, Check, Metrics } from './constants';

/** GET /speed. */
export interface Overview {
	/** The site's home page. */
	home: string;
	/** Whether pages other than the home page may be checked. */
	any_page: boolean;
	/** Checks kept per page. */
	history: number;
	/** Each page's latest check, newest first. */
	pages: Check[];
}

export interface SpeedApi {
	overview: ( signal?: AbortSignal ) => Promise< Overview >;
	history: ( url: string, signal?: AbortSignal ) => Promise< Check[] >;
	/** A URL that loads the page as a logged-out visitor (POST /scan/token). */
	scanUrl: ( url: string, signal?: AbortSignal ) => Promise< string >;
	save: (
		url: string,
		metrics: Metrics,
		audits: Audit[],
		signal?: AbortSignal
	) => Promise< Check >;
}

/**
 * The API over the REST client.
 *
 * @param rest REST client.
 * @return API.
 */
export function restSpeedApi( rest: RestClient ): SpeedApi {
	return {
		overview: async ( signal ) =>
			( await rest.get< Overview >( 'speed', {}, signal ) ).data,
		history: async ( url, signal ) =>
			( await rest.get< Check[] >( 'speed/history', { url }, signal ) )
				.data,
		scanUrl: async ( url, signal ) =>
			(
				await rest.post< { scan_url: string } >(
					'scan/token',
					{ url },
					signal
				)
			).data.scan_url,
		save: async ( url, metrics, audits, signal ) =>
			(
				await rest.post< Check >(
					'speed/results',
					{ url, metrics, audits },
					signal
				)
			).data,
	};
}
