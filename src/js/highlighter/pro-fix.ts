/**
 * The note under "How to fix" for issues Accessus Pro can fix from this
 * panel, when Pro isn't active and its previews are on (Admin\ProMention,
 * "page-fix"). Only words and a link: the fixing is Pro's own code.
 */

/**
 * WordPress dependencies
 */
import { __ } from '@wordpress/i18n';

/** The rules Accessus Pro fixes from the highlighter. */
export const PRO_FIXABLE_RULES: readonly string[] = [
	'img_alt_missing',
	'img_alt_empty',
	'img_alt_invalid',
	'img_alt_long',
	'img_alt_redundant',
	'img_linked_alt_missing',
	'img_linked_alt_empty',
	'empty_link',
	'empty_button',
	'label_in_name',
	'link_ambiguous_text',
	'link_text_is_url',
	'link_blank',
	'iframe_missing_title',
];

/** Printed by PHP (Frontend\Highlighter::config()). */
export interface ProFixNote {
	/** Pro's website. */
	url: string;
	/** Where "Hide" posts: admin-post.php, with its fields. */
	hide: {
		action: string;
		fields: Record< string, string >;
	};
}

/**
 * The note: what Pro does here, a link to its website (new tab), and Hide.
 *
 * @param doc  Document.
 * @param note Its link and the Hide form's fields.
 * @return Element.
 */
export function proFixNote( doc: Document, note: ProFixNote ): HTMLElement {
	const make = < K extends keyof HTMLElementTagNameMap >(
		tag: K,
		className: string,
		text = ''
	): HTMLElementTagNameMap[ K ] => {
		const el = doc.createElement( tag );
		if ( className ) {
			el.className = className;
		}
		el.textContent = text;
		return el;
	};

	const box = make( 'div', 'accessus-hl__pro' );
	box.setAttribute( 'role', 'group' );
	box.setAttribute( 'aria-labelledby', 'accessus-hl-pro-title' );
	const badge = make(
		'p',
		'accessus-hl__pro-badge',
		__( 'Accessus Pro', 'accessus' )
	);
	const title = make( 'h4', '', __( 'Fix it right here', 'accessus' ) );
	title.id = 'accessus-hl-pro-title';
	const text = make(
		'p',
		'',
		__(
			'With Accessus Pro you type the fix in this panel and save it to the page, without opening the editor. Each change is saved as a revision you can undo.',
			'accessus'
		)
	);

	const link = make(
		'a',
		'accessus-hl__button accessus-hl__button--primary',
		__( 'Unlock with Pro', 'accessus' )
	);
	link.href = note.url;
	link.target = '_blank';
	link.rel = 'noopener';
	link.append(
		make(
			'span',
			'accessus-hl__sr',
			` ${ __( '(opens in a new tab)', 'accessus' ) }`
		)
	);

	const form = make( 'form', 'accessus-hl__pro-actions' );
	form.method = 'post';
	form.action = note.hide.action;
	for ( const [ name, value ] of Object.entries( note.hide.fields ) ) {
		const input = doc.createElement( 'input' );
		input.type = 'hidden';
		input.name = name;
		input.value = value;
		form.append( input );
	}
	const hide = make(
		'button',
		'accessus-hl__link',
		__( 'Hide', 'accessus' )
	);
	hide.type = 'submit';
	hide.setAttribute( 'aria-describedby', title.id );
	form.prepend( link );
	form.append( hide );

	box.append( badge, title, text, form );
	return box;
}
