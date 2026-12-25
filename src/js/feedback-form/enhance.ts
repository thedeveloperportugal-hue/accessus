/**
 * What the feedback form's script adds (Feedback\FormView). The form works
 * without it.
 */

/** The form's wrapper. */
export const FORM_ID = 'accessus-feedback';

/**
 * Move the focus to a sent form's result. Before sending, fill in the page
 * field with the page the visitor came from, when it's on this site: the
 * form is often on a page of its own.
 *
 * @param doc      Document.
 * @param href     This page's address.
 * @param referrer The page the visitor came from, or ''.
 */
export function enhance( doc: Document, href: string, referrer: string ): void {
	const root = doc.getElementById( FORM_ID );
	if ( ! root ) {
		return;
	}
	const result = doc.getElementById( `${ FORM_ID }-result` );
	if ( result ) {
		result.focus();
		linkErrors( doc, result );
		return;
	}
	const page = doc.getElementById(
		`${ FORM_ID }-page`
	) as HTMLInputElement | null;
	if ( ! page || ! referrer || page.value !== page.defaultValue ) {
		return;
	}
	try {
		const from = new URL( referrer );
		const here = new URL( href );
		from.hash = '';
		here.hash = '';
		if ( from.origin === here.origin && from.href !== here.href ) {
			page.value = from.href;
		}
	} catch {
		// Not an address: leave the field as it is.
	}
}

/**
 * Make the error summary's links show each field's label as well as focus
 * the field.
 *
 * @param doc    Document.
 * @param result The summary.
 */
function linkErrors( doc: Document, result: HTMLElement ): void {
	for ( const link of result.querySelectorAll< HTMLAnchorElement >(
		'a[href^="#"]'
	) ) {
		link.addEventListener( 'click', ( event ) => {
			const field = doc.getElementById(
				link.getAttribute( 'href' )!.slice( 1 )
			);
			if ( ! field ) {
				return;
			}
			event.preventDefault();
			field.focus( { preventScroll: true } );
			doc.querySelector(
				`label[for="${ field.id }"]`
			)?.scrollIntoView?.();
		} );
	}
}
