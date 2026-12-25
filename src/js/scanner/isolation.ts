/**
 * Works out how the scanning page is cross-origin isolated, so POST /scan/token
 * can ask for a scan frame with matching headers
 * (docs/dev/spikes/m0-14-framing-popup-isolation.md §4):
 *
 * - WordPress 7.1 isolates block-editor screens with Document-Isolation-Policy.
 * - Older setups use COOP + COEP; some send both.
 *
 * A page can't read its own response headers, so an isolated page asks for
 * them again with a same-origin HEAD request.
 */

/**
 * Internal dependencies
 */
import type { Isolation } from './constants';

/**
 * Isolation mode from the scanning page's response headers.
 *
 * @param headers Response headers of the scanning page.
 * @return Mode. "dip" when neither header is visible (WordPress 7.1's default).
 */
export function isolationFromHeaders( headers: Headers ): Isolation {
	const dip = /^\s*isolate-/i.test(
		headers.get( 'document-isolation-policy' ) ?? ''
	);
	const coep = /^\s*(require-corp|credentialless)/i.test(
		headers.get( 'cross-origin-embedder-policy' ) ?? ''
	);
	if ( dip && coep ) {
		return 'both';
	}
	return coep ? 'coep' : 'dip';
}

/**
 * Isolation mode of the page in this window.
 *
 * @param win       Window of the scanning page.
 * @param fetchImpl fetch() to use.
 * @return Mode; "none" without a request when the page isn't isolated.
 */
export async function detectIsolation(
	win: Window,
	fetchImpl: typeof fetch = ( ...args ) => win.fetch( ...args )
): Promise< Isolation > {
	if ( win.crossOriginIsolated !== true ) {
		return 'none';
	}
	try {
		const response = await fetchImpl( win.location.href, {
			method: 'HEAD',
			credentials: 'same-origin',
			cache: 'no-store',
		} );
		return isolationFromHeaders( response.headers );
	} catch {
		return 'dip';
	}
}
