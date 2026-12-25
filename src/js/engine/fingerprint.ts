/**
 * Issue and content fingerprints. Specification: docs/dev/fingerprinting.md.
 * Must stay byte-identical with src/Fingerprint/Fingerprint.php; the shared
 * vectors in tests/fixtures/fingerprint/vectors.json check both.
 */

/**
 * Internal dependencies
 */
import { sha256 } from './sha256';

const WS = '[ \\t\\n\\r\\f]';
const ATTR_VALUE = `("[^"]*"|'[^']*'|[^ \\t\\n\\r\\f>]+)`;

const COMMENT = /<!--[\s\S]*?-->/g;
const STYLE_ATTR = new RegExp(
	`${ WS }+style${ WS }*=${ WS }*${ ATTR_VALUE }`,
	'gi'
);
const NONCE_ATTR = new RegExp(
	`${ WS }+(?:nonce|data-nonce|data-wp-nonce)${ WS }*=${ WS }*${ ATTR_VALUE }`,
	'gi'
);
const INPUT_TAG = /<input\b[^>]*>/gi;
const NONCE_NAME = new RegExp(
	`${ WS }name${ WS }*=${ WS }*["']?[^"' \\t\\n\\r\\f>]*nonce`,
	'i'
);
const VALUE_ATTR = new RegExp(
	`${ WS }+value${ WS }*=${ WS }*${ ATTR_VALUE }`,
	'i'
);
const VOLATILE_PARAM =
	/([?&](?:amp;)?(?:_wpnonce|_ajax_nonce|nonce|ver|cb|ts|timestamp|_t|rand)=)[^&"' \t\n\r\f>#]*/gi;
const DATA_ATTR = new RegExp(
	`${ WS }+data-[\\w-]+${ WS }*=${ WS }*${ ATTR_VALUE }`,
	'gi'
);
const ID_LIKE_ATTR = new RegExp(
	`(${ WS }+(id|for|name|headers|class|aria-[\\w-]+|data-[\\w-]+|href)${ WS }*=${ WS }*)${ ATTR_VALUE }`,
	'gi'
);
const UUID = /[0-9a-f]{8}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{12}/gi;
const GENERATED_SUFFIX = /([-_])(?:\d{3,}|(?=[0-9a-f]*\d)[0-9a-f]{6,})$/i;
const SELECTOR_TOKEN =
	/([#.][A-Za-z0-9_-]*?[-_])(?:\d{3,}|(?=[0-9a-f]*\d)[0-9a-f]{6,})(?![A-Za-z0-9_-])/gi;
const NTH = /:nth-(child|of-type)\(\d+\)/gi;
const RAW_TEXT_ELEMENTS =
	/<(script|style|noscript)\b[^>]*>[\s\S]*?<\/\1[ \t\n\r\f]*>/gi;
// ASCII whitespace only, like PHP trim( $s, " \t\n\r\f" ); String.prototype.trim() would
// also strip Unicode spaces such as U+00A0.
const TRIM_ASCII = /^[ \t\n\r\f]+|[ \t\n\r\f]+$/g;
const ISO_DATETIME =
	/\b\d{4}-\d{2}-\d{2}T\d{2}:\d{2}(?::\d{2}(?:\.\d+)?)?(?:Z|[+-]\d{2}:?\d{2})?\b/g;

/**
 * Remove surrounding quotes from an attribute value.
 *
 * @param value Raw value, possibly quoted.
 * @return Unquoted value.
 */
const unquote = ( value: string ) =>
	/^(["']).*\1$/s.test( value ) ? value.slice( 1, -1 ) : value;

/**
 * Whether a data-* value looks random (spec §1.5).
 *
 * @param value Unquoted value.
 * @return True when random-looking.
 */
export function isRandomLooking( value: string ): boolean {
	return (
		/^(?=.*\d)[0-9a-f]{6,}$/i.test( value ) ||
		/^\d{4,}$/.test( value ) ||
		/^(?=.*\d)(?=.*[a-z])[a-z0-9_-]{8,}$/i.test( value )
	);
}

/**
 * Normalize generated ID tokens in an attribute value (spec §1.6).
 *
 * @param value Unquoted value.
 * @return Normalized value.
 */
export function normalizeIdTokens( value: string ): string {
	return value
		.replace( UUID, '#uuid' )
		.split( /([ \t\n\r\f]+)/ )
		.map( ( token ) => token.replace( GENERATED_SUFFIX, '$1#' ) )
		.join( '' );
}

/**
 * Attribute normalization shared by snippets and content (spec §1).
 *
 * @param html HTML.
 * @return Normalized HTML.
 */
export function normalizeAttributes( html: string ): string {
	return html
		.replace( STYLE_ATTR, '' )
		.replace( NONCE_ATTR, '' )
		.replace( INPUT_TAG, ( tag ) =>
			NONCE_NAME.test( tag ) ? tag.replace( VALUE_ATTR, '' ) : tag
		)
		.replace( VOLATILE_PARAM, '$1' )
		.replace( DATA_ATTR, ( attr, value: string ) =>
			isRandomLooking( unquote( value ) ) ? '' : attr
		)
		.replace(
			ID_LIKE_ATTR,
			( attr, prefix: string, name: string, value: string ) => {
				const inner = unquote( value );
				if (
					name.toLowerCase() === 'href' &&
					! inner.startsWith( '#' )
				) {
					return attr;
				}
				const quote = value.length > inner.length ? value[ 0 ] : '';
				return `${ prefix }${ quote }${ normalizeIdTokens( inner ) }${ quote }`;
			}
		);
}

/**
 * Collapse whitespace (spec §2.3).
 *
 * @param html HTML.
 * @return Collapsed HTML.
 */
const collapse = ( html: string ) =>
	html
		.replace( /[ \t\n\r\f]+/g, ' ' )
		.replace( /> </g, '><' )
		.replace( TRIM_ASCII, '' );

/**
 * Normalize an element's outer HTML (spec §2).
 *
 * @param html Outer HTML.
 * @return Normalized snippet.
 */
export function normalizeSnippet( html: string ): string {
	return collapse( normalizeAttributes( html.replace( COMMENT, '' ) ) );
}

/**
 * Hash of a normalized snippet.
 *
 * @param html Outer HTML.
 * @return SHA-256 hex.
 */
export function snippetHash( html: string ): string {
	return sha256( normalizeSnippet( html ) );
}

/**
 * Normalize a CSS selector for hashing (spec §3).
 *
 * @param selector Selector.
 * @return Normalized selector.
 */
export function normalizeSelector( selector: string ): string {
	return selector
		.replace( UUID, '#uuid' )
		.replace( SELECTOR_TOKEN, '$1#' )
		.replace( NTH, ':nth-$1(n)' )
		.replace( /[ \t\n\r\f]+/g, ' ' )
		.replace( TRIM_ASCII, '' );
}

/**
 * Issue fingerprint (spec §4).
 *
 * @param issue              Issue fields.
 * @param issue.rule_id      Rule ID.
 * @param issue.landmark     Landmark role.
 * @param issue.selector     Selector (raw).
 * @param issue.snippet_hash Snippet hash.
 * @param occurrence         Earlier identical issues on the page.
 * @return SHA-256 hex.
 */
export function issueFingerprint(
	issue: {
		rule_id: string;
		landmark: string;
		selector: string;
		snippet_hash: string;
	},
	occurrence: number
): string {
	return sha256(
		[
			issue.rule_id,
			issue.landmark,
			normalizeSelector( issue.selector ),
			issue.snippet_hash,
			String( occurrence ),
		].join( '|' )
	);
}

/**
 * Normalize page content (spec §5).
 *
 * @param html Page HTML.
 * @return Normalized content.
 */
export function normalizeContent( html: string ): string {
	return collapse(
		normalizeAttributes(
			html.replace( COMMENT, '' ).replace( RAW_TEXT_ELEMENTS, '' )
		).replace( ISO_DATETIME, '#datetime' )
	);
}

/**
 * Content fingerprint of a page HTML string (spec §5).
 *
 * @param html Page HTML.
 * @return SHA-256 hex.
 */
export function contentFingerprintOf( html: string ): string {
	return sha256( normalizeContent( html ) );
}

/**
 * Content fingerprint of a document's body, excluding the given elements and
 * script/style/noscript (spec §5, browser input).
 *
 * @param doc     Document.
 * @param exclude Selectors to remove before hashing.
 * @return SHA-256 hex.
 */
export function contentFingerprint(
	doc: Document,
	exclude: readonly string[]
): string {
	const body = doc.body.cloneNode( true ) as HTMLElement;
	body.querySelectorAll(
		[ ...exclude, 'script', 'style', 'noscript' ].join( ', ' )
	).forEach( ( el ) => el.remove() );
	return contentFingerprintOf( body.outerHTML );
}
