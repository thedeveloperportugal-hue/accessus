/**
 * Language of parts (M2-03, WCAG 3.1.2): text that reads as another language
 * than the page's, without a lang attribute saying so. Screen readers would
 * read it with the wrong voice. A heuristic, so it's for a person to review.
 */

/**
 * Internal dependencies
 */
import { ENGINE_EXCLUDE } from '../constants';
import type { CustomRule } from './framework';
import { MIN_LENGTH, otherLanguage, profileFor } from './language';

/** Blocks of text, and images, whose text is checked. */
const SELECTOR =
	'p, li, blockquote, td, th, h1, h2, h3, h4, h5, h6, figcaption, dd, dt, summary, img[alt]';

/** More than this share of capitalized words reads as names. */
const MAX_CAPITALIZED = 0.5;

/** Fewest words that make a sentence, rather than a list of terms. */
const MIN_WORDS = 6;

/** Text inside these isn't prose, such as a dropdown's options. */
const NOT_PROSE = 'select, textarea, input, button, code, pre, kbd, samp';

/**
 * A text's words: what has a letter in it.
 *
 * @param text Text.
 * @return Words.
 */
const wordsOf = ( text: string ) =>
	text.split( ' ' ).filter( ( word ) => /\p{L}/u.test( word ) );

/**
 * The text to check: an image's alt, or a block's own text when no block in it
 * is checked by itself.
 *
 * @param el Element.
 * @return Text.
 */
function textOf( el: Element ): string {
	const text =
		'img' === el.localName
			? ( el.getAttribute( 'alt' ) ?? '' )
			: ( el.textContent ?? '' );
	return text.replace( /\s+/g, ' ' ).trim();
}

/**
 * Whether a text is mostly names, which tell nothing about its language.
 *
 * @param text Text.
 * @return True when it is.
 */
export function mostlyNames( text: string ): boolean {
	const words = wordsOf( text );
	const capitalized = words.filter( ( word ) =>
		/^\P{L}*\p{Lu}/u.test( word )
	);
	return (
		! words.length || capitalized.length / words.length > MAX_CAPITALIZED
	);
}

/**
 * The language a block of text is meant to be in: the nearest lang attribute.
 *
 * @param el Element.
 * @return True when the element itself, or something around it inside the page,
 *         already says what language it is.
 */
const saysItsLanguage = ( el: Element ) => {
	const marked = el.closest( '[lang]' );
	return !! marked && marked !== el.ownerDocument.documentElement;
};

export const LANGUAGE_RULES: readonly CustomRule[] = [
	{
		id: 'accessus-language-of-parts',
		description:
			'A passage in another language than the page should say so with a lang attribute.',
		selector: SELECTOR,
		matches: ( el ) => {
			const page = profileFor(
				el.ownerDocument.documentElement.getAttribute( 'lang' ) ?? ''
			);
			const text = textOf( el );
			return (
				'' !== page &&
				text.length >= MIN_LENGTH &&
				! ENGINE_EXCLUDE.some(
					( selector ) => !! el.closest( selector )
				) &&
				! saysItsLanguage( el ) &&
				! el.querySelector( `${ SELECTOR }, ${ NOT_PROSE }` ) &&
				! el.closest( NOT_PROSE ) &&
				wordsOf( text ).length >= MIN_WORDS &&
				! mostlyNames( text )
			);
		},
		evaluate: ( el ) => {
			const page = profileFor(
				el.ownerDocument.documentElement.getAttribute( 'lang' ) ?? ''
			);
			return '' === otherLanguage( textOf( el ), page )
				? true
				: undefined;
		},
		details: ( el ) => ( {
			reads_as: otherLanguage(
				textOf( el ),
				profileFor(
					el.ownerDocument.documentElement.getAttribute( 'lang' ) ??
						''
				)
			),
		} ),
	},
];
