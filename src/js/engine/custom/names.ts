/**
 * Name and text helpers shared by custom rules.
 */

/**
 * Internal dependencies
 */
import { accessibleName } from './framework';

/**
 * Whether an element is named by aria-labelledby (non-empty target text),
 * aria-label or title.
 *
 * @param el Element.
 * @return True when explicitly named.
 */
export const hasExplicitName = ( el: Element ): boolean => {
	const doc = el.ownerDocument;
	const labelledBy = ( el.getAttribute( 'aria-labelledby' ) ?? '' )
		.split( /\s+/ )
		.filter( Boolean )
		.map( ( id ) => doc.getElementById( id ) )
		.some( ( label ) => !! label && accessibleName( label ) !== '' );
	return (
		labelledBy ||
		!! ( el.getAttribute( 'aria-label' ) ?? '' ).trim() ||
		!! ( el.getAttribute( 'title' ) ?? '' ).trim()
	);
};

/**
 * Text for comparing names: lower case, punctuation removed, whitespace collapsed.
 *
 * @param text Text.
 * @return Normalized text.
 */
export const normalizeText = ( text: string | null | undefined ): string =>
	( text ?? '' )
		.toLowerCase()
		.replace( /[\p{P}\p{S}]+/gu, ' ' )
		.replace( /\s+/g, ' ' )
		.trim();

/**
 * Text of the elements referenced by aria-describedby.
 *
 * @param el Element.
 * @return Description text.
 */
export const describedByText = ( el: Element ): string =>
	( el.getAttribute( 'aria-describedby' ) ?? '' )
		.split( /\s+/ )
		.filter( Boolean )
		.map(
			( id ) => el.ownerDocument.getElementById( id )?.textContent ?? ''
		)
		.join( ' ' );
