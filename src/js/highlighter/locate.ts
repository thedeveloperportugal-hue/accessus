/**
 * Finding an issue's element on the page (M1-19, M1-20). Pages change between
 * the scan and now (builders regenerate IDs, content moves), so the stored
 * selector is tried first and then, in order:
 *
 * 1. selector: the scan's CSS selector (often an #id)
 * 2. ancestry: axe's structural path (nth-child, no IDs)
 * 3. xpath: axe's XPath
 * 4. snippet: an element of the same tag whose HTML matches the snippet,
 *    inside the issue's landmark (or the whole page)
 *
 * A match from 2–4 must also look like the stored snippet, compared with
 * volatile markup and every ID removed, so a position that now holds another
 * element isn't taken for it. A selector match only needs the same tag: the
 * selector names that element, even if its markup changed since.
 */

/**
 * Internal dependencies
 */
import { normalizeSnippet } from '../engine/fingerprint';
import type { PageIssue } from './api';

/** Our own UI, never a match. */
const OWN_UI = '[data-accessus-ui], #wpadminbar';

/** How an element was found. */
export type Strategy = 'selector' | 'ancestry' | 'xpath' | 'snippet';

export interface Located {
	element: Element;
	via: Strategy;
}

/** Attributes that hold or point at IDs. */
const ID_ATTRS =
	/\s(?:id|for|headers|aria-(?:labelledby|describedby|controls|owns|activedescendant|details|errormessage|flowto))=("[^"]*"|'[^']*'|[^\s>]+)/gi;

/** In-page links point at IDs too. */
const FRAGMENT_HREF = /(\shref=)(["'])#[^"']*\2/gi;

/** A trailing ellipsis from trimming (ours or axe's). */
const TRIMMED = /(?:…|\.\.\.)$/;

/**
 * Snippet HTML for comparing elements across renders: the fingerprint
 * normalization (fingerprinting.md §1–2), with ID attributes and in-page
 * link targets removed and a trim marker dropped.
 *
 * @param html HTML.
 * @return Comparable text.
 */
export function comparable( html: string ): string {
	return normalizeSnippet( html.replace( TRIMMED, '' ) )
		.replace( ID_ATTRS, '' )
		.replace( FRAGMENT_HREF, '$1$2#$2' );
}

/**
 * The tag name a snippet starts with, or ''.
 *
 * @param snippet Snippet.
 * @return Lower-case tag.
 */
export function snippetTag( snippet: string ): string {
	return (
		/^\s*<([a-z][a-z0-9-]*)/i.exec( snippet )?.[ 1 ]?.toLowerCase() ?? ''
	);
}

/**
 * A pattern for a snippet. axe shortens long attribute values to their start
 * and "..." (alt="This chart compares ..."), so such a value matches any
 * value that starts the same way; the snippet as a whole matches a prefix.
 *
 * @param snippet Stored snippet.
 * @return Pattern, or null for an empty snippet.
 */
export function snippetPattern( snippet: string ): RegExp | null {
	const want = comparable( snippet );
	if ( '' === want ) {
		return null;
	}
	const escaped = want
		.replace( /[.*+?^${}()|[\]\\]/g, '\\$&' )
		.replace( /\\\.\\\.\\\.(["'])/g, '[^"\']*$1' );
	return new RegExp( `^${ escaped }` );
}

/**
 * Whether an element still looks like the stored snippet.
 *
 * @param element Element.
 * @param snippet Stored snippet.
 * @return True when its HTML starts like the snippet.
 */
export function looksLike( element: Element, snippet: string ): boolean {
	return (
		snippetPattern( snippet )?.test( comparable( element.outerHTML ) ) ??
		false
	);
}

/**
 * One element by CSS selector, or null (bad selectors included). Selectors
 * through frames or shadow roots (" >>> ") can't be followed here.
 *
 * @param root     Where to look.
 * @param selector Selector.
 * @return Element.
 */
function bySelector( root: ParentNode, selector: string ): Element | null {
	if ( ! selector || selector.includes( '>>>' ) ) {
		return null;
	}
	try {
		return root.querySelector( selector );
	} catch {
		return null;
	}
}

/**
 * One element by XPath, or null.
 *
 * @param doc   Document.
 * @param xpath XPath.
 * @return Element.
 */
function byXpath( doc: Document, xpath: string ): Element | null {
	if ( ! xpath || xpath.includes( '>>>' ) ) {
		return null;
	}
	try {
		const node = doc.evaluate(
			xpath,
			doc,
			null,
			XPathResult.FIRST_ORDERED_NODE_TYPE,
			null
		).singleNodeValue;
		return node instanceof Element ? node : null;
	} catch {
		return null;
	}
}

/**
 * Where to search for the snippet: the issue's landmark, if it's still
 * there and the same kind of element, else the whole page.
 *
 * @param doc   Document.
 * @param issue Issue.
 * @return Root.
 */
function scope( doc: Document, issue: PageIssue ): ParentNode {
	const landmark = bySelector( doc, issue.landmark_selector ?? '' );
	return landmark ?? doc;
}

/**
 * The element an issue points at, and how it was found.
 *
 * @param doc   Document.
 * @param issue Issue.
 * @return Found element, or null when it isn't on the page.
 */
export function locateWith( doc: Document, issue: PageIssue ): Located | null {
	const tag = snippetTag( issue.snippet );
	const own = ( element: Element | null ) =>
		Boolean( element?.closest( OWN_UI ) );
	const sameTag = ( element: Element | null ): element is Element =>
		Boolean( element ) &&
		! own( element ) &&
		( ! tag || element!.localName === tag );
	const matches = ( element: Element | null ): element is Element =>
		sameTag( element ) && looksLike( element, issue.snippet );

	const bySelectorHit = bySelector( doc, issue.selector );
	if ( sameTag( bySelectorHit ) ) {
		return { element: bySelectorHit, via: 'selector' };
	}
	const byAncestry = bySelector( doc, issue.ancestry ?? '' );
	if ( matches( byAncestry ) ) {
		return { element: byAncestry, via: 'ancestry' };
	}
	const byPath = byXpath( doc, issue.xpath ?? '' );
	if ( matches( byPath ) ) {
		return { element: byPath, via: 'xpath' };
	}
	if ( tag ) {
		for ( const root of new Set( [ scope( doc, issue ), doc ] ) ) {
			for ( const candidate of root.querySelectorAll( tag ) ) {
				if ( matches( candidate ) ) {
					return { element: candidate, via: 'snippet' };
				}
			}
		}
	}
	return null;
}

/**
 * The element an issue points at.
 *
 * @param doc   Document.
 * @param issue Issue.
 * @return Element, or null when it isn't on the page.
 */
export function locate( doc: Document, issue: PageIssue ): Element | null {
	return locateWith( doc, issue )?.element ?? null;
}

/**
 * Whether an element takes up no space (hidden, or display: none).
 *
 * @param element Element.
 * @return True when it has no size on screen.
 */
export function hasNoSize( element: Element ): boolean {
	const rect = element.getBoundingClientRect();
	return rect.width === 0 && rect.height === 0;
}
