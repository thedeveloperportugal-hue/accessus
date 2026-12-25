/**
 * Small DOM helpers for the admin screens built without React.
 */

export type Attrs = Record< string, string | boolean | undefined >;

/**
 * Create an element.
 *
 * @param doc      Document.
 * @param tag      Tag name.
 * @param attrs    Attributes; true for a bare attribute, false or undefined to leave it out.
 * @param children Child nodes or text.
 * @return Element.
 */
export function h< K extends keyof HTMLElementTagNameMap >(
	doc: Document,
	tag: K,
	attrs: Attrs = {},
	...children: Array< Node | string >
): HTMLElementTagNameMap[ K ] {
	const element = doc.createElement( tag );
	for ( const [ name, value ] of Object.entries( attrs ) ) {
		if ( value === true ) {
			element.setAttribute( name, '' );
		} else if ( typeof value === 'string' ) {
			element.setAttribute( name, value );
		}
	}
	element.append( ...children );
	return element;
}
