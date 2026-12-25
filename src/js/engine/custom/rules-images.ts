/**
 * Image rules (M1-01a): alt text quality, animated images, long descriptions.
 * Fixtures: tests/js/rules/fixtures.ts.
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
import { altTextProblem } from './alt-text';
import type { CustomRule } from './framework';
import { normalizeText } from './names';
import { fileBaseName, fileExtension, isHost, parseUrl } from './urls';

/** Longest alt text before it should move to a caption or long description. */
export const ALT_MAX_LENGTH = 300;

/** Image formats that can be animated. APNG files usually end in .png, so only .apng counts. */
const ANIMATABLE = [ 'gif', 'webp', 'apng' ];

/** Hosts that only serve animated images. */
const ANIMATION_HOSTS = [ 'giphy.com', 'tenor.com', 'gfycat.com' ];

/** Image file extensions, for long descriptions that point at an image. */
const IMAGE_EXTENSIONS = [
	'apng',
	'avif',
	'bmp',
	'gif',
	'ico',
	'jpg',
	'jpeg',
	'jfif',
	'pjpeg',
	'pjp',
	'png',
	'svg',
	'tif',
	'tiff',
	'webp',
];

const NAMED_CONTROL =
	'a[href], area[href], button, [role="button"], [role="link"], [role="menuitem"], [role="tab"]';

/**
 * Whether the image's alt text is never announced because a surrounding link
 * or button is named with aria-label or aria-labelledby.
 *
 * @param img Image.
 * @return True when the alt text is overridden.
 */
const altIsOverridden = ( img: Element ): boolean => {
	const control = img.closest( NAMED_CONTROL );
	return (
		!! control &&
		( !! ( control.getAttribute( 'aria-label' ) ?? '' ).trim() ||
			!! ( control.getAttribute( 'aria-labelledby' ) ?? '' ).trim() )
	);
};

const isExcluded = ( el: Element ) =>
	ENGINE_EXCLUDE.some( ( selector ) => !! el.closest( selector ) );

/**
 * Whether an image's non-empty alt text reaches screen readers: it isn't
 * decorative, hidden, a tracking pixel or overridden by a named control.
 *
 * @param img Image.
 * @return True when the alt text is announced.
 */
const altIsAnnounced = ( img: Element ): boolean =>
	( img.getAttribute( 'alt' ) ?? '' ).trim() !== '' &&
	! isPresentational( img ) &&
	! isHiddenFromAT( img ) &&
	! isTrackingPixel( img ) &&
	! altIsOverridden( img );

/**
 * Image source without query and WordPress size suffix, so the responsive
 * copies of one upload ("photo-300x200.jpg", "photo.jpg?w=800") compare equal.
 *
 * @param img Image.
 * @return Comparable source.
 */
const sourceKey = ( img: Element ): string => {
	const url = parseUrl( img.getAttribute( 'src' ), img.ownerDocument );
	if ( ! url ) {
		return img.getAttribute( 'src' ) ?? '';
	}
	return `${ url.host }${ url.pathname.replace(
		/-\d+x\d+(?=\.[a-z0-9]+$)/i,
		''
	) }`.toLowerCase();
};

/**
 * Whether the alt text repeats nearby text or another image's alt text.
 *
 * @param img Image.
 * @return True when redundant.
 */
const isRedundant = ( img: Element ): boolean => {
	const alt = normalizeText( img.getAttribute( 'alt' ) );

	if ( alt === normalizeText( img.getAttribute( 'title' ) ) ) {
		return true;
	}

	// Link text next to the image ("<a>Home <img alt="Home"></a>"); the image's
	// own alt is not part of textContent.
	const link = closestLink( img );
	if ( link && alt === normalizeText( link.textContent ) ) {
		return true;
	}

	const caption =
		img.closest( 'figure' )?.querySelector( 'figcaption' ) ??
		img.closest( '.wp-caption' )?.querySelector( '.wp-caption-text' );
	if ( caption && alt === normalizeText( caption.textContent ) ) {
		return true;
	}

	// The same alt on a different image, unless it links to the same place.
	const href = link?.getAttribute( 'href' ) ?? null;
	const key = sourceKey( img );
	return Array.from( img.ownerDocument.querySelectorAll( 'img[alt]' ) ).some(
		( other ) =>
			other !== img &&
			! isExcluded( other ) &&
			altIsAnnounced( other ) &&
			normalizeText( other.getAttribute( 'alt' ) ) === alt &&
			sourceKey( other ) !== key &&
			! (
				href !== null &&
				closestLink( other )?.getAttribute( 'href' ) === href
			)
	);
};

/**
 * Whether an image or embed may be animated. Decided from the URL only: the
 * engine never downloads anything. The server confirms images stored on the
 * site (Scan\AnimatedImage) and drops static ones.
 *
 * @param el img or iframe.
 * @return True when it may be animated.
 */
export const mayBeAnimated = ( el: Element ): boolean => {
	const doc = el.ownerDocument;
	const src = el.getAttribute( 'src' );
	if ( isHost( src, doc, ANIMATION_HOSTS ) ) {
		return true;
	}
	if ( el.localName !== 'img' ) {
		return false;
	}
	if ( /^data:image\/(gif|webp|apng)/i.test( src ?? '' ) ) {
		return true;
	}
	return ANIMATABLE.includes( fileExtension( src, doc ) );
};

export const IMAGE_RULES: readonly CustomRule[] = [
	{
		id: 'accessus-img-alt-invalid',
		description:
			'Alt text that is a file name, a number, a generic word ("image", "logo") or starts with "image of" describes nothing.',
		selector: 'img[alt]',
		matches: altIsAnnounced,
		evaluate: ( img ) =>
			altTextProblem(
				img.getAttribute( 'alt' )!,
				fileBaseName( img.getAttribute( 'src' ), img.ownerDocument )
			) === null,
	},
	{
		id: 'accessus-img-alt-long',
		description: `Alt text over ${ ALT_MAX_LENGTH } characters is hard to listen to; move details to a caption or nearby text.`,
		selector: 'img[alt]',
		matches: altIsAnnounced,
		evaluate: ( img ) =>
			img.getAttribute( 'alt' )!.trim().replace( /\s+/g, ' ' ).length <=
			ALT_MAX_LENGTH,
	},
	{
		id: 'accessus-img-alt-redundant',
		description:
			"Alt text that repeats the image's title, its link text, its caption or another image's alt text is read twice.",
		selector: 'img[alt]',
		matches: altIsAnnounced,
		evaluate: ( img ) => ! isRedundant( img ),
	},
	{
		id: 'accessus-img-animated',
		description:
			'Animated images (GIF, WebP, APNG) that run longer than 5 seconds need a way to pause them.',
		selector: 'img, iframe',
		// Visual rule: aria-hidden content is still seen (hidden-content policy, constants.ts).
		excludeHidden: false,
		// Decorative animations still move, so alt="" or aria-hidden don't exempt them.
		matches: ( el ) =>
			! ( el.localName === 'img' && isTrackingPixel( el ) ) &&
			mayBeAnimated( el ),
		evaluate: () => false,
	},
	{
		id: 'accessus-longdesc-invalid',
		description:
			'A longdesc must point to a page or element with the long description, not be empty or point to an image.',
		selector: 'img[longdesc]',
		matches: ( img ) => ! isHiddenFromAT( img ),
		evaluate: ( img ) => {
			const value = ( img.getAttribute( 'longdesc' ) ?? '' ).trim();
			const doc = img.ownerDocument;
			if ( value === '' ) {
				return false;
			}
			if ( value.startsWith( '#' ) ) {
				const id = value.slice( 1 );
				return id !== '' && !! doc.getElementById( id );
			}
			const url = parseUrl( value, doc );
			if ( ! url || ! /^https?:$/.test( url.protocol ) ) {
				return false;
			}
			return ! IMAGE_EXTENSIONS.includes( fileExtension( value, doc ) );
		},
	},
];
