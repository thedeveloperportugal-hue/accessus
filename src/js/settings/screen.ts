/**
 * Accessus > Settings (M2-21): one form per subject, each saved on its
 * own over its REST route.
 *
 * Plain DOM with core admin classes, like the other screens. Every control
 * has a label, help text is tied to it with aria-describedby, and results are
 * announced in one polite live region.
 */

/**
 * WordPress dependencies
 */
import { __, sprintf } from '@wordpress/i18n';

/**
 * Internal dependencies
 */
import { h } from '../shared/dom';
import type { General, Inventory, Scripts, SettingsApi } from './api';

/** Element the screen is built in (Admin\SettingsScreen::render()). */
export const ROOT_ID = 'accessus-settings-app';

export interface SettingsDeps {
	api: SettingsApi;
	/** Whether the user may change the trusted script hosts (M2-28). */
	canTrustHosts: boolean;
	/** Asks before something risky; true to go ahead. */
	confirm: ( message: string ) => boolean;
}

/**
 * Lines of a textarea, without blanks.
 *
 * @param text Text.
 * @return Lines.
 */
export function lines( text: string ): string[] {
	return text
		.split( '\n' )
		.map( ( line ) => line.trim() )
		.filter( Boolean );
}

export class SettingsScreen {
	/** Resolves once the settings are shown. */
	public readonly ready: Promise< void >;

	private readonly doc: Document;

	private readonly deps: SettingsDeps;

	private readonly root: HTMLElement;

	private readonly announce: HTMLElement;

	private readonly error: HTMLElement;

	private readonly body: HTMLElement;

	constructor( root: HTMLElement, deps: SettingsDeps ) {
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
			{ class: 'accessus-settings' },
			this.announce,
			this.error,
			this.body
		);
		root.replaceChildren( this.root );
		this.ready = this.load();
	}

	/**
	 * Load every setting and show the forms.
	 */
	private async load(): Promise< void > {
		const { api } = this.deps;
		this.root.setAttribute( 'aria-busy', 'true' );
		try {
			const [ general, inventory, scripts ] = await Promise.all( [
				api.general(),
				api.inventory(),
				api.scripts(),
			] );
			this.body.replaceChildren(
				this.scanning( general ),
				this.feedback( general ),
				this.pages( inventory ),
				this.scripts( scripts ),
				this.mentions( general ),
				this.data( general )
			);
		} catch ( error ) {
			this.fail( error );
		} finally {
			this.root.removeAttribute( 'aria-busy' );
		}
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
				: __( 'The settings could not be loaded.', 'accessus' );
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
	 * Run a save, say how it went, and keep the focus where it was.
	 *
	 * @param save What to do.
	 * @param then What to do with the result.
	 */
	private async save< T >(
		save: () => Promise< T >,
		then?: ( result: T ) => void
	): Promise< void > {
		this.error.hidden = true;
		try {
			const result = await save();
			then?.( result );
			this.say( __( 'Settings saved.', 'accessus' ) );
		} catch ( error ) {
			this.fail( error );
		}
	}

	/**
	 * A subject: a heading and a form with a Save button.
	 *
	 * @param id       Section ID.
	 * @param title    Heading.
	 * @param fields   Fields.
	 * @param onSubmit What Save does.
	 * @return Section.
	 */
	private section(
		id: string,
		title: string,
		fields: Node[],
		onSubmit: () => void
	): HTMLElement {
		const { doc } = this;
		const heading = `accessus-settings-${ id }-title`;
		const form = h(
			doc,
			'form',
			{ 'aria-labelledby': heading },
			...fields,
			h(
				doc,
				'p',
				{},
				h(
					doc,
					'button',
					{ type: 'submit', class: 'button button-primary' },
					/* translators: Saves one section of the settings. */
					__( 'Save', 'accessus' )
				)
			)
		);
		form.addEventListener( 'submit', ( event ) => {
			event.preventDefault();
			onSubmit();
		} );
		return h(
			doc,
			'section',
			{ class: 'accessus-settings-section' },
			h( doc, 'h2', { id: heading }, title ),
			form
		);
	}

	/**
	 * A control with its label and help.
	 *
	 * @param control Control, with an ID.
	 * @param label   Label.
	 * @param help    Help text.
	 * @return Field.
	 */
	private field(
		control: HTMLElement,
		label: string,
		help = ''
	): HTMLElement {
		const { doc } = this;
		const field = h(
			doc,
			'div',
			{ class: 'accessus-settings-field' },
			h( doc, 'label', { for: control.id }, label ),
			control
		);
		this.describe( field, control, help );
		return field;
	}

	/**
	 * A checkbox with its label and help.
	 *
	 * @param control Checkbox.
	 * @param label   Label.
	 * @param help    Help text.
	 * @return Field.
	 */
	private check(
		control: HTMLInputElement,
		label: string,
		help = ''
	): HTMLElement {
		const { doc } = this;
		const field = h(
			doc,
			'div',
			{ class: 'accessus-settings-field accessus-settings-check' },
			control,
			' ',
			h( doc, 'label', { for: control.id }, label )
		);
		this.describe( field, control, help );
		return field;
	}

	/**
	 * Add help text to a field.
	 *
	 * @param field   Field.
	 * @param control Control.
	 * @param help    Help text.
	 */
	private describe(
		field: HTMLElement,
		control: HTMLElement,
		help: string
	): void {
		if ( help ) {
			const id = `${ control.id }-help`;
			control.setAttribute( 'aria-describedby', id );
			field.append(
				h(
					this.doc,
					'p',
					{ id, class: 'accessus-settings-help' },
					help
				)
			);
		}
	}

	/**
	 * A checkbox.
	 *
	 * @param id      ID.
	 * @param checked Whether it's on.
	 * @return Control.
	 */
	private checkbox( id: string, checked: boolean ): HTMLInputElement {
		const control = h( this.doc, 'input', { id, type: 'checkbox' } );
		control.checked = checked;
		return control;
	}

	/**
	 * A number field.
	 *
	 * @param id    ID.
	 * @param value Value.
	 * @param min   Lowest.
	 * @param max   Highest.
	 * @return Control.
	 */
	private number(
		id: string,
		value: number,
		min: number,
		max: number
	): HTMLInputElement {
		const control = h( this.doc, 'input', {
			id,
			type: 'number',
			min: String( min ),
			max: String( max ),
			class: 'small-text',
			required: true,
		} );
		control.value = String( value );
		return control;
	}

	/**
	 * A select.
	 *
	 * @param id      ID.
	 * @param value   Value.
	 * @param options Values and labels.
	 * @return Control.
	 */
	private select(
		id: string,
		value: string,
		options: Array< [ string, string ] >
	): HTMLSelectElement {
		const control = h( this.doc, 'select', { id } );
		for ( const [ optionValue, label ] of options ) {
			const option = h(
				this.doc,
				'option',
				{ value: optionValue },
				label
			);
			option.selected = optionValue === value;
			control.append( option );
		}
		return control;
	}

	/**
	 * A text area with one item per line.
	 *
	 * @param id    ID.
	 * @param items Items.
	 * @return Control.
	 */
	private list( id: string, items: string[] ): HTMLTextAreaElement {
		const control = h( this.doc, 'textarea', {
			id,
			rows: '5',
			class: 'code',
		} );
		control.value = items.join( '\n' );
		return control;
	}

	/**
	 * How scans behave.
	 *
	 * @param general Settings.
	 * @return Section.
	 */
	private scanning( general: General ): HTMLElement {
		const speed = this.select( 'accessus-scan-speed', general.scan_speed, [
			[ 'gentle', __( 'Gentle: one page every 2 seconds', 'accessus' ) ],
			[ 'normal', __( 'Normal: one page a second', 'accessus' ) ],
			[ 'fast', __( 'Fast: four pages a second', 'accessus' ) ],
		] );
		const reflow = this.checkbox(
			'accessus-reflow-checks',
			general.reflow_checks
		);
		const rescan = this.number(
			'accessus-rescan-days',
			general.rescan_after_days,
			0,
			365
		);
		return this.section(
			'scanning',
			__( 'Scanning', 'accessus' ),
			[
				this.field(
					speed,
					__( 'Scan speed', 'accessus' ),
					__(
						'Slower is kinder to shared hosting. It applies to the next scan.',
						'accessus'
					)
				),
				this.check(
					reflow,
					__(
						'Also check narrow screens and wider spacing',
						'accessus'
					),
					__(
						'“Scan site” also checks each page at 320 pixels wide, with wider text spacing, which takes longer. What it finds is for a person to review.',
						'accessus'
					)
				),
				this.field(
					rescan,
					__( 'Rescan unchanged pages after (days)', 'accessus' ),
					__(
						'“Scan changed pages” also takes pages last scanned longer ago than this. 0 means never.',
						'accessus'
					)
				),
			],
			() =>
				void this.save( () =>
					this.deps.api.saveGeneral( {
						scan_speed: speed.value,
						reflow_checks: reflow.checked,
						rescan_after_days: Number( rescan.value ),
					} )
				)
		);
	}

	/**
	 * Which pages are scanned.
	 *
	 * @param inventory Settings.
	 * @return Section.
	 */
	private pages( inventory: Inventory ): HTMLElement {
		const custom = this.list(
			'accessus-custom-urls',
			inventory.custom_urls
		);
		const exclude = this.list(
			'accessus-exclude-patterns',
			inventory.exclude_patterns
		);
		return this.section(
			'pages',
			__( 'Pages to scan', 'accessus' ),
			[
				this.field(
					custom,
					__( 'Extra pages', 'accessus' ),
					__(
						'Addresses on this site that aren’t in WordPress’s own lists, one per line.',
						'accessus'
					)
				),
				this.field(
					exclude,
					__( 'Pages to leave out', 'accessus' ),
					__(
						'One per line: a path such as /cart/, with * as a wildcard, as in /shop/*. It applies from the next time the page list is built.',
						'accessus'
					)
				),
			],
			() =>
				void this.save( () =>
					this.deps.api.saveInventory( {
						custom_urls: lines( custom.value ),
						exclude_patterns: lines( exclude.value ),
					} )
				)
		);
	}

	/**
	 * Which scripts run in scans.
	 *
	 * @param scripts Settings.
	 * @return Section.
	 */
	private scripts( scripts: Scripts ): HTMLElement {
		const { doc, deps } = this;
		const hosts = this.list(
			'accessus-trusted-hosts',
			scripts.trusted_script_hosts
		);
		hosts.readOnly = ! deps.canTrustHosts;
		const blocked = h( doc, 'div', {} );
		const warning = ( host: string ) =>
			sprintf(
				/* translators: %s: a web address. */
				__(
					'Scripts from %s will run with your login while pages are scanned, so they could act as you on this site. Allow them only if you trust this host.',
					'accessus'
				),
				host
			);
		const show = ( current: Scripts ) => {
			hosts.value = current.trusted_script_hosts.join( '\n' );
			const waiting = current.blocked_script_hosts.filter(
				( entry ) =>
					! current.trusted_script_hosts.includes( entry.origin )
			);
			blocked.replaceChildren(
				...( waiting.length
					? [
							h(
								doc,
								'h3',
								{},
								__( 'Blocked in recent scans', 'accessus' )
							),
							h(
								doc,
								'ul',
								{},
								...waiting.map( ( entry ) => {
									const allow = h(
										doc,
										'button',
										{ type: 'button', class: 'button' },
										sprintf(
											/* translators: %s: a web address. */
											__( 'Allow %s', 'accessus' ),
											entry.origin
										)
									);
									allow.addEventListener( 'click', () => {
										if (
											deps.confirm(
												warning( entry.origin )
											)
										) {
											void this.save(
												() =>
													deps.api.saveHosts( [
														...lines( hosts.value ),
														entry.origin,
													] ),
												show
											);
										}
									} );
									return h(
										doc,
										'li',
										{},
										sprintf(
											/* translators: 1: a web address, 2: number of pages. */
											__(
												'%1$s, on %2$d pages.',
												'accessus'
											),
											entry.origin,
											entry.pages
										),
										...( deps.canTrustHosts
											? [ ' ', allow ]
											: [] )
									);
								} )
							),
						]
					: [] )
			);
		};
		show( scripts );
		const section = this.section(
			'scripts',
			__( 'Scripts in scans', 'accessus' ),
			[
				this.field(
					hosts,
					__( 'Trusted script hosts', 'accessus' ),
					deps.canTrustHosts
						? __(
								'Scans only run scripts from this site, so that a third party’s script can’t act with your login. Add a host such as cdn.example.com if your pages need its scripts, one per line.',
								'accessus'
							)
						: __(
								'Scans only run scripts from this site, so that a third party’s script can’t act with your login. Only an administrator who can add scripts to this site can change this list.',
								'accessus'
							)
				),
				blocked,
			],
			() =>
				void this.save(
					() => deps.api.saveHosts( lines( hosts.value ) ),
					show
				)
		);
		const save = section.querySelector< HTMLButtonElement >(
			'button[type=submit]'
		)!;
		save.disabled = ! deps.canTrustHosts;
		return section;
	}

	/**
	 * Feedback requests: who gets emails.
	 *
	 * @param general Settings.
	 * @return Section.
	 */
	private feedback( general: General ): HTMLElement {
		const acknowledge = this.checkbox(
			'accessus-feedback-acknowledge',
			general.feedback_acknowledge
		);
		const notify = this.checkbox(
			'accessus-feedback-notify',
			general.feedback_notify
		);
		return this.section(
			'feedback',
			__( 'Feedback requests', 'accessus' ),
			[
				this.check(
					acknowledge,
					__(
						'Email an acknowledgement to people who give an email address',
						'accessus'
					),
					__( 'It has the request’s reference.', 'accessus' )
				),
				this.check(
					notify,
					__(
						'Email the people who manage feedback about each new request',
						'accessus'
					)
				),
			],
			() =>
				void this.save( () =>
					this.deps.api.saveGeneral( {
						feedback_acknowledge: acknowledge.checked,
						feedback_notify: notify.checked,
					} )
				)
		);
	}

	/**
	 * Whether Accessus mentions Accessus Pro (PRO-31).
	 *
	 * @param general Settings.
	 * @return Section.
	 */
	private mentions( general: General ): HTMLElement {
		const show = this.checkbox(
			'accessus-pro-mentions',
			general.pro_mentions
		);
		return this.section(
			'mentions',
			__( 'Accessus Pro', 'accessus' ),
			[
				this.check(
					show,
					__(
						'Show previews of Accessus Pro’s features',
						'accessus'
					),
					__(
						'A blurred preview with sample data, on the plugin’s screens where a Pro feature would help, which you can hide one by one. Never across the admin, and never to visitors.',
						'accessus'
					)
				),
			],
			() =>
				void this.save( () =>
					this.deps.api.saveGeneral( {
						pro_mentions: show.checked,
					} )
				)
		);
	}

	/**
	 * How long data is kept.
	 *
	 * @param general Settings.
	 * @return Section.
	 */
	private data( general: General ): HTMLElement {
		const retention = this.number(
			'accessus-feedback-retention',
			general.feedback_retention_months,
			1,
			120
		);
		const remove = this.checkbox(
			'accessus-delete-data',
			general.delete_data_on_uninstall
		);
		return this.section(
			'data',
			__( 'Your data', 'accessus' ),
			[
				this.field(
					retention,
					__( 'Keep feedback requests for (months)', 'accessus' ),
					__(
						'Requests sent longer ago are deleted, whatever their status.',
						'accessus'
					)
				),
				this.check(
					remove,
					__(
						'Delete all of the plugin’s data when it’s uninstalled',
						'accessus'
					),
					__(
						'This includes scan results, dismissals, feedback requests and what Accessus Pro keeps in Accessus’s tables. It can’t be undone.',
						'accessus'
					)
				),
			],
			() =>
				void this.save( () =>
					this.deps.api.saveGeneral( {
						feedback_retention_months: Number( retention.value ),
						delete_data_on_uninstall: remove.checked,
					} )
				)
		);
	}
}

/**
 * Start the screen in its root element.
 *
 * @param doc  Document.
 * @param deps Dependencies.
 * @return The screen, or null when the root isn't on the page.
 */
export function initSettings(
	doc: Document,
	deps: SettingsDeps
): SettingsScreen | null {
	const root = doc.getElementById( ROOT_ID );
	return root ? new SettingsScreen( root, deps ) : null;
}
