/**
 * Link rules (M1-01a): new windows, improper links, linked documents, URL link
 * text and broken in-page links. Fixtures: tests/js/rules/fixtures.ts.
 */

/**
 * Internal dependencies
 */
import { isHiddenFromAT, isPresentational } from '../dom';
import { accessibleName, type CustomRule } from './framework';
import { describedByText } from './names';
import { fileExtension, parseUrl } from './urls';

/** Words that warn about a new window or tab, in the most common EU languages. */
export const NEW_WINDOW_PHRASES = [
	// English
	'new window',
	'new tab',
	'new browser window',
	'new browser tab',
	// German
	'neues fenster',
	'neuen fenster',
	'neuem fenster',
	'neuer tab',
	'neuen tab',
	'neuem tab',
	// French
	'nouvelle fenêtre',
	'nouvel onglet',
	// Spanish
	'nueva ventana',
	'nueva pestaña',
	// Italian
	'nuova finestra',
	'nuova scheda',
	// Dutch
	'nieuw venster',
	'nieuw tabblad',
	// Polish
	'nowe okno',
	'nowym oknie',
	'nowa karta',
	'nowej karcie',
];

/** Document types that must be checked separately (WCAG applies to them too). */
export const PDF_EXTENSIONS = [ 'pdf' ];
export const OFFICE_EXTENSIONS = [
	'doc',
	'docx',
	'docm',
	'dot',
	'dotx',
	'xls',
	'xlsx',
	'xlsm',
	'xlt',
	'xltx',
	'ppt',
	'pptx',
	'pptm',
	'pps',
	'ppsx',
	'pot',
	'potx',
];
export const OTHER_DOCUMENT_EXTENSIONS = [
	'rtf',
	'wpd',
	'odt',
	'ods',
	'odp',
	'odg',
	'sxw',
	'sxc',
	'sxd',
	'sxi',
	'pages',
	'key',
	'numbers',
	'epub',
];

/** Roles that make an <a> a widget; the role tells users what it does. */
const WIDGET_ROLES = [
	'button',
	'tab',
	'slider',
	'switch',
	'checkbox',
	'radio',
	'option',
	'menuitemcheckbox',
	'menuitemradio',
];

const DOCUMENT_LINK = 'a[href], area[href]';

const reachable = ( link: Element ) =>
	! isHiddenFromAT( link ) && ! isPresentational( link );

/**
 * Whether a link opens a new window: target="_blank", or a named target that
 * isn't a frame on this page.
 *
 * @param link Link.
 * @return True when it opens a new window or tab.
 */
const opensNewWindow = ( link: Element ): boolean => {
	const target = ( link.getAttribute( 'target' ) ?? '' ).trim().toLowerCase();
	if ( target === '' || [ '_self', '_parent', '_top' ].includes( target ) ) {
		return false;
	}
	if ( target === '_blank' ) {
		return true;
	}
	const frames = link.ownerDocument.querySelectorAll(
		'iframe[name], frame[name]'
	);
	return ! Array.from( frames ).some(
		( frame ) => frame.getAttribute( 'name' )!.toLowerCase() === target
	);
};

/**
 * A document link rule: links whose path ends in one of the extensions.
 *
 * @param id          Rule ID.
 * @param description Description.
 * @param extensions  File extensions.
 * @return Rule.
 */
const documentLinkRule = (
	id: string,
	description: string,
	extensions: readonly string[]
): CustomRule => ( {
	id,
	description,
	selector: DOCUMENT_LINK,
	matches: reachable,
	evaluate: ( link ) =>
		! extensions.includes(
			fileExtension( link.getAttribute( 'href' ), link.ownerDocument )
		),
} );

/**
 * A URL reduced for comparison: no scheme, "www.", query, fragment or trailing slash.
 *
 * @param url URL or link text.
 * @return Comparable form.
 */
const bareUrl = ( url: string ) =>
	url
		.trim()
		.toLowerCase()
		.replace( /^[a-z][a-z0-9+.-]*:\/\//, '' )
		.replace( /^www\./, '' )
		.replace( /[?#].*$/, '' )
		.replace( /\/+$/, '' );

export const LINK_RULES: readonly CustomRule[] = [
	{
		id: 'accessus-link-blank',
		description:
			'Links that open a new window or tab should say so (for example "opens in a new tab").',
		selector: 'a[target], area[target]',
		matches: ( link ) =>
			link.hasAttribute( 'href' ) &&
			reachable( link ) &&
			opensNewWindow( link ),
		evaluate: ( link ) => {
			const text = [
				accessibleName( link ),
				describedByText( link ),
				link.getAttribute( 'title' ) ?? '',
			]
				.join( ' ' )
				.toLowerCase()
				.replace( /\s+/g, ' ' );
			return NEW_WINDOW_PHRASES.some( ( phrase ) =>
				text.includes( phrase )
			);
		},
	},
	{
		id: 'accessus-link-improper',
		description:
			'Links must go somewhere. An <a> with href="#", an empty href, javascript: or no href but focusable acts as a button and needs a button (or role="button").',
		selector: 'a',
		matches: ( link ) => ! isHiddenFromAT( link ),
		evaluate: ( link ) => {
			const roles = ( link.getAttribute( 'role' ) ?? '' )
				.toLowerCase()
				.split( /\s+/ );
			if ( roles.some( ( role ) => WIDGET_ROLES.includes( role ) ) ) {
				return true;
			}
			if (
				roles.includes( 'menuitem' ) &&
				link.hasAttribute( 'aria-expanded' )
			) {
				return true;
			}

			const href = link.getAttribute( 'href' );
			if ( href === null ) {
				// Without href an <a> is a placeholder or named anchor: valid unless
				// it is made focusable, which turns it into an unlabeled control.
				const tabindex = link.getAttribute( 'tabindex' );
				return tabindex === null || parseInt( tabindex, 10 ) < 0;
			}

			const value = href.trim().toLowerCase();
			if (
				value === '' ||
				value === '#' ||
				value.startsWith( 'javascript:' ) ||
				value.startsWith( 'data:' ) ||
				value.startsWith( 'file:' )
			) {
				return false;
			}
			// Only an absolute URL can be malformed; relative ones resolve
			// against the page (and can't be checked without a base URL).
			return (
				! value.includes( '://' ) ||
				parseUrl( href, link.ownerDocument ) !== null
			);
		},
	},
	documentLinkRule(
		'accessus-link-pdf',
		'Links to PDF documents: the PDF must be accessible too, or offer an accessible alternative.',
		PDF_EXTENSIONS
	),
	documentLinkRule(
		'accessus-link-ms-office-file',
		'Links to Word, Excel or PowerPoint files: the file must be accessible too.',
		OFFICE_EXTENSIONS
	),
	documentLinkRule(
		'accessus-link-non-html-file',
		'Links to other document formats (RTF, OpenDocument, Pages, Keynote, EPUB): the file must be accessible too.',
		OTHER_DOCUMENT_EXTENSIONS
	),
	{
		id: 'accessus-link-text-is-url',
		description:
			'A URL as link text is read character by character; describe the destination instead.',
		selector: 'a[href], area[href], [role="link"]',
		matches: reachable,
		evaluate: ( link ) => {
			const href = ( link.getAttribute( 'href' ) ?? '' ).trim();
			if ( /^(mailto|tel|sms):/i.test( href ) ) {
				return true;
			}
			const name = accessibleName( link );
			if ( name === '' ) {
				return true;
			}
			if ( /(https?:\/\/|www\.)\S+/i.test( name ) ) {
				return false;
			}
			// "example.com/contact" as the text of a link to that address.
			return ! (
				href !== '' &&
				! /\s/.test( name ) &&
				name.includes( '.' ) &&
				bareUrl( name ) === bareUrl( href )
			);
		},
	},
	{
		id: 'accessus-broken-skip-anchor-link',
		description:
			'Links to a part of the same page ("#content") need an element with that id (or an <a name>).',
		selector: 'a[href^="#"], area[href^="#"]',
		matches: ( link ) =>
			link.getAttribute( 'href' )!.trim() !== '#' &&
			( link.getAttribute( 'role' ) ?? '' ).toLowerCase() !== 'button' &&
			! isHiddenFromAT( link ),
		evaluate: ( link ) => {
			let fragment = link.getAttribute( 'href' )!.trim().slice( 1 );
			try {
				fragment = decodeURIComponent( fragment );
			} catch {
				// Use it as written.
			}
			// Script routes and actions, not anchors: "#/about", "#!/x", "#action=popup".
			if (
				/^[/!]/.test( fragment ) ||
				fragment.includes( '=' ) ||
				fragment.toLowerCase() === 'top'
			) {
				return true;
			}
			const doc = link.ownerDocument;
			return (
				!! doc.getElementById( fragment ) ||
				Array.from( doc.getElementsByName( fragment ) ).some(
					( el ) => el.localName === 'a'
				)
			);
		},
	},
];
