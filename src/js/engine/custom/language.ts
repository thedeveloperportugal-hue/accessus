/**
 * Which language a text is in (M2-03): letter trigrams against the profiles of
 * the EU languages, by their rank (Cavnar and Trenkle's out-of-place measure).
 * Small, offline and without a model, it can only be trusted well past its
 * margin, so a rule built on it asks a person.
 */

/**
 * Internal dependencies
 */
import { LANGUAGE_PROFILES } from './language-profiles.generated';

/** Rank given to a trigram a profile doesn't have. */
const SIZE = 500;

/**
 * How much better the best language must fit than the page's. The fixtures
 * have no false alarm from 0.02; this keeps a margin for real pages.
 */
export const MARGIN = 0.05;

/** Fewest characters that say anything. */
export const MIN_LENGTH = 40;

const ranks = new Map< string, Map< string, number > >();

/**
 * A language's trigrams and their ranks.
 *
 * @param tag Language.
 * @return Trigrams.
 */
function ranksOf( tag: string ): Map< string, number > {
	let map = ranks.get( tag );
	if ( ! map ) {
		map = new Map(
			LANGUAGE_PROFILES[ tag ]
				.split( '|' )
				.map( ( gram, rank ) => [ gram, rank ] )
		);
		ranks.set( tag, map );
	}
	return map;
}

/**
 * A text's trigrams, most common first.
 *
 * @param text Text.
 * @return Trigrams.
 */
function trigrams( text: string ): string[] {
	const cleaned = ` ${ text
		.toLowerCase()
		.replace( /[^\p{L}\s'’-]/gu, ' ' )
		.replace( /\s+/g, ' ' )
		.trim() } `;
	const counts = new Map< string, number >();
	for ( let i = 0; i + 3 <= cleaned.length; i++ ) {
		const gram = cleaned.slice( i, i + 3 );
		counts.set( gram, ( counts.get( gram ) ?? 0 ) + 1 );
	}
	return [ ...counts.entries() ]
		.sort( ( a, b ) => b[ 1 ] - a[ 1 ] )
		.map( ( [ gram ] ) => gram );
}

/**
 * A page's language, as a profile's name.
 *
 * @param lang A lang attribute.
 * @return Its primary language, or '' when there's no profile for it.
 */
export function profileFor( lang: string ): string {
	const tag = lang.trim().toLowerCase().split( /[-_]/ )[ 0 ];
	return Object.keys( LANGUAGE_PROFILES ).includes( tag ) ? tag : '';
}

/**
 * How badly a text's trigrams fit a language: 0 is exact, 1 is nothing shared.
 *
 * @param grams Trigrams, most common first.
 * @param tag   Language.
 * @return Distance.
 */
function distance( grams: string[], tag: string ): number {
	const profile = ranksOf( tag );
	let total = 0;
	grams.forEach( ( gram, rank ) => {
		const place = profile.get( gram );
		total +=
			undefined === place
				? SIZE
				: Math.min( Math.abs( place - rank ), SIZE );
	} );
	return total / ( grams.length * SIZE );
}

/**
 * The language a text is written in, when it isn't the expected one.
 *
 * @param text     Text.
 * @param expected The page's language, as a profile's name.
 * @return The language it fits better, by more than the margin, or ''.
 */
export function otherLanguage( text: string, expected: string ): string {
	const grams = trigrams( text );
	if ( ! grams.length ) {
		return '';
	}
	const own = distance( grams, expected );
	let best = expected;
	let bestDistance = own;
	for ( const tag of Object.keys( LANGUAGE_PROFILES ) ) {
		const fit = distance( grams, tag );
		if ( fit < bestDistance ) {
			best = tag;
			bestDistance = fit;
		}
	}
	return best !== expected && own - bestDistance >= MARGIN ? best : '';
}
