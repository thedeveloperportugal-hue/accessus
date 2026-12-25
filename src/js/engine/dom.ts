/**
 * DOM helpers shared by custom rules.
 *
 * Every rule must use these instead of its own visibility logic, so hidden and
 * visually-hidden content is treated the same way everywhere. Hidden-element
 * false positives were the largest group of accuracy complaints about
 * comparable checkers.
 */

/**
 * Computed style of an element, or null outside a window.
 *
 * @param el Element.
 * @return Style.
 */
function style( el: Element ): CSSStyleDeclaration | null {
	return el.ownerDocument.defaultView?.getComputedStyle( el ) ?? null;
}

/**
 * Whether an element is rendered at all: not display:none on it or an
 * ancestor, not inside an ancestor with content-visibility:hidden (as
 * hidden="until-found" sets), and not visibility:hidden or collapse. Nobody
 * perceives content that isn't rendered.
 *
 * The computed style decides, not the hidden attribute: browsers hide [hidden]
 * with display:none, but site CSS that sets display on the element shows it
 * again, and then people (and screen readers) get it.
 *
 * @param el Element.
 * @return True when rendered.
 */
export function isRendered( el: Element ): boolean {
	const own = style( el );
	if (
		own &&
		( own.visibility === 'hidden' || own.visibility === 'collapse' )
	) {
		return false;
	}
	for (
		let current: Element | null = el;
		current;
		current = current.parentElement
	) {
		const s = style( current );
		if (
			s?.display === 'none' ||
			( current !== el &&
				s?.getPropertyValue( 'content-visibility' ) === 'hidden' )
		) {
			return false;
		}
	}
	return true;
}

/**
 * Whether an element is inside an inert subtree: still visible, but it can't
 * be focused or operated, and assistive technology skips it.
 *
 * @param el Element.
 * @return True when inert.
 */
export function isInert( el: Element ): boolean {
	return !! el.closest( '[inert]' );
}

/**
 * Whether an element is hidden from assistive technology: not rendered, inert,
 * or inside aria-hidden="true".
 *
 * Screen-reader-only content is NOT hidden from assistive technology; see
 * isScreenReaderOnly().
 *
 * @param el Element.
 * @return True when screen readers cannot reach it.
 */
export function isHiddenFromAT( el: Element ): boolean {
	return (
		! isRendered( el ) ||
		isInert( el ) ||
		!! el.closest( '[aria-hidden="true"]' )
	);
}

/**
 * Whether people can see an element on screen: rendered and not
 * screen-reader-only. aria-hidden and inert content is still seen.
 *
 * @param el Element.
 * @return True when visible on screen.
 */
export function isVisibleOnScreen( el: Element ): boolean {
	return isRendered( el ) && ! isScreenReaderOnly( el );
}

const SR_ONLY_CLASSES = [
	'screen-reader-text',
	'sr-only',
	'visually-hidden',
	'screen-reader-only',
	'text-format-sr-only',
];

/**
 * Whether an element (or an ancestor) is screen-reader-only: hidden on screen
 * but still read by screen readers. Common "sr-only" classes, clip / clip-path
 * tricks, 1px boxes, or off-screen positioning.
 *
 * @param el Element.
 * @return True when visually hidden.
 */
export function isScreenReaderOnly( el: Element ): boolean {
	for (
		let current: Element | null = el;
		current;
		current = current.parentElement
	) {
		if (
			SR_ONLY_CLASSES.some( ( c ) => current?.classList.contains( c ) )
		) {
			return true;
		}

		const s = style( current );
		if ( ! s ) {
			continue;
		}
		// clip: rect(...) with every edge at 1px or less leaves nothing visible.
		// Browsers serialize it differently (e.g. "rect(0px, 0px, 0px, 0px)" or
		// "rect(0px)"), so compare the numbers rather than the text.
		const rect = /rect\(([^)]*)\)/.exec( s.clip );
		const edges = rect
			? rect[ 1 ]
					.split( /[\s,]+/ )
					.filter( Boolean )
					.map( ( value ) => parseFloat( value ) )
			: [];
		if (
			( edges.length > 0 && edges.every( ( value ) => value <= 1 ) ) ||
			/inset\( ?50% ?\)/.test( s.clipPath )
		) {
			return true;
		}
		if (
			( s.width === '1px' || s.width === '0px' ) &&
			( s.height === '1px' || s.height === '0px' ) &&
			s.overflow === 'hidden'
		) {
			return true;
		}
		if (
			( s.position === 'absolute' || s.position === 'fixed' ) &&
			( parseFloat( s.left ) <= -999 || parseFloat( s.top ) <= -999 )
		) {
			return true;
		}
	}
	return false;
}

/**
 * Whether an element has role="none" or role="presentation".
 *
 * @param el Element.
 * @return True when presentational.
 */
export function isPresentational( el: Element ): boolean {
	const role = el.getAttribute( 'role' )?.trim().split( /\s+/ )[ 0 ];
	return role === 'none' || role === 'presentation';
}

/**
 * Whether an image is a 1x1 (or 0x0) tracking pixel by its width/height
 * attributes or inline size.
 *
 * @param img Image element.
 * @return True for tracking pixels.
 */
export function isTrackingPixel( img: Element ): boolean {
	const size = ( value: string | null ) =>
		value === null ? NaN : parseFloat( value );
	const width = size(
		img.getAttribute( 'width' ) ?? ( img as HTMLElement ).style?.width
	);
	const height = size(
		img.getAttribute( 'height' ) ?? ( img as HTMLElement ).style?.height
	);
	return width <= 1 && height <= 1;
}

/**
 * Closest ancestor (or self) that is a link: a[href], area[href] or role="link".
 *
 * @param el Element.
 * @return The link, or null.
 */
export function closestLink( el: Element ): Element | null {
	return el.closest( 'a[href], area[href], [role="link"]' );
}
