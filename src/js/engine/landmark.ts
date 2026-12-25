/**
 * Finds the landmark (banner, navigation, main, ...) that contains an element.
 */

const LANDMARK_ROLES = [
	'banner',
	'complementary',
	'contentinfo',
	'form',
	'main',
	'navigation',
	'region',
	'search',
];

/** Elements inside which <header>/<footer> are not page-level landmarks. */
const SECTIONING = 'article, aside, main, nav, section';

/**
 * Whether an element has an accessible name from aria-label or aria-labelledby.
 *
 * @param el Element.
 * @return True when named.
 */
function hasName( el: Element ): boolean {
	return (
		!! el.getAttribute( 'aria-label' )?.trim() ||
		!! el.getAttribute( 'aria-labelledby' )?.trim() ||
		!! el.getAttribute( 'title' )?.trim()
	);
}

/**
 * Landmark role of an element, or "" when it is not a landmark.
 *
 * @param el Element.
 * @return Role.
 */
export function landmarkRole( el: Element ): string {
	const explicit = el.getAttribute( 'role' )?.trim().split( /\s+/ )[ 0 ];
	if ( explicit ) {
		return LANDMARK_ROLES.includes( explicit ) ? explicit : '';
	}

	switch ( el.localName ) {
		case 'main':
			return 'main';
		case 'nav':
			return 'navigation';
		case 'aside':
			return 'complementary';
		case 'search':
			return 'search';
		case 'header':
			return el.parentElement?.closest( SECTIONING ) ? '' : 'banner';
		case 'footer':
			return el.parentElement?.closest( SECTIONING ) ? '' : 'contentinfo';
		case 'section':
			return hasName( el ) ? 'region' : '';
		case 'form':
			return hasName( el ) ? 'form' : '';
		default:
			return '';
	}
}

/**
 * Nearest landmark containing an element (or the element itself).
 *
 * @param el Element.
 * @return The landmark element and its role, or null outside any landmark.
 */
export function nearestLandmark(
	el: Element
): { element: Element; role: string } | null {
	for (
		let current: Element | null = el;
		current;
		current = current.parentElement
	) {
		const role = landmarkRole( current );
		if ( role ) {
			return { element: current, role };
		}
	}
	return null;
}
