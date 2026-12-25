/**
 * How long the browser may keep the site's own files: their Cache-Control
 * (or Expires), read with a HEAD request each. Other sites' headers can't be
 * read, and they aren't the site's to change.
 */

/**
 * Internal dependencies
 */
import type { CacheInfo, ResourceInfo } from './audits';

/** Most files asked about. */
export const MAX_CACHE_CHECKS = 20;

/** Requests at once. */
const AT_ONCE = 4;

/**
 * Seconds a response may be kept, from its headers.
 *
 * @param headers Response headers.
 * @param now     Time now, in ms, when the response has no Date.
 * @return Seconds; 0 for no-store or no-cache; null when the headers don't say.
 */
export function maxAge( headers: Headers, now = Date.now() ): number | null {
	const control = ( headers.get( 'cache-control' ) ?? '' ).toLowerCase();
	if ( /(?:^|,)\s*(?:no-store|no-cache)\b/.test( control ) ) {
		return 0;
	}
	const match = /(?:^|,)\s*max-age\s*=\s*"?(\d+)/.exec( control );
	if ( match ) {
		return Number( match[ 1 ] );
	}
	const expires = headers.get( 'expires' );
	if ( expires !== null ) {
		const at = Date.parse( expires );
		if ( Number.isNaN( at ) ) {
			return 0;
		}
		const date = Date.parse( headers.get( 'date' ) ?? '' );
		return Math.max(
			0,
			Math.round( ( at - ( Number.isNaN( date ) ? now : date ) ) / 1000 )
		);
	}
	return null;
}

/**
 * The site's own scripts, stylesheets, images and fonts, largest first.
 *
 * @param resources The page's files.
 * @return URLs, at most MAX_CACHE_CHECKS.
 */
export function cacheCandidates( resources: ResourceInfo[] ): string[] {
	const urls: string[] = [];
	for ( const resource of [ ...resources ].sort(
		( a, b ) => b.bytes - a.bytes
	) ) {
		if (
			resource.sameOrigin &&
			resource.type !== 'other' &&
			resource.status < 400 &&
			! urls.includes( resource.url )
		) {
			urls.push( resource.url );
		}
		if ( urls.length >= MAX_CACHE_CHECKS ) {
			break;
		}
	}
	return urls;
}

/**
 * Ask for each file's headers.
 *
 * @param urls      Files on this site.
 * @param fetchImpl fetch().
 * @param signal    Cancels the requests.
 * @return What each says; files that didn't answer are left out.
 */
export async function cacheHeaders(
	urls: string[],
	fetchImpl: typeof fetch = ( ...args ) => window.fetch( ...args ),
	signal?: AbortSignal
): Promise< CacheInfo[] > {
	const results: CacheInfo[] = [];
	const queue = [ ...urls ];
	const worker = async () => {
		for (
			let url = queue.shift();
			url !== undefined;
			url = queue.shift()
		) {
			try {
				const response = await fetchImpl( url, {
					method: 'HEAD',
					credentials: 'omit',
					cache: 'no-store',
					signal,
				} );
				if ( response.ok ) {
					results.push( { url, maxAge: maxAge( response.headers ) } );
				}
			} catch ( error ) {
				if ( signal?.aborted ) {
					throw error;
				}
			}
		}
	};
	await Promise.all(
		Array.from( { length: Math.min( AT_ONCE, urls.length ) }, worker )
	);
	return urls.flatMap( ( url ) => results.filter( ( r ) => r.url === url ) );
}
