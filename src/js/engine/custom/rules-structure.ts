/**
 * Structure rules (M1-01b): aria-hidden content, broken ARIA references, empty
 * paragraphs, long content without subheadings and paragraphs styled as
 * headings. Fixtures: tests/js/rules/fixtures.ts.
 */

/**
 * Internal dependencies
 */
import { ENGINE_EXCLUDE } from '../constants';
import { isHiddenFromAT, isPresentational, isScreenReaderOnly } from '../dom';
import { accessibleName, type CustomRule } from './framework';
import { pageValue } from './page-cache';

/** Core blocks that use aria-hidden for decoration (cover overlays, spacers, separators). */
const DECORATIVE_BLOCKS = [
	'wp-block-cover__background',
	'wp-block-cover__image-background',
	'wp-block-cover__video-background',
	'wp-block-spacer',
	'wp-block-separator',
];

/** References that must point at elements on the page. */
const REFERENCE_ATTRIBUTES = [
	'aria-labelledby',
	'aria-describedby',
	'aria-owns',
];

/** Elements that are content even without text. */
const CONTENT_ELEMENTS =
	'img, svg, picture, video, audio, iframe, canvas, input, select, textarea, button, object, embed, math';

/** Words before a page counts as long content (as Equalize). */
export const LONG_CONTENT_WORDS = 400;

const isExcluded = ( el: Element ) =>
	ENGINE_EXCLUDE.some( ( selector ) => !! el.closest( selector ) );

const words = ( text: string ) =>
	text
		.replace( /\u00a0/g, ' ' )
		.trim()
		.split( /\s+/ )
		.filter( Boolean );

/**
 * Whether an element is hidden from everyone: the hidden or inert attribute,
 * display:none or visibility:hidden on it or an ancestor. aria-hidden doesn't
 * count here.
 *
 * @param el Element.
 * @return True when nobody can perceive it.
 */
const isHiddenForEveryone = ( el: Element ): boolean => {
	const win = el.ownerDocument.defaultView;
	for ( let node: Element | null = el; node; node = node.parentElement ) {
		if ( node.hasAttribute( 'hidden' ) || node.hasAttribute( 'inert' ) ) {
			return true;
		}
		const style = win?.getComputedStyle( node );
		if ( style?.display === 'none' ) {
			return true;
		}
	}
	const own = win?.getComputedStyle( el );
	return own?.visibility === 'hidden' || own?.visibility === 'collapse';
};

/**
 * Whether hidden content carries meaning: text, an image with alt text, an SVG
 * with a title, or media.
 *
 * @param el aria-hidden element.
 * @return True when screen reader users lose something.
 */
const hasMeaningfulContent = ( el: Element ): boolean =>
	( el.textContent ?? '' ).replace( /\u00a0/g, ' ' ).trim() !== '' ||
	Array.from(
		el.querySelectorAll(
			'img[alt], svg title, video, audio, iframe, canvas'
		)
	).some(
		( node ) =>
			node.localName !== 'img' ||
			( node.getAttribute( 'alt' ) ?? '' ).trim() !== ''
	) ||
	( el.localName === 'img' &&
		( el.getAttribute( 'alt' ) ?? '' ).trim() !== '' );

/**
 * Text of an element's siblings that screen readers can reach.
 *
 * @param el Element.
 * @return Sibling text.
 */
const siblingText = ( el: Element ): string =>
	Array.from( el.parentElement?.childNodes ?? [] )
		.filter( ( node ) => node !== el )
		.map( ( node ) =>
			node.nodeType === 1 &&
			( node as Element ).getAttribute( 'aria-hidden' ) === 'true'
				? ''
				: ( node.textContent ?? '' )
		)
		.join( ' ' )
		.trim();

/**
 * Whether aria-hidden content is available another way: the control around it
 * is named, a visually-hidden alternative sits next to it, or it is a short
 * icon (an icon-font ligature such as "menu") next to visible text.
 *
 * @param el aria-hidden element.
 * @return True when nothing is lost.
 */
const hasAlternative = ( el: Element ): boolean => {
	const control = el.parentElement?.closest(
		'a[href], button, [role="button"], [role="link"], [role="tab"], [role="menuitem"]'
	);
	if ( control && accessibleName( control ) !== '' ) {
		return true;
	}
	const parent = el.parentElement;
	if (
		parent &&
		Array.from( parent.children ).some(
			( sibling ) =>
				sibling !== el &&
				isScreenReaderOnly( sibling ) &&
				( sibling.textContent ?? '' ).trim() !== ''
		)
	) {
		return true;
	}
	return (
		words( el.textContent ?? '' ).length <= 2 && siblingText( el ) !== ''
	);
};

/**
 * Element IDs that a reference attribute names but that don't exist.
 *
 * @param el Element.
 * @return Attribute and ID pairs.
 */
const missingReferences = (
	el: Element
): Array< { attribute: string; id: string } > =>
	REFERENCE_ATTRIBUTES.flatMap( ( attribute ) =>
		( el.getAttribute( attribute ) ?? '' )
			.split( /\s+/ )
			.filter( Boolean )
			.filter( ( id ) => ! el.ownerDocument.getElementById( id ) )
			.map( ( id ) => ( { attribute, id } ) )
	);

/**
 * Words of readable content in the main area (or the body), without scripts,
 * hidden elements, the admin bar and the plugin's UI.
 *
 * @param scope Main area or body.
 * @return Word count.
 */
const contentWords = ( scope: Element ): number => {
	const copy = scope.cloneNode( true ) as Element;
	copy.querySelectorAll(
		[
			...ENGINE_EXCLUDE,
			'script',
			'style',
			'noscript',
			'template',
			'[hidden]',
			'[aria-hidden="true"]',
		].join( ', ' )
	).forEach( ( node ) => node.remove() );
	return words( copy.textContent ?? '' ).length;
};

/**
 * Font size in pixels; 0 when unknown.
 *
 * @param el Element.
 * @return Size.
 */
export const fontSizePx = ( el: Element ): number =>
	parseFloat(
		el.ownerDocument.defaultView?.getComputedStyle( el ).fontSize ?? ''
	) || 0;

/** Text this many times the body text size, or larger, looks like a heading. */
export const LARGE_TEXT_RATIO = 1.25;

/** "Large" is never below this (Equalize's fixed threshold). */
export const LARGE_TEXT_MIN_PX = 20;

/** Bold text this size or larger counts, whatever the body text size. */
export const BOLD_TEXT_MIN_PX = 16;

/** Paragraphs longer than this are body text, never heading candidates. */
export const HEADING_MAX_LENGTH = 50;

const squash = ( text: string ) => text.replace( /\s+/g, ' ' ).trim();

/**
 * The page's body text size: the most common font size of paragraph text, by
 * characters, among paragraphs too long to be headings. Themes such as Twenty
 * Twenty-Five use 20px or more, so a fixed "large" size would flag ordinary
 * text. Without such paragraphs, the body's own size; without layout, 16px.
 *
 * @param doc Document.
 * @return Size in pixels.
 */
export const bodyTextPx = ( doc: Document ): number =>
	pageValue( doc, 'body-text-px', () => {
		const characters = new Map< number, number >();
		for ( const p of Array.from( doc.querySelectorAll( 'p' ) ) ) {
			const length = squash( p.textContent ?? '' ).length;
			const size = fontSizePx( p );
			if (
				length > HEADING_MAX_LENGTH &&
				size > 0 &&
				! isExcluded( p ) &&
				! isHiddenFromAT( p )
			) {
				characters.set(
					size,
					( characters.get( size ) ?? 0 ) + length
				);
			}
		}
		let best = 0;
		let most = 0;
		for ( const [ size, count ] of characters ) {
			if ( count > most ) {
				best = size;
				most = count;
			}
		}
		return best || ( doc.body ? fontSizePx( doc.body ) : 0 ) || 16;
	} );

/**
 * Whether all of an element's text is inside links (a site title, a "read
 * more" line): that is navigation, not a heading.
 *
 * @param el Element.
 * @return True when every character is in a link.
 */
const isAllLink = ( el: Element ): boolean => {
	const text = squash( el.textContent ?? '' );
	const linked = Array.from( el.querySelectorAll( 'a[href]' ) )
		.map( ( a ) => squash( a.textContent ?? '' ) )
		.join( ' ' );
	return text !== '' && squash( linked ) === text;
};

/**
 * Whether text looks bold: font-weight 600 or more, or all of it inside <b>/<strong>.
 *
 * @param el Element.
 * @return True when bold.
 */
const looksBold = ( el: Element ): boolean => {
	const weight =
		el.ownerDocument.defaultView?.getComputedStyle( el ).fontWeight ?? '';
	if (
		weight === 'bold' ||
		weight === 'bolder' ||
		parseInt( weight, 10 ) >= 600
	) {
		return true;
	}
	const text = ( el.textContent ?? '' ).replace( /\s+/g, ' ' ).trim();
	return Array.from( el.querySelectorAll( 'b, strong' ) ).some(
		( strong ) =>
			( strong.textContent ?? '' ).replace( /\s+/g, ' ' ).trim() === text
	);
};

export const STRUCTURE_RULES: readonly CustomRule[] = [
	{
		id: 'accessus-aria-hidden',
		description:
			'Content hidden with aria-hidden="true" is not read to screen reader users; check it is decorative or available another way.',
		selector: '[aria-hidden="true"]',
		// aria-hidden elements are what this rule inspects, so hidden ones aren't skipped by axe.
		excludeHidden: false,
		matches: ( el ) =>
			! isExcluded( el ) &&
			! DECORATIVE_BLOCKS.some( ( name ) =>
				el.classList.contains( name )
			) &&
			! el.parentElement?.closest( '[aria-hidden="true"]' ) &&
			! isHiddenForEveryone( el ),
		evaluate: ( el ) =>
			isPresentational( el ) ||
			! hasMeaningfulContent( el ) ||
			hasAlternative( el ),
	},
	{
		id: 'accessus-broken-aria-reference',
		description:
			'aria-labelledby, aria-describedby and aria-owns must name elements that exist on the page.',
		selector: '[aria-labelledby], [aria-describedby], [aria-owns]',
		matches: ( el ) => ! isExcluded( el ) && ! isHiddenFromAT( el ),
		evaluate: ( el ) => missingReferences( el ).length === 0,
		details: ( el ) => {
			const missing = missingReferences( el );
			return {
				attribute: [
					...new Set( missing.map( ( m ) => m.attribute ) ),
				].join( ' ' ),
				missing_ids: missing.map( ( m ) => m.id ).join( ' ' ),
			};
		},
	},
	{
		id: 'accessus-empty-paragraph',
		description:
			'Empty paragraphs (often used for spacing) are announced as blank lines; use CSS margins instead.',
		selector: 'p',
		matches: ( p ) => {
			const roles = ( p.getAttribute( 'role' ) ?? '' ).split( /\s+/ );
			return (
				! isExcluded( p ) &&
				! isHiddenFromAT( p ) &&
				! [ 'polite', 'assertive' ].includes(
					p.getAttribute( 'aria-live' ) ?? ''
				) &&
				! roles.some( ( role ) =>
					[ 'status', 'alert', 'log' ].includes( role )
				)
			);
		},
		evaluate: ( p ) =>
			( p.textContent ?? '' ).replace( /\u00a0/g, ' ' ).trim() !== '' ||
			!! p.querySelector( CONTENT_ELEMENTS ),
	},
	{
		id: 'accessus-missing-headings',
		description: `Content over ${ LONG_CONTENT_WORDS } words needs subheadings (h2-h6) so people can skim and navigate it.`,
		selector: 'body',
		evaluate: ( body ) => {
			const scope =
				body.ownerDocument.querySelector( 'main, [role="main"]' ) ??
				body;
			if ( contentWords( scope ) < LONG_CONTENT_WORDS ) {
				return true;
			}
			return Array.from(
				scope.querySelectorAll( 'h2, h3, h4, h5, h6, [role="heading"]' )
			).some( ( heading ) => {
				if (
					isHiddenFromAT( heading ) ||
					isPresentational( heading )
				) {
					return false;
				}
				const level = parseInt(
					heading.getAttribute( 'aria-level' ) ??
						heading.localName.replace( 'h', '' ),
					10
				);
				return Number.isNaN( level ) || level >= 2;
			} );
		},
		details: ( body ) => ( {
			words: contentWords(
				body.ownerDocument.querySelector( 'main, [role="main"]' ) ??
					body
			),
		} ),
	},
	{
		id: 'accessus-possible-heading',
		description:
			'Short bold or large text that works as a heading should be a real heading (h2-h6), so screen reader users can find it.',
		selector: 'p',
		matches: ( p ) =>
			! isExcluded( p ) &&
			! isHiddenFromAT( p ) &&
			! p.closest(
				'blockquote, figcaption, td, th, li, label, button, a'
			) &&
			p.getAttribute( 'role' ) !== 'heading',
		evaluate: ( p ) => {
			const text = squash( p.textContent ?? '' );
			// Long text or a full sentence is a paragraph, not a heading.
			if (
				text === '' ||
				text.length > HEADING_MAX_LENGTH ||
				/[.;,]$/.test( text ) ||
				isAllLink( p )
			) {
				return true;
			}
			const size = fontSizePx( p );
			const body = bodyTextPx( p.ownerDocument );
			// Clearly larger than the page's body text.
			if (
				size >= Math.max( LARGE_TEXT_MIN_PX, body * LARGE_TEXT_RATIO )
			) {
				return false;
			}
			// Bold text the size of body text or larger (half a pixel of rounding
			// allowed). Without a known size (no layout), bold alone decides.
			return ! (
				( size === 0 ||
					size >= Math.max( BOLD_TEXT_MIN_PX, body ) - 0.5 ) &&
				looksBold( p )
			);
		},
		details: ( p ) => {
			const size = fontSizePx( p );
			return size
				? {
						font_size: `${ size }px`,
						body_text_size: `${ bodyTextPx( p.ownerDocument ) }px`,
					}
				: null;
		},
	},
];
