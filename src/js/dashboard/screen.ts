/**
 * Accessus > Dashboard (M2-14): the site's figures from GET /dashboard.
 * The trend is Accessus Pro's, as one of its cards.
 *
 * - **Overview:** pages scanned out of the total, pages with no issues, open
 *   issues and site-wide issues. With no open issues, a note
 *   that automated checks can't show conformance.
 * - **By severity** and the **top issues by impact** (one row per rule:
 *   pages × severity weight), as tables linking to the Issues list filtered.
 * - **The last scan.**
 *
 * Plain DOM with core admin classes, like the other screens. Built once the
 * data is in; a failed load shows the error with a Retry button.
 */

/**
 * WordPress dependencies
 */
import { __, sprintf } from '@wordpress/i18n';

/**
 * Internal dependencies
 */
import { RULE_COPY } from '../rules/copy.generated';
import { h } from '../shared/dom';
import { asNode, dashboardCards, safely } from '../shared/slots';
import { severityLabel } from '../shared/labels';
import type { DashboardApi, Summary, Totals } from './api';
import { dateTime, number, ofText, runText } from './labels';

/** Element the screen is built in (Admin\DashboardScreen::render()). */
export const ROOT_ID = 'accessus-dashboard-app';

/** Severities, most severe first, and their totals' keys. */
const SEVERITIES: Array< [ number, keyof Totals ] > = [
	[ 1, 'critical' ],
	[ 2, 'high' ],
	[ 3, 'medium' ],
	[ 4, 'low' ],
];

export interface DashboardDeps {
	api: DashboardApi;
	/** Accessus > Issues; filters are added as query arguments. */
	issuesUrl: string;
	/** Accessus > Scan site. */
	scanUrl: string;
	/** Whether the user may run scans. */
	canScan: boolean;
}

/**
 * A rule's title, or its ID when it has no copy.
 *
 * @param id Rule ID.
 * @return Title.
 */
function ruleTitle( id: string ): string {
	return RULE_COPY[ id ]?.().title ?? id;
}

/**
 * A URL with query arguments added.
 *
 * @param base URL.
 * @param args Arguments.
 * @return URL.
 */
export function withArgs(
	base: string,
	args: Record< string, string >
): string {
	const query = new URLSearchParams( args ).toString();
	return query
		? `${ base }${ base.includes( '?' ) ? '&' : '?' }${ query }`
		: base;
}

export class DashboardScreen {
	/** Resolves once the screen shows its data or its error. */
	public ready: Promise< void >;

	private readonly root: HTMLElement;

	private readonly doc: Document;

	private readonly deps: DashboardDeps;

	constructor( root: HTMLElement, deps: DashboardDeps ) {
		this.root = root;
		this.doc = root.ownerDocument;
		this.deps = deps;
		this.ready = this.load();
	}

	/**
	 * Load the data and build the screen.
	 */
	private async load(): Promise< void > {
		const { doc, root, deps } = this;
		root.setAttribute( 'aria-busy', 'true' );
		root.replaceChildren(
			h( doc, 'p', {}, __( 'Loading the dashboard…', 'accessus' ) )
		);
		try {
			const summary = await deps.api.summary();
			root.replaceChildren( this.build( summary ) );
		} catch ( error ) {
			const retry = h(
				doc,
				'button',
				{ type: 'button', class: 'button' },
				__( 'Retry', 'accessus' )
			);
			retry.addEventListener( 'click', () => {
				this.ready = this.load();
			} );
			root.replaceChildren(
				h(
					doc,
					'div',
					{ class: 'notice notice-error inline', role: 'alert' },
					h(
						doc,
						'p',
						{},
						sprintf(
							/* translators: %s: error message. */
							__(
								'The dashboard couldn’t be loaded: %s',
								'accessus'
							),
							error instanceof Error
								? error.message
								: String( error )
						)
					),
					h( doc, 'p', {}, retry )
				)
			);
		} finally {
			root.removeAttribute( 'aria-busy' );
		}
	}

	/**
	 * The whole screen.
	 *
	 * @param summary GET /dashboard.
	 * @return Element.
	 */
	private build( summary: Summary ): HTMLElement {
		const scanned = summary.totals.scanned > 0;
		return h(
			this.doc,
			'div',
			{ class: 'accessus-dash' },
			this.overview( summary ),
			...( scanned
				? [ this.severity( summary.totals ), this.top( summary ) ]
				: [] ),
			this.status( summary ),
			...this.cards()
		);
	}

	/**
	 * The sections add-ons add (shared/slots.ts): each with its heading at
	 * once, and its content as soon as it's ready.
	 *
	 * @return Sections.
	 */
	private cards(): HTMLElement[] {
		const { doc } = this;
		return dashboardCards().map( ( card ) => {
			const body = h( doc, 'div', { class: 'accessus-dash-card' } );
			const fill = ( value: Node | string | null | undefined ) => {
				const node = asNode( doc, value );
				body.replaceChildren( ...( node ? [ node ] : [] ) );
			};
			const what = `the dashboard card "${ card.id }"`;
			const result = safely( what, () => card.render( doc ) );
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
			return this.section(
				`accessus-dash-card-${ card.id }`,
				card.title,
				body
			);
		} );
	}

	/**
	 * A section with a heading.
	 *
	 * @param id       Heading ID.
	 * @param title    Heading.
	 * @param children Content.
	 * @return Section.
	 */
	private section(
		id: string,
		title: string,
		...children: Array< Node | string >
	): HTMLElement {
		const { doc } = this;
		return h(
			doc,
			'section',
			{ class: 'accessus-dash-section', 'aria-labelledby': id },
			h( doc, 'h2', { id }, title ),
			...children
		);
	}

	/**
	 * The screen's lead: a section in a dark panel (ui.scss).
	 *
	 * @param id       Heading ID.
	 * @param title    Heading.
	 * @param children Content.
	 * @return Section.
	 */
	private panel(
		id: string,
		title: string,
		...children: Array< Node | string >
	): HTMLElement {
		const section = this.section( id, title, ...children );
		section.classList.add( 'accessus-panel' );
		return section;
	}

	/**
	 * A link.
	 *
	 * @param href URL.
	 * @param text Text.
	 * @param cls  Class.
	 * @return Link.
	 */
	private link( href: string, text: string, cls = '' ): HTMLAnchorElement {
		return h( this.doc, 'a', { href, class: cls || undefined }, text );
	}

	/**
	 * A link to the Issues list with filters.
	 *
	 * @param args Filters.
	 * @param text Text.
	 * @return Link.
	 */
	private issues(
		args: Record< string, string >,
		text: string
	): HTMLAnchorElement {
		return this.link( withArgs( this.deps.issuesUrl, args ), text );
	}

	/**
	 * Overview: the headline figures, or what to do first.
	 *
	 * @param summary Summary.
	 * @return Section.
	 */
	private overview( summary: Summary ): HTMLElement {
		const { doc, deps } = this;
		const { totals } = summary;
		const id = 'accessus-dash-overview';
		if ( totals.scanned < 1 ) {
			return this.panel(
				id,
				__( 'Overview', 'accessus' ),
				h(
					doc,
					'p',
					{},
					totals.pages > 0
						? sprintf(
								/* translators: %s: number of pages. */
								__(
									'None of the site’s %s pages has been scanned yet. Scan the site to see how accessible it is.',
									'accessus'
								),
								number( totals.pages )
							)
						: __(
								'No pages have been scanned yet. Scan the site to see how accessible it is.',
								'accessus'
							)
				),
				...( deps.canScan
					? [
							h(
								doc,
								'p',
								{},
								this.link(
									deps.scanUrl,
									__( 'Scan site', 'accessus' ),
									'button button-primary'
								)
							),
						]
					: [] )
			);
		}

		const stat = (
			label: string,
			value: Node | string,
			cls = '',
			share?: number
		) =>
			h(
				doc,
				'div',
				{ class: `accessus-dash-stat ${ cls }`.trim() },
				h( doc, 'dt', {}, label ),
				h(
					doc,
					'dd',
					{},
					value,
					// How much of the whole: drawn only, the figure says it.
					...( undefined === share
						? []
						: [
								h(
									doc,
									'span',
									{
										class: 'accessus-dash-meter',
										'aria-hidden': 'true',
									},
									h( doc, 'span', {
										style: `inline-size: ${ (
											Math.min(
												1,
												Math.max( 0, share )
											) * 100
										).toFixed( 1 ) }%`,
									} )
								),
							] )
				)
			);
		// Open issues lead; the pages give their share.
		const stats = h(
			doc,
			'dl',
			{ class: 'accessus-dash-stats' },
			stat(
				__( 'Open issues', 'accessus' ),
				this.issues( { state: 'open' }, number( totals.open_issues ) ),
				'accessus-dash-stat--lead'
			),
			stat(
				__( 'Pages scanned', 'accessus' ),
				ofText( totals.scanned, totals.pages ),
				'',
				totals.pages > 0 ? totals.scanned / totals.pages : 0
			),
			stat(
				__( 'Pages with no issues', 'accessus' ),
				ofText( totals.clean, totals.scanned ),
				'',
				totals.scanned > 0 ? totals.clean / totals.scanned : 0
			),
			stat(
				__( 'Site-wide issues', 'accessus' ),
				this.issues(
					{ state: 'open', scope: 'template' },
					number( totals.site_wide )
				)
			)
		);
		return this.panel(
			id,
			__( 'Overview', 'accessus' ),
			stats,
			...( 0 === totals.open_issues
				? [
						h(
							doc,
							'div',
							{
								class: 'notice notice-info inline accessus-dash-none',
							},
							h(
								doc,
								'p',
								{},
								__(
									'The automated checks found no open issues on the scanned pages.',
									'accessus'
								)
							),
							h(
								doc,
								'p',
								{},
								__(
									'Automated checks find only some accessibility problems, so they can’t show that the site conforms to WCAG or the European Accessibility Act. Some things need a person to check, such as whether alternative text describes the image and whether the site works with a keyboard and a screen reader.',
									'accessus'
								)
							)
						),
					]
				: [] )
		);
	}

	/**
	 * Open issues by severity.
	 *
	 * @param totals Totals.
	 * @return Section.
	 */
	private severity( totals: Totals ): HTMLElement {
		const { doc } = this;
		const max = Math.max(
			1,
			...SEVERITIES.map( ( [ , key ] ) => totals[ key ] )
		);
		const body = h( doc, 'tbody', {} );
		for ( const [ level, key ] of SEVERITIES ) {
			const count = totals[ key ];
			body.append(
				h(
					doc,
					'tr',
					{},
					h(
						doc,
						'th',
						{ scope: 'row' },
						this.issues(
							{ state: 'open', severity: String( level ) },
							severityLabel( level )
						)
					),
					h(
						doc,
						'td',
						{ class: 'accessus-dash-num' },
						number( count )
					),
					h(
						doc,
						'td',
						{ class: 'accessus-dash-bar-cell' },
						h( doc, 'span', {
							class: `accessus-dash-bar accessus-dash-bar-${ level }`,
							style: `inline-size: ${ ( ( count / max ) * 100 ).toFixed( 1 ) }%`,
							'aria-hidden': 'true',
						} )
					)
				)
			);
		}
		return this.section(
			'accessus-dash-severity',
			__( 'Open issues by severity', 'accessus' ),
			h(
				doc,
				'table',
				{ class: 'widefat striped accessus-dash-table' },
				h(
					doc,
					'thead',
					{},
					h(
						doc,
						'tr',
						{},
						h(
							doc,
							'th',
							{ scope: 'col' },
							__( 'Severity', 'accessus' )
						),
						h(
							doc,
							'th',
							{ scope: 'col', class: 'accessus-dash-num' },
							__( 'Open issues', 'accessus' )
						),
						h( doc, 'td', {} )
					)
				),
				body
			)
		);
	}

	/**
	 * The rules with the most impact.
	 *
	 * @param summary Summary.
	 * @return Section.
	 */
	private top( summary: Summary ): HTMLElement {
		const { doc } = this;
		const id = 'accessus-dash-top';
		const title = __( 'Top issues by impact', 'accessus' );
		if ( ! summary.top.length ) {
			return this.section(
				id,
				title,
				h( doc, 'p', {}, __( 'No open issues.', 'accessus' ) )
			);
		}
		const body = h( doc, 'tbody', {} );
		for ( const rule of summary.top ) {
			body.append(
				h(
					doc,
					'tr',
					{},
					h(
						doc,
						'th',
						{ scope: 'row' },
						this.issues(
							{ state: 'open', rule_id: rule.rule_id },
							ruleTitle( rule.rule_id )
						)
					),
					h( doc, 'td', {}, severityLabel( rule.severity ) ),
					h(
						doc,
						'td',
						{ class: 'accessus-dash-num' },
						number( rule.pages )
					),
					h(
						doc,
						'td',
						{ class: 'accessus-dash-num' },
						number( rule.issues )
					)
				)
			);
		}
		return this.section(
			id,
			title,
			h(
				doc,
				'p',
				{ class: 'description', id: 'accessus-dash-top-about' },
				__(
					'The kinds of issue to fix first: those on the most pages, with critical issues counting four times as much as low ones.',
					'accessus'
				)
			),
			// In its own scrolling box: four columns don't fit a phone.
			h(
				doc,
				'div',
				{
					class: 'accessus-dash-scroll',
					role: 'region',
					tabindex: '0',
					// Not the section's own name: two landmarks can't share one.
					'aria-label': sprintf(
						/* translators: %s: the section's title. */
						__( '%s (table)', 'accessus' ),
						title
					),
				},
				h(
					doc,
					'table',
					{
						class: 'widefat striped accessus-dash-table',
						'aria-describedby': 'accessus-dash-top-about',
					},
					h(
						doc,
						'thead',
						{},
						h(
							doc,
							'tr',
							{},
							h(
								doc,
								'th',
								{ scope: 'col' },
								__( 'Issue', 'accessus' )
							),
							h(
								doc,
								'th',
								{ scope: 'col' },
								__( 'Severity', 'accessus' )
							),
							h(
								doc,
								'th',
								{ scope: 'col', class: 'accessus-dash-num' },
								__( 'Pages', 'accessus' )
							),
							h(
								doc,
								'th',
								{ scope: 'col', class: 'accessus-dash-num' },
								__( 'Issues', 'accessus' )
							)
						)
					),
					body
				)
			)
		);
	}

	/**
	 * The last scan.
	 *
	 * @param summary Summary.
	 * @return Section.
	 */
	private status( summary: Summary ): HTMLElement {
		const { doc, deps } = this;
		const { last_scan: last } = summary;
		const scan = h( doc, 'p', {}, runText( last.run ) );
		if ( last.page_scan ) {
			scan.append(
				' ',
				sprintf(
					/* translators: %s: date. */
					__( 'Last page scanned: %s.', 'accessus' ),
					dateTime( last.page_scan )
				)
			);
		}
		const actions = h( doc, 'p', { class: 'accessus-dash-actions' } );
		if ( deps.canScan ) {
			actions.append(
				this.link( deps.scanUrl, __( 'Go to Scan site', 'accessus' ) )
			);
		}
		return this.section(
			'accessus-dash-status',
			__( 'Scans', 'accessus' ),
			scan,
			...( actions.childNodes.length ? [ actions ] : [] )
		);
	}
}

/**
 * Build the screen in its root element, if it's on the page.
 *
 * @param doc  Document.
 * @param deps Dependencies.
 * @return Screen, or null.
 */
export function initDashboard(
	doc: Document,
	deps: DashboardDeps
): DashboardScreen | null {
	const root = doc.getElementById( ROOT_ID );
	return root ? new DashboardScreen( root, deps ) : null;
}
