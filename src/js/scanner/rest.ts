/**
 * Minimal client for the plugin's REST API: cookie authentication with the
 * wp_rest nonce, JSON in and out, WP_Error responses turned into RestError.
 */

/**
 * WordPress dependencies
 */
import { __, sprintf } from '@wordpress/i18n';

export class RestError extends Error {
	readonly code: string;
	readonly status: number;
	/** The parsed response body, e.g. a 429 claim's retry_after. */
	readonly body: unknown;
	/** Retry-After header in seconds, or 0. */
	readonly retryAfter: number;

	constructor(
		message: string,
		code: string,
		status: number,
		body: unknown = null,
		retryAfter = 0
	) {
		super( message );
		this.name = 'RestError';
		this.code = code;
		this.status = status;
		this.body = body;
		this.retryAfter = retryAfter;
	}
}

export interface RestResponse< T > {
	data: T;
	/** X-WP-Total, for collections. */
	total: number | null;
}

export interface RestClient {
	get: < T >(
		path: string,
		query?: Record< string, string | number >,
		signal?: AbortSignal
	) => Promise< RestResponse< T > >;
	post: < T >(
		path: string,
		body: unknown,
		signal?: AbortSignal
	) => Promise< RestResponse< T > >;
}

/**
 * URL of an endpoint under the namespace root.
 *
 * Works with pretty permalinks (".../wp-json/accessus/v1/") and plain ones
 * ("...?rest_route=/accessus/v1/").
 *
 * @param root  Namespace root URL, ending in "/".
 * @param path  Path under the namespace, e.g. "scan/token".
 * @param query Query parameters.
 * @return URL.
 */
export function endpoint(
	root: string,
	path: string,
	query: Record< string, string | number > = {}
): string {
	const url = root + path;
	const search = new URLSearchParams(
		Object.entries( query ).map( ( [ key, value ] ) => [
			key,
			String( value ),
		] )
	).toString();
	if ( ! search ) {
		return url;
	}
	return url + ( url.includes( '?' ) ? '&' : '?' ) + search;
}

/**
 * Create a REST client.
 *
 * @param root      Namespace root URL, ending in "/".
 * @param nonce     wp_rest nonce.
 * @param fetchImpl fetch() to use.
 * @return Client.
 */
export function createRestClient(
	root: string,
	nonce: string,
	fetchImpl: typeof fetch = ( ...args ) => window.fetch( ...args )
): RestClient {
	async function request< T >(
		method: 'GET' | 'POST',
		url: string,
		body?: unknown,
		signal?: AbortSignal
	): Promise< RestResponse< T > > {
		const headers: Record< string, string > = {
			Accept: 'application/json',
			'X-WP-Nonce': nonce,
		};
		if ( body !== undefined ) {
			headers[ 'Content-Type' ] = 'application/json';
		}

		const response = await fetchImpl( url, {
			method,
			credentials: 'same-origin',
			headers,
			body: body === undefined ? undefined : JSON.stringify( body ),
			signal,
		} );

		let data: unknown = null;
		try {
			data = await response.json();
		} catch {
			data = null;
		}

		if ( ! response.ok ) {
			const error = ( data ?? {} ) as {
				code?: unknown;
				message?: unknown;
			};
			throw new RestError(
				typeof error.message === 'string' && error.message
					? error.message
					: sprintf(
							/* translators: %d: HTTP status code. */
							__( 'The request failed (HTTP %d).', 'accessus' ),
							response.status
						),
				typeof error.code === 'string' ? error.code : 'http_error',
				response.status,
				data,
				Number( response.headers.get( 'Retry-After' ) ) || 0
			);
		}

		const total = response.headers.get( 'X-WP-Total' );
		return {
			data: data as T,
			total: total === null ? null : Number( total ),
		};
	}

	return {
		get: ( path, query, signal ) =>
			request( 'GET', endpoint( root, path, query ), undefined, signal ),
		post: ( path, body, signal ) =>
			request( 'POST', endpoint( root, path ), body, signal ),
	};
}
