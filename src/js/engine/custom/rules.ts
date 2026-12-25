/**
 * The plugin's custom axe-core rules. Each is mapped to a registry rule in
 * rules/<id>.json. Fixtures: tests/js/rules/fixtures.ts.
 */

/**
 * Internal dependencies
 */
import { ENGINE_EXCLUDE } from '../constants';
import {
	closestLink,
	isHiddenFromAT,
	isPresentational,
	isTrackingPixel,
} from '../dom';
import { AMBIGUOUS_PHRASES, normalizeLinkText } from './ambiguous-phrases';
import { accessibleName, type CustomRule } from './framework';
import { hasExplicitName } from './names';
import { IMAGE_RULES } from './rules-images';
import { LINK_RULES } from './rules-links';
import { MEDIA_RULES } from './rules-media';
import { STRUCTURE_RULES } from './rules-structure';
import { TABLE_RULES } from './rules-tables';
import { TEXT_RULES } from './rules-text';
import { LANGUAGE_RULES } from './rules-language';
import { WCAG22_RULES } from './rules-wcag22';

const LINK = 'a[href], area[href], [role="link"]';
const HEADING = 'h1, h2, h3, h4, h5, h6, [role="heading"]';

/**
 * Whether an image's alt attribute is present and empty (decorative).
 *
 * @param img Image.
 * @return True for alt="".
 */
const hasEmptyAlt = ( img: Element ) =>
	img.hasAttribute( 'alt' ) && img.getAttribute( 'alt' )!.trim() === '';

/**
 * Whether an image is explicitly decorative: alt="" or role none/presentation.
 *
 * @param img Image.
 * @return True when decorative.
 */
const isDecorative = ( img: Element ) =>
	hasEmptyAlt( img ) || isPresentational( img );

/**
 * Whether an element is a heading for assistive technology.
 *
 * @param el Element.
 * @return True for headings.
 */
const isHeading = ( el: Element ) =>
	/^h[1-6]$/.test( el.localName )
		? ! isPresentational( el )
		: el.getAttribute( 'role' ) === 'heading';

/**
 * Heading level: aria-level when valid, else the hN number, else 2 for role="heading".
 *
 * @param el Heading.
 * @return Level 1-9.
 */
export function headingLevel( el: Element ): number {
	const ariaLevel = parseInt( el.getAttribute( 'aria-level' ) ?? '', 10 );
	if ( ariaLevel >= 1 && ariaLevel <= 9 ) {
		return ariaLevel;
	}
	const match = /^h([1-6])$/.exec( el.localName );
	return match ? parseInt( match[ 1 ], 10 ) : 2;
}

const isExcluded = ( el: Element ) =>
	ENGINE_EXCLUDE.some( ( selector ) => !! el.closest( selector ) );

const BASE_RULES: readonly CustomRule[] = [
	{
		id: 'accessus-img-alt-missing',
		description:
			'Images outside links need an alt attribute (alt="" when decorative).',
		selector: 'img',
		matches: ( img ) =>
			! closestLink( img ) &&
			! isHiddenFromAT( img ) &&
			! isTrackingPixel( img ),
		evaluate: ( img ) =>
			img.hasAttribute( 'alt' ) ||
			isPresentational( img ) ||
			accessibleName( img ) !== '',
	},
	{
		id: 'accessus-img-alt-empty',
		description:
			'Images marked decorative with alt="" should be checked: is the image really decorative?',
		selector: 'img[alt]',
		matches: ( img ) =>
			hasEmptyAlt( img ) &&
			! isPresentational( img ) &&
			! closestLink( img ) &&
			! isHiddenFromAT( img ) &&
			! isTrackingPixel( img ),
		evaluate: ( img ) => {
			// Inside a control that already has a name, an empty alt is correct.
			const control = img.closest( 'button, [role="button"]' );
			return !! control && accessibleName( control ) !== '';
		},
	},
	{
		id: 'accessus-img-linked-alt-missing',
		description:
			'Images inside links need an alt attribute; without one, screen readers may read the file name.',
		selector: 'img',
		matches: ( img ) =>
			!! closestLink( img ) &&
			! img.hasAttribute( 'alt' ) &&
			! isPresentational( img ) &&
			! isHiddenFromAT( img ),
		evaluate: ( img ) => accessibleName( img ) !== '',
	},
	{
		id: 'accessus-img-linked-alt-empty',
		description:
			'A link whose only content is a decorative image has no accessible name.',
		selector: 'img',
		matches: ( img ) =>
			!! closestLink( img ) &&
			isDecorative( img ) &&
			! isHiddenFromAT( img ),
		evaluate: ( img ) => accessibleName( closestLink( img )! ) !== '',
	},
	{
		id: 'accessus-empty-link',
		description:
			'Links need an accessible name. Links containing images and image-map areas are covered by their own rules.',
		selector: LINK,
		// Image-map areas are covered by image_map_missing_alt_text.
		matches: ( link ) =>
			link.localName !== 'area' &&
			! isPresentational( link ) &&
			! isHiddenFromAT( link ) &&
			! link.querySelector( 'img' ),
		evaluate: ( link ) => accessibleName( link ) !== '',
	},
	{
		id: 'accessus-empty-button',
		description: 'Buttons need an accessible name.',
		selector:
			'button, input[type="button"], input[type="submit"], input[type="reset"], [role="button"]',
		matches: ( button ) => ! isHiddenFromAT( button ),
		evaluate: ( button ) => {
			const type = button.getAttribute( 'type' )?.toLowerCase();
			if (
				button.localName === 'input' &&
				( type === 'submit' || type === 'reset' )
			) {
				// Without a value attribute browsers show "Submit" / "Reset".
				// With value="" the button is blank, although axe still reports the
				// default name, so only an explicit name counts.
				if ( ! button.hasAttribute( 'value' ) ) {
					return true;
				}
				return (
					button.getAttribute( 'value' )!.trim() !== '' ||
					hasExplicitName( button )
				);
			}
			return accessibleName( button ) !== '';
		},
	},
	{
		id: 'accessus-link-ambiguous-text',
		description:
			'Link text such as "click here" or "read more" does not describe the destination.',
		selector: LINK,
		matches: ( link ) =>
			! isPresentational( link ) && ! isHiddenFromAT( link ),
		evaluate: ( link ) => {
			const name = accessibleName( link );
			return (
				name === '' ||
				! AMBIGUOUS_PHRASES.has( normalizeLinkText( name ) )
			);
		},
	},
	{
		id: 'accessus-missing-form-label',
		description:
			'Form fields need a label (label element, aria-label, aria-labelledby or title). A placeholder is not a label.',
		selector:
			'input, select, textarea, [role="textbox"], [role="combobox"], [role="listbox"], [role="searchbox"], [role="spinbutton"], [role="slider"], [role="checkbox"], [role="radio"], [role="switch"]',
		matches: ( field ) => {
			const type = ( field.getAttribute( 'type' ) ?? '' ).toLowerCase();
			return (
				! (
					field.localName === 'input' &&
					[ 'hidden', 'submit', 'reset', 'button', 'image' ].includes(
						type
					)
				) && ! isHiddenFromAT( field )
			);
		},
		evaluate: ( field ) => {
			// A placeholder is deliberately not accepted as a label.
			if ( hasExplicitName( field ) ) {
				return true;
			}
			const labels = ( field as HTMLInputElement ).labels;
			return (
				!! labels &&
				Array.from( labels ).some(
					( label ) => accessibleName( label ) !== ''
				)
			);
		},
	},
	{
		id: 'accessus-empty-heading',
		description: 'Headings need text.',
		selector: HEADING,
		matches: ( heading ) =>
			isHeading( heading ) && ! isHiddenFromAT( heading ),
		evaluate: ( heading ) => accessibleName( heading ) !== '',
	},
	{
		id: 'accessus-heading-order',
		description:
			'Heading levels should not be skipped (an h4 directly after an h2).',
		selector: HEADING,
		matches: ( heading ) =>
			isHeading( heading ) && ! isHiddenFromAT( heading ),
		evaluate: ( heading ) => {
			const headings = Array.from(
				heading.ownerDocument.querySelectorAll( HEADING )
			).filter(
				( h ) =>
					isHeading( h ) && ! isHiddenFromAT( h ) && ! isExcluded( h )
			);
			const index = headings.indexOf( heading );
			if ( index <= 0 ) {
				return true;
			}
			return (
				headingLevel( heading ) <=
				headingLevel( headings[ index - 1 ] ) + 1
			);
		},
	},
];

/** Every custom rule: M0-09 base rules, M1-01a image, link and media rules, M1-01b structure, table and text rules, M1-02 WCAG 2.2 gap rules. */
export const CUSTOM_RULES: readonly CustomRule[] = [
	...BASE_RULES,
	...IMAGE_RULES,
	...LINK_RULES,
	...MEDIA_RULES,
	...STRUCTURE_RULES,
	...TABLE_RULES,
	...TEXT_RULES,
	...WCAG22_RULES,
	...LANGUAGE_RULES,
];
