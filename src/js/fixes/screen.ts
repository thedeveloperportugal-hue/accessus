/**
 * Accessus > Fixes (M2-18): each fix with what it changes, a checkbox
 * that turns it on at once, and its options. Plain DOM with core admin
 * classes, like the other screens; results are announced in one polite live
 * region.
 */

/**
 * WordPress dependencies
 */
import { __, _n, sprintf } from '@wordpress/i18n';

/**
 * Internal dependencies
 */
import { h } from '../shared/dom';
import type { FixesApi, FixesData, FixItem, FixOption } from './api';

/** Element the screen is built in (Admin\FixesScreen::render()). */
export const ROOT_ID = 'accessus-fixes-app';

export interface FixesDeps {
	api: FixesApi;
}

/**
 * How much a fix has been used.
 *
 * @param pages Pages.
 * @return Text.
 */
export function usedText( pages: number ): string {
	return sprintf(
		/* translators: %d: number of pages. */
		_n(
			'Changed %d page in the last 30 days’ scans.',
			'Changed %d pages in the last 30 days’ scans.',
			pages,
			'accessus'
		),
		pages
	);
}

/**
 * What's announced when a fix changes.
 *
 * @param title The fix's name.
 * @param on    Whether it's on now.
 * @return Text.
 */
function onOffText( title: string, on: boolean ): string {
	return on
		? /* translators: %s: a fix's name. */
			sprintf( __( '%s is on.', 'accessus' ), title )
		: /* translators: %s: a fix's name. */
			sprintf( __( '%s is off.', 'accessus' ), title );
}

export class FixesScreen {
	/** Resolves once the fixes are shown. */
	public readonly ready: Promise< void >;

	private readonly doc: Document;

	private readonly deps: FixesDeps;

	private readonly root: HTMLElement;

	private readonly announce: HTMLElement;

	private readonly error: HTMLElement;

	private readonly body: HTMLElement;

	constructor( root: HTMLElement, deps: FixesDeps ) {
		this.doc = root.ownerDocument;
		this.deps = deps;
		this.announce = h( this.doc, 'div', {
			role: 'status',
			'aria-live': 'polite',
			class: 'screen-reader-text',
		} );
		this.error = h( this.doc, 'div', {
			class: 'notice notice-error inline',
			hidden: true,
		} );
		this.body = h( this.doc, 'div', {} );
		this.root = h(
			this.doc,
			'div',
			{ class: 'accessus-fixes' },
			this.announce,
			this.error,
			this.body
		);
		root.replaceChildren( this.root );
		this.ready = this.load();
	}

	/**
	 * Load and show the fixes.
	 */
	private async load(): Promise< void > {
		this.root.setAttribute( 'aria-busy', 'true' );
		try {
			this.show( await this.deps.api.list() );
		} catch ( error ) {
			this.fail( error );
		} finally {
			this.root.removeAttribute( 'aria-busy' );
		}
	}

	/**
	 * Show the fixes.
	 *
	 * @param data Fixes.
	 */
	private show( data: FixesData ): void {
		const { doc } = this;
		this.body.replaceChildren(
			...data.conflicts.map( ( message ) =>
				h(
					doc,
					'div',
					{ class: 'notice notice-warning inline' },
					h( doc, 'p', {}, message )
				)
			),
			...data.fixes.map( ( fix ) => this.item( fix ) )
		);
	}

	/**
	 * Show and announce an error.
	 *
	 * @param error What went wrong.
	 */
	private fail( error: unknown ): void {
		const message =
			error instanceof Error && error.message
				? error.message
				: __( 'The fixes could not be loaded.', 'accessus' );
		this.error.replaceChildren( h( this.doc, 'p', {}, message ) );
		this.error.hidden = false;
		this.say( message );
	}

	/**
	 * Announce a message, emptying the region first so repeats are read.
	 *
	 * @param message Text.
	 */
	private say( message: string ): void {
		this.announce.textContent = '';
		this.announce.textContent = message;
	}

	/**
	 * One fix.
	 *
	 * @param fix Fix.
	 * @return Element.
	 */
	private item( fix: FixItem ): HTMLElement {
		const { doc, deps } = this;
		const id = `accessus-fix-${ fix.id }`;
		const toggle = h( doc, 'input', {
			id,
			type: 'checkbox',
			'aria-describedby': `${ id }-description`,
		} );
		toggle.checked = fix.enabled;
		toggle.addEventListener( 'change', () => {
			this.error.hidden = true;
			const on = toggle.checked;
			deps.api
				.save( fix.id, { enabled: on } )
				.then( () => this.say( onOffText( fix.title, on ) ) )
				.catch( ( error: unknown ) => {
					toggle.checked = ! on;
					this.fail( error );
				} );
		} );

		const item = h(
			doc,
			'section',
			{ class: 'accessus-fixes-item' },
			h( doc, 'h2', {}, fix.title ),
			h( doc, 'p', { id: `${ id }-description` }, fix.description ),
			h(
				doc,
				'p',
				{},
				toggle,
				' ',
				h( doc, 'label', { for: id }, __( 'Turn on', 'accessus' ) )
			)
		);
		if ( fix.pages > 0 ) {
			item.append( h( doc, 'p', {}, usedText( fix.pages ) ) );
		}
		if ( fix.options.length ) {
			item.append( this.options( fix ) );
		}
		return item;
	}

	/**
	 * A fix's options.
	 *
	 * @param fix Fix.
	 * @return Form.
	 */
	private options( fix: FixItem ): HTMLElement {
		const { doc, deps } = this;
		const read = new Map< string, () => string | boolean >();
		const form = h(
			doc,
			'form',
			{
				'aria-label': sprintf(
					/* translators: %s: a fix's name. */
					__( 'Options for %s', 'accessus' ),
					fix.title
				),
			},
			...fix.options.map( ( option ) =>
				this.option( fix, option, read )
			),
			h(
				doc,
				'p',
				{},
				h(
					doc,
					'button',
					{ type: 'submit', class: 'button' },
					__( 'Save options', 'accessus' )
				)
			)
		);
		form.addEventListener( 'submit', ( event ) => {
			event.preventDefault();
			this.error.hidden = true;
			deps.api
				.save( fix.id, {
					options: Object.fromEntries(
						[ ...read ].map( ( [ name, value ] ) => [
							name,
							value(),
						] )
					),
				} )
				.then( () => this.say( __( 'Options saved.', 'accessus' ) ) )
				.catch( ( error: unknown ) => this.fail( error ) );
		} );
		return form;
	}

	/**
	 * One option.
	 *
	 * @param fix    Fix.
	 * @param option Option.
	 * @param read   Collects how to read each option.
	 * @return Field.
	 */
	private option(
		fix: FixItem,
		option: FixOption,
		read: Map< string, () => string | boolean >
	): HTMLElement {
		const { doc } = this;
		const id = `accessus-fix-${ fix.id }-${ option.name }`;
		const help = option.help
			? h( doc, 'p', { id: `${ id }-help` }, option.help )
			: null;
		const described = help ? { 'aria-describedby': `${ id }-help` } : {};
		let control: HTMLInputElement | HTMLTextAreaElement | HTMLSelectElement;
		if ( 'boolean' === option.type ) {
			const box = h( doc, 'input', {
				id,
				type: 'checkbox',
				...described,
			} );
			box.checked = Boolean( option.value );
			read.set( option.name, () => box.checked );
			control = box;
		} else if ( 'select' === option.type ) {
			const select = h( doc, 'select', { id, ...described } );
			for ( const [ value, label ] of Object.entries(
				option.choices ?? {}
			) ) {
				select.append( h( doc, 'option', { value }, label ) );
			}
			select.value = String( option.value );
			read.set( option.name, () => select.value );
			control = select;
		} else if ( 'color' === option.type ) {
			const color = h( doc, 'input', {
				id,
				type: 'color',
				...described,
			} );
			color.value = String( option.value );
			read.set( option.name, () => color.value );
			control = color;
		} else {
			const text = h( doc, 'textarea', {
				id,
				rows: '3',
				class: 'code',
				...described,
			} );
			text.value = String( option.value );
			read.set( option.name, () => text.value );
			control = text;
		}
		const field = h(
			doc,
			'div',
			{ class: 'accessus-fixes-field' },
			h( doc, 'label', { for: id }, option.label ),
			control
		);
		if ( help ) {
			field.append( help );
		}
		return field;
	}
}

/**
 * Start the screen in its root element.
 *
 * @param doc  Document.
 * @param deps Dependencies.
 * @return The screen, or null when the root isn't on the page.
 */
export function initFixes(
	doc: Document,
	deps: FixesDeps
): FixesScreen | null {
	const root = doc.getElementById( ROOT_ID );
	return root ? new FixesScreen( root, deps ) : null;
}
