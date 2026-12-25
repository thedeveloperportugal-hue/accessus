/**
 * Text presentation rules (M1-01b): justified, small and underlined text.
 * These read computed styles, so real-browser results can differ from unit
 * tests (jsdom has no layout and only partial style inheritance).
 * Fixtures: tests/js/rules/fixtures.ts.
 */

/**
 * Internal dependencies
 */
import { ENGINE_EXCLUDE } from '../constants';
import { isVisibleOnScreen } from '../dom';
import type { CustomRule } from './framework';
import { fontSizePx } from './rules-structure';

/** Smallest text size before it is reported (as Equalize: 10px and below). */
export const SMALL_TEXT_PX = 10;

/** Characters of justified text before it is reported. */
export const JUSTIFIED_MIN_LENGTH = 200;

/**
 * Elements whose own text is never checked. The rules use selector "*" (not
 * "body *") so they also work when a scan is limited to part of the page.
 */
const SKIPPED = [
	'html',
	'head',
	'script',
	'style',
	'noscript',
	'template',
	'title',
	'option',
	'sub',
	'sup',
];

const isExcluded = ( el: Element ) =>
	ENGINE_EXCLUDE.some( ( selector ) => !! el.closest( selector ) );

const style = ( el: Element ) =>
	el.ownerDocument.defaultView?.getComputedStyle( el );

/**
 * Text directly inside an element (not in child elements).
 *
 * @param el Element.
 * @return Trimmed text.
 */
const ownText = ( el: Element ): string =>
	Array.from( el.childNodes )
		.filter( ( node ) => node.nodeType === 3 )
		.map( ( node ) => node.textContent ?? '' )
		.join( '' )
		.replace( /\u00a0/g, ' ' )
		.trim();

/**
 * Whether an element with its own text is seen on screen: rendered and not
 * screen-reader-only. aria-hidden and inert text is still seen, so it counts.
 *
 * @param el Element.
 * @return True when it should be checked.
 */
const visibleTextElement = ( el: Element ): boolean =>
	! SKIPPED.includes( el.localName ) &&
	ownText( el ) !== '' &&
	! isExcluded( el ) &&
	isVisibleOnScreen( el );

const isJustified = ( el: Element | null ) =>
	!! el && ( style( el )?.textAlign ?? '' ).startsWith( 'justify' );

export const TEXT_RULES: readonly CustomRule[] = [
	{
		id: 'accessus-text-justified',
		description:
			'Justified text creates uneven gaps between words that make reading harder, especially with dyslexia.',
		selector:
			'p, div, li, td, th, dd, blockquote, figcaption, section, article, main, aside',
		// Visual rule: aria-hidden content is still seen (hidden-content policy, constants.ts).
		excludeHidden: false,
		matches: ( el ) => ! isExcluded( el ) && isVisibleOnScreen( el ),
		evaluate: ( el ) =>
			// Reported where justification is set, not on every element inheriting it.
			! isJustified( el ) ||
			isJustified( el.parentElement ) ||
			( el.textContent ?? '' ).replace( /\s+/g, ' ' ).trim().length <
				JUSTIFIED_MIN_LENGTH,
	},
	{
		id: 'accessus-text-small',
		description: `Text ${ SMALL_TEXT_PX }px or smaller is hard to read; use at least 12px (16px for body text).`,
		selector: '*',
		// Visual rule: aria-hidden content is still seen (hidden-content policy, constants.ts).
		excludeHidden: false,
		matches: visibleTextElement,
		evaluate: ( el ) => {
			const size = fontSizePx( el );
			return size === 0 || size > SMALL_TEXT_PX;
		},
		details: ( el ) => ( { font_size: `${ fontSizePx( el ) }px` } ),
	},
	{
		id: 'accessus-underlined-text',
		description:
			'Underlined text that is not a link looks like a link; use bold or italics for emphasis.',
		selector: '*',
		// Visual rule: aria-hidden content is still seen (hidden-content policy, constants.ts).
		excludeHidden: false,
		matches: ( el ) =>
			visibleTextElement( el ) &&
			! el.closest(
				'a[href], [role="link"], abbr, acronym, ins, button, [role="button"]'
			),
		evaluate: ( el ) => {
			if ( el.localName === 'u' ) {
				return false;
			}
			const computed = style( el );
			const line = `${ computed?.textDecorationLine ?? '' } ${
				computed?.textDecoration ?? ''
			}`;
			return ! /\bunderline\b/.test( line );
		},
	},
];
