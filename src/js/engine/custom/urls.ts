/**
 * URL helpers for link and media rules. Nothing here fetches anything.
 */

/**
 * Parse an href/src against the document's base URL.
 *
 * @param value Attribute value.
 * @param doc   Document.
 * @return URL, or null when it doesn't parse.
 */
export function parseUrl( value: string | null, doc: Document ): URL | null {
	if ( value === null ) {
		return null;
	}
	try {
		return new URL( value.trim(), doc.baseURI );
	} catch {
		return null;
	}
}

/**
 * Lower-case file extension of a URL's path ("" when there is none).
 * Query strings and fragments are ignored: "report.PDF?v=2#p3" → "pdf".
 *
 * @param value Attribute value.
 * @param doc   Document.
 * @return Extension without the dot.
 */
export function fileExtension( value: string | null, doc: Document ): string {
	const url = parseUrl( value, doc );
	if ( ! url || ! /^(https?|ftp|file):$/.test( url.protocol ) ) {
		return '';
	}
	let name = url.pathname.split( '/' ).pop() ?? '';
	try {
		name = decodeURIComponent( name );
	} catch {
		// Keep the encoded name.
	}
	const dot = name.lastIndexOf( '.' );
	return dot > 0 ? name.slice( dot + 1 ).toLowerCase() : '';
}

/**
 * File name of a URL's path without the extension ("hero-banner.jpg" → "hero-banner").
 *
 * @param value Attribute value.
 * @param doc   Document.
 * @return Base name, lower case.
 */
export function fileBaseName( value: string | null, doc: Document ): string {
	const url = parseUrl( value, doc );
	const name = ( url?.pathname.split( '/' ).pop() ?? '' ).toLowerCase();
	let decoded = name;
	try {
		decoded = decodeURIComponent( name );
	} catch {
		// Keep the encoded name.
	}
	const dot = decoded.lastIndexOf( '.' );
	return dot > 0 ? decoded.slice( 0, dot ) : decoded;
}

/** Hosts that serve video players in iframes. */
export const VIDEO_HOSTS = [
	'youtube.com',
	'youtube-nocookie.com',
	'youtu.be',
	'vimeo.com',
	'player.vimeo.com',
	'dailymotion.com',
	'wistia.com',
	'wistia.net',
	'videopress.com',
	'loom.com',
	'ted.com',
	'tiktok.com',
];

/** Hosts that serve audio players in iframes. */
export const AUDIO_HOSTS = [ 'soundcloud.com', 'spotify.com', 'mixcloud.com' ];

/**
 * Whether a URL's host is one of the hosts or a subdomain of one.
 *
 * @param value Attribute value.
 * @param doc   Document.
 * @param hosts Hosts.
 * @return True on a match.
 */
export function isHost(
	value: string | null,
	doc: Document,
	hosts: readonly string[]
): boolean {
	const host = parseUrl( value, doc )?.hostname.toLowerCase() ?? '';
	return hosts.some( ( h ) => host === h || host.endsWith( `.${ h }` ) );
}
