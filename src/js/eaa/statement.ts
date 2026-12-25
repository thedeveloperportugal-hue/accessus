/**
 * The EAA Center's statement editor (M3-05): the statement's sections in
 * order, each field with its help and source, prefilled from the scans and
 * the site, saved automatically, with what's still needed to publish and a
 * preview.
 *
 * - **Prefill:** a new draft is filled in from the scan results and what the
 *   site knows (POST /statements/draft/prefill); "Fill in from the scan
 *   results" does it again, keeping what was written.
 * - **Autosave:** a change is saved a moment after the typing stops, with
 *   the draft's revision. "Saved" is shown and announced. When someone else
 *   saved since, saving stops and the screen says to reload.
 * - **"Fully compliant"** asks for confirmation of what it claims.
 * - **Languages:** each has its own draft; switching saves first.
 */

/**
 * WordPress dependencies
 */
import { __, sprintf } from '@wordpress/i18n';

/**
 * Internal dependencies
 */
import { RestError } from '../scanner/rest';
import { h } from '../shared/dom';
import { asNode, safely, statementPanels } from '../shared/slots';
import type {
	Draft,
	EaaApi,
	Field,
	Item,
	ItemField,
	StatementForm,
	StatementValues,
	Suggestions,
} from './api';

export interface StatementDeps {
	api: EaaApi;
	confirm: ( message: string ) => boolean;
	/** Milliseconds after the last change before saving. */
	delay?: number;
	/** The language to open first. */
	lang?: string;
}

/** Key prefix of the items made from the scans (Statement\NonAccessible). */
const SCAN_ITEM = 'rule:';

/**
 * A language's name.
 *
 * @param code ISO 639-1 code.
 * @return Name.
 */
export function languageName( code: string ): string {
	const names: Record< string, string > = {
		en: __( 'English', 'accessus' ),
		de: __( 'German', 'accessus' ),
		fr: __( 'French', 'accessus' ),
		es: __( 'Spanish', 'accessus' ),
		it: __( 'Italian', 'accessus' ),
		nl: __( 'Dutch', 'accessus' ),
		pl: __( 'Polish', 'accessus' ),
	};
	return names[ code ] ?? code;
}

/**
 * A control's element ID.
 *
 * @param field Field ID.
 * @param item  Item key, for an item's field.
 * @param sub   The item field's ID.
 * @return ID.
 */
export function controlId( field: string, item = '', sub = '' ): string {
	return [ 'accessus-st', field, item.replace( /[^A-Za-z0-9_-]/g, '-' ), sub ]
		.filter( Boolean )
		.join( '-' );
}

export class StatementEditor {
	/** Resolves once the editor is shown. */
	public readonly ready: Promise< void >;

	private readonly doc: Document;

	private readonly deps: StatementDeps;

	private readonly root: HTMLElement;

	private readonly announce: HTMLElement;

	private form: StatementForm | null = null;

	private suggestions: Suggestions | null = null;

	private draft: Draft | null = null;

	private lang = 'en';

	/** A language asked for that can't be chosen yet, shown in English instead. */
	private fellBack = '';

	private timer: ReturnType< typeof setTimeout > | null = null;

	private saving: Promise< void > | null = null;

	/** A change came in while saving. */
	private dirty = false;

	/** Someone else saved: stop saving. */
	private stale = false;

	private status!: HTMLElement;

	private ready_!: HTMLElement;

	private fields!: HTMLElement;

	private previewBox!: HTMLElement;

	private publishBox!: HTMLElement;

	private panelsBox!: HTMLElement;

	private items: Item[] = [];

	constructor( root: HTMLElement, deps: StatementDeps ) {
		this.doc = root.ownerDocument;
		this.deps = deps;
		this.root = root;
		this.announce = h( this.doc, 'div', {
			role: 'status',
			'aria-live': 'polite',
			class: 'screen-reader-text',
		} );
		this.lang = deps.lang ?? this.lang;
		this.ready = this.load();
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
	 * Load the form, the suggestions and the draft, prefilling a new one.
	 */
	private async load(): Promise< void > {
		this.root.setAttribute( 'aria-busy', 'true' );
		try {
			const [ form, suggestions ] = await Promise.all( [
				this.deps.api.form(),
				this.deps.api.suggestions(),
			] );
			this.form = form;
			this.suggestions = suggestions;
			if ( ! this.isAvailable( this.lang ) ) {
				this.fellBack = this.lang;
				this.lang = 'en';
			}
			await this.open( this.lang );
		} catch ( error ) {
			this.root.replaceChildren(
				this.announce,
				h(
					this.doc,
					'div',
					{ class: 'notice notice-error inline' },
					h(
						this.doc,
						'p',
						{},
						error instanceof Error && error.message
							? error.message
							: __(
									'The statement could not be loaded.',
									'accessus'
								)
					)
				)
			);
		} finally {
			this.root.removeAttribute( 'aria-busy' );
		}
	}

	/**
	 * Whether a statement can be written in a language yet.
	 *
	 * @param code Language.
	 * @return Whether it has a reviewed translation.
	 */
	private isAvailable( code: string ): boolean {
		return Boolean(
			this.form?.languages.find( ( lang ) => lang.code === code )
				?.available
		);
	}

	/**
	 * Open a language's draft, prefilling it when it's new.
	 *
	 * @param lang Language.
	 */
	private async open( lang: string ): Promise< void > {
		this.lang = lang;
		let draft = await this.deps.api.draft( lang );
		if ( 0 === draft.revision ) {
			draft = await this.deps.api.prefill( lang, 0 );
		}
		this.draft = draft;
		this.items = this.itemsOf( draft.data );
		this.render();
	}

	/**
	 * The non-accessible items in some data.
	 *
	 * @param data Data.
	 * @return Items.
	 */
	private itemsOf( data: StatementValues ): Item[] {
		const items = data.non_accessible;
		return Array.isArray( items )
			? items.map( ( item ) => ( { ...item } ) )
			: [];
	}

	/**
	 * Show the whole editor.
	 */
	private render(): void {
		const { doc } = this;
		const form = this.form!;
		const fallback = this.fellBack
			? h(
					doc,
					'div',
					{ class: 'notice notice-warning inline' },
					h(
						doc,
						'p',
						{},
						sprintf(
							/* translators: %s: a language. */
							__(
								'The statement can’t be written in %s yet: its translation hasn’t been reviewed. This is the statement in English.',
								'accessus'
							),
							languageName( this.fellBack )
						)
					)
				)
			: null;
		const preview = h(
			doc,
			'button',
			{ type: 'button', class: 'button' },
			__( 'Preview the statement', 'accessus' )
		);
		preview.addEventListener( 'click', () => void this.showPreview() );
		const publish = h(
			doc,
			'button',
			{ type: 'button', class: 'button button-primary' },
			__( 'Publish the statement', 'accessus' )
		);
		publish.addEventListener( 'click', () => void this.publish( false ) );
		this.publishBox = h( doc, 'div', { class: 'accessus-eaa-publish' } );
		this.panelsBox = this.panels();

		this.status = h( doc, 'p', { class: 'accessus-eaa-saved' } );
		this.ready_ = h( doc, 'div', { class: 'accessus-eaa-ready' } );
		this.fields = h( doc, 'form', {
			class: 'accessus-eaa-statement-form',
			novalidate: true,
			'aria-labelledby': 'accessus-eaa-statement-title',
		} );
		this.fields.addEventListener( 'submit', ( event ) =>
			event.preventDefault()
		);
		for ( const section of form.sections ) {
			this.fields.append(
				this.section( section.id, section.label, section.fields )
			);
		}
		this.fields.addEventListener( 'input', () => this.changed() );
		this.fields.addEventListener( 'change', ( event ) =>
			this.onChange( event )
		);
		this.previewBox = h( doc, 'div', {
			class: 'accessus-eaa-preview-box',
		} );

		this.root.replaceChildren(
			this.announce,
			h(
				doc,
				'section',
				{
					class: 'accessus-eaa-section',
					'aria-labelledby': 'accessus-eaa-statement-title',
				},
				h(
					doc,
					'h2',
					{ id: 'accessus-eaa-statement-title' },
					__( 'Your accessibility statement', 'accessus' )
				),
				...( fallback ? [ fallback ] : [] ),
				h(
					doc,
					'div',
					{ class: 'notice notice-info inline' },
					h(
						doc,
						'p',
						{},
						__(
							'Accessus fills in this statement from your answers and your scans. It isn’t legal advice: read it before you publish it, and ask a lawyer or your national authority if you’re not sure.',
							'accessus'
						)
					)
				),
				h(
					doc,
					'div',
					{ class: 'accessus-eaa-toolbar' },
					h(
						doc,
						'p',
						{ class: 'accessus-eaa-language' },
						sprintf(
							/* translators: %s: a language. */
							__( 'The statement is in %s.', 'accessus' ),
							languageName( this.lang )
						)
					),
					h( doc, 'p', {}, preview, ' ', publish )
				),
				this.status,
				this.panelsBox,
				this.publishBox,
				this.ready_,
				this.fields
			),
			this.previewBox
		);
		this.showStatus();
		this.showReady();
		this.showPublished();
	}

	/**
	 * The panels add-ons add (shared/slots.ts): each with its heading at
	 * once, and its content as soon as it's ready.
	 *
	 * @return The panels, in a box.
	 */
	private panels(): HTMLElement {
		const { doc } = this;
		const box = h( doc, 'div', { class: 'accessus-eaa-panels' } );
		const context = {
			lang: this.lang,
			refill: () => this.refill(),
		};
		for ( const panel of statementPanels() ) {
			const id = `accessus-eaa-panel-${ panel.id }`;
			const body = h( doc, 'div', { class: 'accessus-eaa-panel-body' } );
			const fill = ( value: Node | string | null | undefined ) => {
				const node = asNode( doc, value );
				body.replaceChildren( ...( node ? [ node ] : [] ) );
			};
			const what = `the statement panel "${ panel.id }"`;
			const result = safely( what, () => panel.render( doc, context ) );
			if (
				result &&
				typeof ( result as Promise< unknown > ).then === 'function'
			) {
				body.textContent = __( 'Loading…', 'accessus' );
				( result as Promise< Node | string | null > ).then(
					fill,
					( error ) => {
						// eslint-disable-next-line no-console
						console.error( `Accessus: ${ what } failed`, error );
						fill( null );
					}
				);
			} else {
				fill( result as Node | string | null );
			}
			box.append(
				h(
					doc,
					'section',
					{ class: 'accessus-eaa-panel', 'aria-labelledby': id },
					h( doc, 'h3', { id }, panel.title ),
					body
				)
			);
		}
		return box;
	}

	/**
	 * Where the statement is published, if it is.
	 */
	private showPublished(): void {
		const { doc } = this;
		const page = this.draft?.page;
		if ( ! page || ! this.draft?.published ) {
			this.publishBox.replaceChildren();
			return;
		}
		this.publishBox.replaceChildren(
			h(
				doc,
				'p',
				{},
				sprintf(
					/* translators: %d: version number. */
					__( 'Version %d is published.', 'accessus' ),
					this.draft.published
				),
				' ',
				h(
					doc,
					'a',
					{ href: page.url },
					__( 'View the statement page', 'accessus' )
				),
				page.edited
					? ' ' +
							__(
								'(Its page was edited by hand since.)',
								'accessus'
							)
					: ''
			)
		);
	}

	/**
	 * Save, then publish: the next version, written to its page. When the
	 * page was edited by hand, say what differs and ask first.
	 *
	 * @param replace Replace a page edited by hand.
	 */
	private async publish( replace: boolean ): Promise< void > {
		const { doc } = this;
		await this.save();
		if ( this.stale ) {
			return;
		}
		if ( Object.keys( this.draft?.errors ?? {} ).length ) {
			const heading = this.ready_.querySelector< HTMLElement >( 'h3' )!;
			heading.tabIndex = -1;
			heading.focus();
			this.say(
				__(
					'Fill in what’s still needed before publishing.',
					'accessus'
				)
			);
			return;
		}
		try {
			const published = await this.deps.api.publish( this.lang, replace );
			this.draft = {
				...this.draft!,
				published: published.version,
				page: published.page,
			};
			// The panels follow the new version (Accessus Pro's freshness).
			const panels = this.panels();
			this.panelsBox.replaceWith( panels );
			this.panelsBox = panels;
			const heading = h(
				doc,
				'h3',
				{ tabindex: '-1' },
				sprintf(
					/* translators: %d: version number. */
					__( 'Version %d is published', 'accessus' ),
					published.version
				)
			);
			this.publishBox.replaceChildren(
				heading,
				h(
					doc,
					'p',
					{},
					published.page
						? h(
								doc,
								'a',
								{ href: published.page.url },
								__( 'View the statement page', 'accessus' )
							)
						: ''
				),
				h(
					doc,
					'p',
					{},
					__(
						'Link to it from every page: add the “Accessibility statement link” block to your footer, or with a classic theme, add the page to your footer menu in Appearance > Menus.',
						'accessus'
					)
				)
			);
			heading.focus();
		} catch ( error ) {
			const body = ( error instanceof RestError ? error.body : null ) as {
				code?: string;
				data?: { removed?: string[]; added?: string[] };
			} | null;
			if (
				error instanceof RestError &&
				error.code === 'accessus_rest_page_edited'
			) {
				this.edited(
					error.message,
					body?.data?.removed ?? [],
					body?.data?.added ?? []
				);
				return;
			}
			const heading = h(
				doc,
				'h3',
				{ tabindex: '-1' },
				__( 'The statement wasn’t published', 'accessus' )
			);
			this.publishBox.replaceChildren(
				heading,
				h( doc, 'p', {}, error instanceof Error ? error.message : '' )
			);
			heading.focus();
		}
	}

	/**
	 * The page was edited by hand: what differs, and Replace or Cancel.
	 *
	 * @param message Why.
	 * @param removed Paragraphs only on the page now.
	 * @param added   Paragraphs only in the new statement.
	 */
	private edited(
		message: string,
		removed: string[],
		added: string[]
	): void {
		const { doc } = this;
		const heading = h(
			doc,
			'h3',
			{ tabindex: '-1' },
			__( 'The statement’s page was edited by hand', 'accessus' )
		);
		const list = ( title: string, items: string[] ) =>
			items.length
				? [
						h( doc, 'h4', {}, title ),
						h(
							doc,
							'ul',
							{},
							...items.map( ( item ) => h( doc, 'li', {}, item ) )
						),
					]
				: [];
		const replace = h(
			doc,
			'button',
			{ type: 'button', class: 'button button-primary' },
			__( 'Replace the page', 'accessus' )
		);
		replace.addEventListener( 'click', () => void this.publish( true ) );
		const cancel = h(
			doc,
			'button',
			{ type: 'button', class: 'button' },
			__( 'Cancel', 'accessus' )
		);
		cancel.addEventListener( 'click', () => {
			this.showPublished();
			this.say( __( 'Not published.', 'accessus' ) );
			doc.getElementById( 'accessus-eaa-statement-title' )
				?.closest( 'section' )
				?.querySelector< HTMLButtonElement >( '.button-primary' )
				?.focus();
		} );
		this.publishBox.replaceChildren(
			heading,
			h( doc, 'p', {}, message ),
			...list( __( 'Only on the page now', 'accessus' ), removed ),
			...list( __( 'Only in the new statement', 'accessus' ), added ),
			h( doc, 'p', {}, replace, ' ', cancel )
		);
		heading.focus();
	}

	/**
	 * A section and its fields.
	 *
	 * @param id     Section ID.
	 * @param label  Heading.
	 * @param fields Fields.
	 * @return Section.
	 */
	private section( id: string, label: string, fields: Field[] ): HTMLElement {
		const { doc } = this;
		return h(
			doc,
			'section',
			{
				class: 'accessus-eaa-statement-section',
				'aria-labelledby': `accessus-st-section-${ id }`,
			},
			h( doc, 'h3', { id: `accessus-st-section-${ id }` }, label ),
			...fields.map( ( field ) => this.field( field ) )
		);
	}

	/**
	 * A field: its control, label, help and source.
	 *
	 * @param field Field.
	 * @return Element.
	 */
	private field( field: Field ): HTMLElement {
		const { doc } = this;
		const id = controlId( field.id );
		const value = this.draft!.data[ field.id ];
		const text = typeof value === 'string' ? value : '';
		const label = field.required
			? field.label
			: sprintf(
					/* translators: %s: a field's name. */
					__( '%s (optional)', 'accessus' ),
					field.label
				);
		const extra: Node[] = [];
		if ( field.id === 'compliance_status' && this.suggestions ) {
			const suggested = field.options.find(
				( option ) =>
					option.id === this.suggestions!.compliance.suggested
			);
			extra.push(
				h(
					doc,
					'p',
					{
						id: `${ id }-suggestion`,
						class: 'accessus-eaa-suggestion',
					},
					sprintf(
						/* translators: 1: a compliance status, 2: why. */
						__(
							'Suggested from the scan results: %1$s. %2$s',
							'accessus'
						),
						suggested?.label ?? '',
						this.suggestions.compliance.reason
					)
				)
			);
		}
		const help = field.help
			? [
					h(
						doc,
						'p',
						{ id: `${ id }-help`, class: 'accessus-eaa-help' },
						field.help
					),
				]
			: [];
		const described = [
			field.help ? `${ id }-help` : '',
			extra.length ? `${ id }-suggestion` : '',
		]
			.filter( Boolean )
			.join( ' ' );
		const source = h(
			doc,
			'p',
			{ class: 'accessus-eaa-source' },
			sprintf(
				/* translators: %s: legal sources. */
				__( 'Source: %s', 'accessus' ),
				field.source.join( '; ' )
			)
		);

		if ( field.type === 'choice' ) {
			return h(
				doc,
				'fieldset',
				{
					class: 'accessus-eaa-field',
					id,
					'aria-describedby': described || undefined,
					tabindex: '-1',
				},
				h( doc, 'legend', {}, label ),
				...help,
				...extra,
				...field.options.map( ( option ) => {
					const input = h( doc, 'input', {
						type: 'radio',
						name: field.id,
						id: `${ id }-${ option.id }`,
						value: option.id,
						'data-field': field.id,
					} );
					input.checked = option.id === text;
					return h(
						doc,
						'div',
						{ class: 'accessus-eaa-option' },
						input,
						h( doc, 'label', { for: input.id }, option.label )
					);
				} ),
				source
			);
		}
		if ( field.type === 'items' ) {
			return this.itemsField( field, label, help, source );
		}

		let control: HTMLInputElement | HTMLTextAreaElement | HTMLSelectElement;
		if ( field.type === 'textarea' ) {
			control = h( doc, 'textarea', {
				id,
				rows: '4',
				'data-field': field.id,
			} );
			control.value = text;
		} else if ( field.type === 'authority' ) {
			control = h( doc, 'select', { id, 'data-field': field.id } );
			control.append(
				h(
					doc,
					'option',
					{ value: '' },
					__( 'Choose a member state', 'accessus' )
				),
				...this.form!.states.map( ( state ) => {
					const option = h(
						doc,
						'option',
						{ value: state.id },
						state.label
					);
					option.selected = state.id === text;
					return option;
				} )
			);
		} else {
			control = h( doc, 'input', {
				id,
				type:
					{ date: 'date', url: 'url', text: 'text' }[ field.type ] ??
					'text',
				'data-field': field.id,
				class: 'regular-text',
			} );
			control.value = text;
		}
		if ( described ) {
			control.setAttribute( 'aria-describedby', described );
		}
		return h(
			doc,
			'div',
			{ class: 'accessus-eaa-field' },
			h( doc, 'label', { for: id }, label ),
			...help,
			...extra,
			control,
			source
		);
	}

	/**
	 * The non-accessible content: one group per item, and Add.
	 *
	 * @param field  Field.
	 * @param label  Label.
	 * @param help   Help.
	 * @param source Source.
	 * @return Element.
	 */
	private itemsField(
		field: Field,
		label: string,
		help: Node[],
		source: Node
	): HTMLElement {
		const { doc } = this;
		const list = h( doc, 'div', { class: 'accessus-eaa-items' } );
		const draw = () => {
			list.replaceChildren(
				...( this.items.length
					? this.items.map( ( item, index ) =>
							this.item( field, item, index, draw )
						)
					: [
							h(
								doc,
								'p',
								{},
								__(
									'No items. The statement will say none are known.',
									'accessus'
								)
							),
						] )
			);
		};
		draw();
		const add = h(
			doc,
			'button',
			{ type: 'button', class: 'button' },
			__( 'Add an item', 'accessus' )
		);
		add.addEventListener( 'click', () => {
			const key = `item-${ Date.now().toString( 36 ) }`;
			this.items.push( { key, reason: 'non_compliance' } as Item );
			draw();
			this.changed();
			this.doc
				.getElementById( controlId( field.id, key, 'description' ) )
				?.focus();
		} );
		return h(
			doc,
			'div',
			{
				class: 'accessus-eaa-field',
				id: controlId( field.id ),
				tabindex: '-1',
				role: 'group',
				'aria-labelledby': `${ controlId( field.id ) }-label`,
			},
			h(
				doc,
				'p',
				{
					id: `${ controlId( field.id ) }-label`,
					class: 'accessus-eaa-group-label',
				},
				label
			),
			...help,
			list,
			h( doc, 'p', {}, add ),
			source
		);
	}

	/**
	 * One item's group.
	 *
	 * @param field The list's field.
	 * @param item  Item.
	 * @param index Its place.
	 * @param draw  Redraws the list.
	 * @return Element.
	 */
	private item(
		field: Field,
		item: Item,
		index: number,
		draw: () => void
	): HTMLElement {
		const { doc } = this;
		const fromScan = item.key.startsWith( SCAN_ITEM );
		const name = sprintf(
			/* translators: %d: item number. */
			__( 'Item %d', 'accessus' ),
			index + 1
		);
		const remove = h(
			doc,
			'button',
			{ type: 'button', class: 'button-link button-link-delete' },
			sprintf(
				/* translators: %s: e.g. "Item 2". */
				__( 'Remove %s', 'accessus' ),
				name
			)
		);
		remove.addEventListener( 'click', () => {
			this.items.splice( index, 1 );
			draw();
			this.changed();
			this.say(
				sprintf(
					/* translators: %s: e.g. "Item 2". */
					__( '%s removed.', 'accessus' ),
					name
				)
			);
			this.doc.getElementById( controlId( field.id ) )?.focus();
		} );
		return h(
			doc,
			'fieldset',
			{ class: 'accessus-eaa-item' },
			h(
				doc,
				'legend',
				{},
				fromScan
					? sprintf(
							/* translators: %s: e.g. "Item 2". */
							__( '%s, from the scan results', 'accessus' ),
							name
						)
					: name
			),
			...field.item_fields.map( ( sub ) =>
				this.itemControl( field, item, sub )
			),
			h( doc, 'p', {}, remove )
		);
	}

	/**
	 * One field of an item.
	 *
	 * @param field The list's field.
	 * @param item  Item.
	 * @param sub   The item's field.
	 * @return Element.
	 */
	private itemControl(
		field: Field,
		item: Item,
		sub: ItemField
	): HTMLElement {
		const { doc } = this;
		const id = controlId( field.id, item.key, sub.id );
		const value = item[ sub.id ] ?? '';
		let control: HTMLInputElement | HTMLTextAreaElement | HTMLSelectElement;
		if ( sub.type === 'textarea' ) {
			control = h( doc, 'textarea', { id, rows: '3' } );
			control.value = value;
		} else if ( sub.type === 'choice' ) {
			control = h( doc, 'select', { id } );
			control.append(
				...sub.options.map( ( option ) => {
					const element = h(
						doc,
						'option',
						{ value: option.id },
						option.label
					);
					element.selected = option.id === value;
					return element;
				} )
			);
		} else {
			control = h( doc, 'input', {
				id,
				type: sub.type === 'date' ? 'date' : 'text',
				class: 'regular-text',
			} );
			control.value = value;
		}
		const update = () => {
			item[ sub.id ] = control.value;
		};
		control.addEventListener( 'input', update );
		control.addEventListener( 'change', update );
		return h(
			doc,
			'div',
			{ class: 'accessus-eaa-item-field' },
			h(
				doc,
				'label',
				{ for: id },
				sub.required
					? sub.label
					: sprintf(
							/* translators: %s: a field's name. */
							__( '%s (optional)', 'accessus' ),
							sub.label
						)
			),
			control
		);
	}

	/**
	 * After a change: confirm "Fully compliant", then save.
	 *
	 * @param event Change event.
	 */
	private onChange( event: Event ): void {
		const target = event.target as HTMLInputElement;
		if (
			target.name === 'compliance_status' &&
			target.value === 'full' &&
			target.checked &&
			! this.deps.confirm( this.suggestions?.full_confirmation ?? '' )
		) {
			const before = this.draft!.data.compliance_status;
			target.checked = false;
			const previous = this.fields.querySelector< HTMLInputElement >(
				`input[name="compliance_status"][value="${ String( before ) }"]`
			);
			if ( previous ) {
				previous.checked = true;
			}
			return;
		}
		this.changed();
	}

	/**
	 * Save a moment after the last change.
	 */
	private changed(): void {
		if ( this.stale ) {
			return;
		}
		this.status.textContent = __( 'Not saved yet…', 'accessus' );
		if ( this.timer ) {
			clearTimeout( this.timer );
		}
		this.timer = setTimeout( () => {
			this.timer = null;
			void this.save();
		}, this.deps.delay ?? 1500 );
	}

	/**
	 * What's on the screen, as data.
	 *
	 * @return Data.
	 */
	private values(): StatementValues {
		const data: StatementValues = {};
		for ( const control of this.fields.querySelectorAll<
			HTMLInputElement | HTMLTextAreaElement | HTMLSelectElement
		>( '[data-field]' ) ) {
			const id = control.dataset.field!;
			if (
				control instanceof HTMLInputElement &&
				control.type === 'radio'
			) {
				if ( control.checked ) {
					data[ id ] = control.value;
				} else if ( ! ( id in data ) ) {
					data[ id ] = '';
				}
				continue;
			}
			data[ id ] = control.value;
		}
		data.non_accessible = this.items.map( ( item ) => ( { ...item } ) );
		return data;
	}

	/**
	 * Save now, after any save in progress.
	 */
	public async save(): Promise< void > {
		if ( this.timer ) {
			clearTimeout( this.timer );
			this.timer = null;
		}
		if ( this.stale ) {
			return;
		}
		if ( this.saving ) {
			this.dirty = true;
			await this.saving;
			if ( ! this.dirty ) {
				return;
			}
		}
		this.dirty = false;
		this.status.textContent = __( 'Saving…', 'accessus' );
		this.saving = ( async () => {
			try {
				const saved = await this.deps.api.saveDraft(
					this.lang,
					this.values(),
					this.draft!.revision
				);
				// The screen keeps what's being typed; the draft its revision and errors.
				this.draft = saved;
				this.showStatus();
				this.showReady();
				this.say( __( 'Saved', 'accessus' ) );
			} catch ( error ) {
				this.failed( error );
			}
		} )();
		await this.saving;
		this.saving = null;
		if ( this.dirty ) {
			await this.save();
		}
	}

	/**
	 * A save that failed: someone else saved, or something else went wrong.
	 *
	 * @param error Error.
	 */
	private failed( error: unknown ): void {
		const { doc } = this;
		const conflict =
			error instanceof RestError &&
			error.code === 'accessus_rest_draft_conflict';
		if ( conflict ) {
			this.stale = true;
		}
		const message = conflict
			? __(
					'Someone else saved this statement since you opened it, so your changes weren’t saved.',
					'accessus'
				)
			: sprintf(
					/* translators: %s: what went wrong. */
					__( 'The statement couldn’t be saved: %s', 'accessus' ),
					error instanceof Error ? error.message : ''
				);
		const reload = h(
			doc,
			'button',
			{ type: 'button', class: 'button' },
			__( 'Reload the statement', 'accessus' )
		);
		reload.addEventListener( 'click', () => {
			this.stale = false;
			void this.open( this.lang );
		} );
		this.status.replaceChildren(
			h( doc, 'span', { class: 'accessus-eaa-save-error' }, message ),
			...( conflict ? [ ' ', reload ] : [] )
		);
		this.say( message );
	}

	/**
	 * Show when it was last saved.
	 */
	private showStatus(): void {
		const at = this.draft?.updated_at;
		this.status.textContent = at
			? sprintf(
					/* translators: %s: a time. */
					__( 'Saved at %s.', 'accessus' ),
					new Date( at ).toLocaleTimeString(
						this.doc.documentElement.lang || undefined,
						{
							hour: '2-digit',
							minute: '2-digit',
						}
					)
				)
			: '';
	}

	/**
	 * Show what's still needed to publish, with a link to each field.
	 */
	private showReady(): void {
		const { doc } = this;
		const errors = Object.entries( this.draft?.errors ?? {} );
		this.ready_.replaceChildren(
			h(
				doc,
				'h3',
				{},
				errors.length
					? __( 'Still needed before publishing', 'accessus' )
					: __( 'Ready to publish', 'accessus' )
			),
			errors.length
				? h(
						doc,
						'ul',
						{},
						...errors.map( ( [ field, message ] ) => {
							const link = h(
								doc,
								'a',
								{ href: `#${ controlId( field ) }` },
								message
							);
							link.addEventListener( 'click', ( event ) => {
								event.preventDefault();
								const target = doc.getElementById(
									controlId( field )
								);
								const control = target?.matches(
									'input, select, textarea'
								)
									? target
									: target?.querySelector< HTMLElement >(
											'input, select, textarea, button'
										);
								( control ?? target )?.focus();
							} );
							return h( doc, 'li', {}, link );
						} )
					)
				: h(
						doc,
						'p',
						{},
						__( 'Every required field is filled in.', 'accessus' )
					)
		);
	}

	/**
	 * Fill in from the scan results again, after saving.
	 */
	private async refill(): Promise< void > {
		await this.save();
		if ( this.stale ) {
			return;
		}
		try {
			const draft = await this.deps.api.prefill(
				this.lang,
				this.draft!.revision
			);
			this.draft = draft;
			this.items = this.itemsOf( draft.data );
			this.render();
			this.say(
				sprintf(
					/* translators: 1: items added, 2: items removed. */
					__(
						'Filled in from the scan results: %1$d items added, %2$d removed.',
						'accessus'
					),
					draft.added?.length ?? 0,
					draft.removed?.length ?? 0
				)
			);
		} catch ( error ) {
			this.failed( error );
		}
	}

	/**
	 * Save, then show the statement as it will be published.
	 */
	private async showPreview(): Promise< void > {
		const { doc } = this;
		await this.save();
		const preview = await this.deps.api.preview( this.lang );
		// The statement's own h1 and h2 become h3 and h4 under the preview's heading.
		const content = h( doc, 'div', {
			class: 'accessus-eaa-preview',
			lang: this.lang,
		} );
		const template = doc.createElement( 'template' );
		template.innerHTML = preview.html;
		for ( const [ from, to ] of [
			[ 'h2', 'h4' ],
			[ 'h1', 'h3' ],
		] as const ) {
			for ( const heading of template.content.querySelectorAll( from ) ) {
				const replacement = doc.createElement( to );
				replacement.append( ...heading.childNodes );
				heading.replaceWith( replacement );
			}
		}
		content.append( template.content );
		const heading = h(
			doc,
			'h2',
			{ id: 'accessus-eaa-preview-title', tabindex: '-1' },
			__( 'Preview', 'accessus' )
		);
		this.previewBox.replaceChildren(
			h(
				doc,
				'section',
				{
					class: 'accessus-eaa-section',
					'aria-labelledby': 'accessus-eaa-preview-title',
				},
				heading,
				h(
					doc,
					'p',
					{},
					__(
						'This is how the statement will look when it’s published. Fields still to fill in are marked.',
						'accessus'
					)
				),
				content
			)
		);
		heading.focus();
	}
}
