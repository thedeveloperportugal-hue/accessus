/**
 * The skip link fix (M2-20): a link to the first target on the page, unless
 * the page has a skip link already.
 */

export interface SkipLinkConfig {
	/** CSS selectors, in order. */
	targets: string[];
	text: string;
}

/**
 * Whether a page starts with a skip link: an in-page link among its first few
 * focusable elements.
 *
 * @param doc Document.
 * @return Whether it has one.
 */
function hasSkipLink( doc: Document ): boolean {
	return [ ...doc.querySelectorAll< HTMLAnchorElement >( 'body a[href]' ) ]
		.slice( 0, 5 )
		.some( ( link ) => {
			const href = link.getAttribute( 'href' ) ?? '';
			return (
				href.length > 1 &&
				href.startsWith( '#' ) &&
				/skip/i.test( `${ link.textContent } ${ link.className }` )
			);
		} );
}

/**
 * The first target on the page. A selector that isn't valid is skipped.
 *
 * @param doc     Document.
 * @param targets Selectors.
 * @return Element, or null.
 */
function findTarget( doc: Document, targets: string[] ): HTMLElement | null {
	for ( const selector of targets ) {
		try {
			const element = doc.querySelector< HTMLElement >( selector );
			if ( element ) {
				return element;
			}
		} catch {
			// Not a selector.
		}
	}
	return null;
}

/**
 * Add the link.
 *
 * @param doc    Document.
 * @param config Config.
 * @return The link, or null when none was added.
 */
export function addSkipLink(
	doc: Document,
	config: SkipLinkConfig
): HTMLAnchorElement | null {
	const target = findTarget( doc, config.targets );
	if ( ! target || hasSkipLink( doc ) ) {
		return null;
	}
	target.id = target.id || 'accessus-skip-target';
	if ( ! target.hasAttribute( 'tabindex' ) ) {
		target.setAttribute( 'tabindex', '-1' );
	}
	const link = doc.createElement( 'a' );
	link.className = 'accessus-skip-link';
	link.href = `#${ target.id }`;
	link.textContent = config.text;
	doc.body.prepend( link );
	return link;
}
