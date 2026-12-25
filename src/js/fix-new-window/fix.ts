/**
 * The new tab fix (M2-20): links that open a new tab say so, or stop doing it.
 * Run again for links that load later.
 */

export interface NewWindowConfig {
	/** warn or remove. */
	mode: string;
	text: string;
}

/** Marks a link already done. */
const DONE = 'accessusNewWindow';

/** Hides text visually, keeping it for screen readers. */
const HIDDEN =
	'position:absolute;width:1px;height:1px;margin:-1px;padding:0;overflow:hidden;clip-path:inset(50%);white-space:nowrap;border:0';

/**
 * Fix what's under an element.
 *
 * @param root   Document or element.
 * @param config Config.
 * @return How many changed.
 */
export function fixNewWindows(
	root: ParentNode,
	config: NewWindowConfig
): number {
	let count = 0;
	for ( const link of root.querySelectorAll< HTMLAnchorElement >(
		'a[target="_blank" i]'
	) ) {
		if ( 'remove' === config.mode ) {
			link.removeAttribute( 'target' );
			++count;
		} else if ( ! link.dataset[ DONE ] ) {
			const doc = link.ownerDocument;
			const icon = doc.createElement( 'span' );
			icon.setAttribute( 'aria-hidden', 'true' );
			icon.textContent = ' ↗';
			const note = doc.createElement( 'span' );
			note.setAttribute( 'style', HIDDEN );
			note.textContent = ` ${ config.text }`;
			link.append( icon, note );
			link.dataset[ DONE ] = '1';
			++count;
		}
	}
	return count;
}
