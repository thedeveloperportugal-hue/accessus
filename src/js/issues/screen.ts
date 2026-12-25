/**
 * Accessus > Issues (M1-18): the alpha issues list. A table of page
 * issues and template-level groups with labelled filters, sortable columns
 * (header buttons with aria-sort) and pages of results, over GET /issue-list.
 *
 * Plain DOM with core admin classes, like the Scan site screen. The table is
 * built once; only its body, caption and pager change, so focus stays where
 * it was. Results are announced in one polite live region. Snippets are
 * shown as text, never as HTML.
 */

/**
 * WordPress dependencies
 */
import { __ } from '@wordpress/i18n';

/**
 * Internal dependencies
 */
import { RULE_COPY } from '../rules/copy.generated';
import { h } from '../shared/dom';
import { confidenceLabel, severityLabel } from '../shared/labels';
import {
	asNode,
	issueColumns,
	issueDownloads,
	issueRowActions,
	issueStates,
	safely,
} from '../shared/slots';
import type {
	IssueColumn,
	IssueDownload,
	IssueRowAction,
	IssueState,
} from '../shared/slots';
import type { ListApi, ListQuery, ListRow, SortColumn } from './api';
import {
	captionText,
	columnLabel,
	groupPagesLabel,
	landmarkLabel,
	pageText,
	pagesText,
	reopenLabel,
	resultsText,
	stateLabel,
	typeLabel,
} from './labels';

/** Element the screen is built in (Admin\IssuesScreen::render()). */
export const ROOT_ID = 'accessus-issues-app';

/** Rows per page. */
export const PER_PAGE = 20;

/** Where an add-on's link may go: http(s), or this site. */
const SAFE_HREF = /^(https?:|\/|\?|#)/;

/** Direction a column sorts in when first chosen. */
const FIRST_ORDER: Record< SortColumn, 'asc' | 'desc' > = {
	severity: 'asc',
	pages: 'desc',
	state: 'asc',
	last_seen: 'desc',
};

export type Filter =
	| 'rule_id'
	| 'severity'
	| 'type'
	| 'scope'
	| 'state'
	| 'post_type'
	| 'wcag'
	| 'confidence'
	| 'group_id';

/** Filter names, e.g. for reading them from the page's URL. */
export const FILTERS: Filter[] = [
	'rule_id',
	'severity',
	'type',
	'wcag',
	'confidence',
	'scope',
	'state',
	'post_type',
	'group_id',
];

/** The status listed when the URL doesn't name one. */
const DEFAULT_STATE = 'open';

/**
 * A query string with the filters that differ from the defaults, keeping
 * everything else in it (such as WordPress's `page`).
 *
 * @param search  Query string.
 * @param filters Filters.
 * @return Query string.
 */
export function filterSearch(
	search: string,
	filters: Partial< Record< Filter, string > >
): string {
	const params = new URLSearchParams( search );
	for ( const name of FILTERS ) {
		params.delete( name );
		const value = filters[ name ] ?? '';
		if ( 'state' === name ? value !== DEFAULT_STATE : value ) {
			params.set( name, value );
		}
	}
	return `?${ params }`;
}

export interface IssuesDeps {
	api: ListApi;
	/** Public post types for the filter. */
	postTypes: Array< { name: string; label: string } >;
	/** WCAG success criteria the rules cover, for the filter. */
	wcag: string[];
	/** The Fixes screen, or '' when the user can't manage fixes. */
	fixesUrl?: string;
	/** The address of the file with every row of a query (M2-16). */
	/**
	 * Filters to start with, e.g. from a dashboard link (M2-14). Values that
	 * aren't one of a filter's choices are ignored.
	 */
	initial?: Partial< Record< Filter, string > >;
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

export class IssuesScreen {
	/** Resolves once the first results are shown. */
	public readonly ready: Promise< void >;

	private readonly doc: Document;

	private readonly deps: IssuesDeps;

	private readonly el: ReturnType< IssuesScreen[ 'build' ] >;

	private sort: SortColumn = 'severity';

	private order: 'asc' | 'desc' = 'asc';

	private page = 1;

	private pages = 1;

	private controller: AbortController | null = null;

	/** The template-level group listed page by page, or ''. */
	private group: string;

	/** Columns, actions and states add-ons add (shared/slots.ts), read once. */
	private readonly columns: IssueColumn[];

	private readonly actions: IssueRowAction[];

	private readonly states: IssueState[];

	private readonly downloads: IssueDownload[];

	constructor( root: HTMLElement, deps: IssuesDeps ) {
		this.doc = root.ownerDocument;
		this.deps = deps;
		this.group = /^\d+$/.test( deps.initial?.group_id ?? '' )
			? ( deps.initial?.group_id as string )
			: '';
		this.columns = issueColumns();
		this.actions = issueRowActions();
		this.states = issueStates();
		this.downloads = issueDownloads();
		this.el = this.build();
		root.replaceChildren( this.el.root );
		this.bind();
		this.ready = this.load();
	}

	/**
	 * Build the screen.
	 *
	 * @return Elements.
	 */
	private build() {
		const { doc } = this;
		const announce = h( doc, 'div', {
			role: 'status',
			'aria-live': 'polite',
			class: 'screen-reader-text',
		} );

		const select = (
			name: Exclude< Filter, 'group_id' >,
			label: string,
			options: Array< [ string, string ] >,
			fallback = ''
		) => {
			const id = `accessus-issues-filter-${ name.replace( '_', '-' ) }`;
			const control = h( doc, 'select', { id, name } );
			const wanted = this.deps.initial?.[ name ];
			const value = options.some(
				( [ optionValue ] ) => optionValue === wanted
			)
				? wanted
				: fallback;
			for ( const [ optionValue, text ] of options ) {
				const option = h( doc, 'option', { value: optionValue }, text );
				option.selected = optionValue === value;
				control.append( option );
			}
			return {
				control,
				field: h(
					doc,
					'p',
					{ class: 'accessus-issues-filter' },
					h( doc, 'label', { for: id }, label ),
					control
				),
			};
		};

		const rules = Object.keys( RULE_COPY )
			.map( ( id ): [ string, string ] => [ id, ruleTitle( id ) ] )
			.sort( ( a, b ) => a[ 1 ].localeCompare( b[ 1 ] ) );
		const filters = {
			rule_id: select( 'rule_id', __( 'Issue', 'accessus' ), [
				[ '', __( 'All issues', 'accessus' ) ],
				...rules,
			] ),
			severity: select( 'severity', __( 'Severity', 'accessus' ), [
				[ '', __( 'All severities', 'accessus' ) ],
				...[ 1, 2, 3, 4 ].map( ( n ): [ string, string ] => [
					String( n ),
					severityLabel( n ),
				] ),
			] ),
			type: select( 'type', __( 'Type', 'accessus' ), [
				[ '', __( 'All types', 'accessus' ) ],
				[ 'violation', typeLabel( 'violation' ) ],
				[ 'needs-review', typeLabel( 'needs-review' ) ],
			] ),
			wcag: select( 'wcag', __( 'WCAG criterion', 'accessus' ), [
				[ '', __( 'All criteria', 'accessus' ) ],
				...this.deps.wcag.map( ( criterion ): [ string, string ] => [
					criterion,
					criterion,
				] ),
			] ),
			confidence: select( 'confidence', __( 'Confidence', 'accessus' ), [
				[ '', __( 'Any confidence', 'accessus' ) ],
				...[ 'definite', 'likely', 'manual' ].map(
					( value ): [ string, string ] => [
						value,
						confidenceLabel( value ),
					]
				),
			] ),
			scope: select( 'scope', __( 'Scope', 'accessus' ), [
				[ '', __( 'All', 'accessus' ) ],
				[ 'page', __( 'On one page', 'accessus' ) ],
				[ 'template', __( 'Across pages', 'accessus' ) ],
			] ),
			state: select(
				'state',
				__( 'Status', 'accessus' ),
				[
					[ 'open', stateLabel( 'open' ) ],
					[ 'dismissed', stateLabel( 'dismissed' ) ],
					[ 'resolved', stateLabel( 'resolved' ) ],
					[ '', __( 'Any status', 'accessus' ) ],
					// Add-ons' own (shared/slots.ts): never mixed into the other lists.
					...this.states.map( ( state ): [ string, string ] => [
						state.id,
						state.label,
					] ),
				],
				DEFAULT_STATE
			),
			post_type: select( 'post_type', __( 'Post type', 'accessus' ), [
				[ '', __( 'All post types', 'accessus' ) ],
				...this.deps.postTypes.map( ( type ): [ string, string ] => [
					type.name,
					type.label,
				] ),
			] ),
		};
		const reset = h(
			doc,
			'button',
			{ type: 'button', class: 'button' },
			__( 'Reset filters', 'accessus' )
		);
		const allIssues = h(
			doc,
			'button',
			{ type: 'button', class: 'button-link' },
			__( 'Show all issues', 'accessus' )
		);
		const groupNote = h(
			doc,
			'p',
			{ hidden: ! this.group },
			__(
				'Showing one issue that is on several pages, page by page.',
				'accessus'
			),
			' ',
			allIssues
		);
		const form = h(
			doc,
			'form',
			{
				class: 'accessus-issues-filters',
				role: 'search',
				'aria-label': __( 'Filter issues', 'accessus' ),
			},
			...Object.values( filters ).map( ( filter ) => filter.field ),
			h( doc, 'p', { class: 'accessus-issues-filter' }, reset )
		);

		// Add-ons' downloads (Accessus Pro's CSV and JSON), kept to the filters.
		const links = this.downloads.map( ( download ) => ( {
			download,
			link: h(
				doc,
				'a',
				{ class: 'button', download: '', href: '#' },
				download.label
			),
		} ) );

		const error = h( doc, 'div', {
			class: 'notice notice-error inline',
			hidden: true,
		} );

		const caption = h( doc, 'caption', { id: 'accessus-issues-caption' } );
		const sorts: Record< SortColumn, HTMLButtonElement > = {
			severity: this.sortButton( 'severity' ),
			pages: this.sortButton( 'pages' ),
			state: this.sortButton( 'state' ),
			last_seen: this.sortButton( 'last_seen' ),
		};
		const th = ( label: Node | string ) =>
			h( doc, 'th', { scope: 'col' }, label );
		const headers: Record< SortColumn, HTMLTableCellElement > = {
			severity: th( sorts.severity ),
			pages: th( sorts.pages ),
			state: th( sorts.state ),
			last_seen: th( sorts.last_seen ),
		};
		const body = h( doc, 'tbody', {} );
		const table = h(
			doc,
			'table',
			{ class: 'widefat striped accessus-issues-table' },
			caption,
			h(
				doc,
				'thead',
				{},
				h(
					doc,
					'tr',
					{},
					th( __( 'Issue', 'accessus' ) ),
					headers.severity,
					th( __( 'Type', 'accessus' ) ),
					headers.pages,
					headers.state,
					headers.last_seen,
					...this.columns.map( ( column ) => th( column.label ) )
				)
			),
			body
		);

		const previous = h(
			doc,
			'button',
			{ type: 'button', class: 'button' },
			__( 'Previous page', 'accessus' )
		);
		const next = h(
			doc,
			'button',
			{ type: 'button', class: 'button' },
			__( 'Next page', 'accessus' )
		);
		const pageLabel = h( doc, 'span', { class: 'accessus-issues-page' } );
		const pager = h(
			doc,
			'nav',
			{
				class: 'accessus-issues-pager',
				'aria-label': __( 'Pages of results', 'accessus' ),
			},
			previous,
			pageLabel,
			next
		);
		const downloads = h(
			doc,
			'p',
			{ class: 'accessus-issues-downloads', hidden: ! links.length },
			__( 'All the issues matching these filters:', 'accessus' ),
			...links.flatMap( ( { link } ) => [ ' ', link ] )
		);

		const root = h(
			doc,
			'div',
			{ class: 'accessus-issues' },
			announce,
			form,
			groupNote,
			error,
			// Scrolls on its own on narrow screens; focusable so keyboard users
			// can scroll it too.
			h(
				doc,
				'div',
				{
					class: 'accessus-issues-scroll',
					role: 'region',
					tabindex: '0',
					'aria-labelledby': 'accessus-issues-caption',
				},
				table
			),
			pager,
			downloads
		);
		return {
			root,
			announce,
			form,
			filters,
			reset,
			allIssues,
			groupNote,
			error,
			caption,
			sorts,
			headers,
			body,
			previous,
			next,
			pageLabel,
			links,
		};
	}

	/**
	 * A header button that sorts by a column.
	 *
	 * @param column Column.
	 * @return Button.
	 */
	private sortButton( column: SortColumn ): HTMLButtonElement {
		const button = h(
			this.doc,
			'button',
			{ type: 'button', class: 'accessus-issues-sort' },
			columnLabel( column )
		);
		button.addEventListener( 'click', () => {
			if ( this.sort === column ) {
				this.order = 'asc' === this.order ? 'desc' : 'asc';
			} else {
				this.order = FIRST_ORDER[ column ];
			}
			this.sort = column;
			this.page = 1;
			void this.load();
		} );
		return button;
	}

	/**
	 * Wire up the filters and pager.
	 */
	private bind(): void {
		const { el } = this;
		for ( const filter of Object.values( el.filters ) ) {
			filter.control.addEventListener( 'change', () => {
				this.page = 1;
				void this.load();
			} );
		}
		el.form.addEventListener( 'submit', ( event ) => {
			event.preventDefault();
			this.page = 1;
			void this.load();
		} );
		el.reset.addEventListener( 'click', () => {
			for ( const filter of Object.values( el.filters ) ) {
				filter.control.value =
					'state' === filter.control.name ? DEFAULT_STATE : '';
			}
			this.clearGroup();
		} );
		el.allIssues.addEventListener( 'click', () => {
			this.clearGroup();
			el.filters.rule_id.control.focus();
		} );
		el.previous.addEventListener( 'click', () => this.turn( -1 ) );
		el.next.addEventListener( 'click', () => this.turn( 1 ) );
	}

	/**
	 * Go back from one group's pages to the whole list.
	 */
	private clearGroup(): void {
		this.group = '';
		this.el.groupNote.hidden = true;
		this.page = 1;
		void this.load();
	}

	/**
	 * Go to the previous or next page, if there is one.
	 *
	 * @param step -1 or 1.
	 */
	private turn( step: number ): void {
		const page = this.page + step;
		if ( page < 1 || page > this.pages ) {
			return;
		}
		this.page = page;
		void this.load();
	}

	/**
	 * The query for the current filters, sort and page.
	 *
	 * @return Query.
	 */
	public query(): ListQuery {
		const value = ( name: keyof IssuesScreen[ 'el' ][ 'filters' ] ) =>
			this.el.filters[ name ].control.value || undefined;
		const severity = value( 'severity' );
		return {
			rule_id: value( 'rule_id' ),
			severity: severity ? Number( severity ) : undefined,
			type: value( 'type' ),
			scope: value( 'scope' ),
			state: value( 'state' ),
			post_type: value( 'post_type' ),
			wcag: value( 'wcag' ),
			confidence: value( 'confidence' ),
			group_id: this.group ? Number( this.group ) : undefined,
			orderby: this.sort,
			order: this.order,
			page: this.page,
			per_page: PER_PAGE,
		};
	}

	/**
	 * Keep the filters in the page's URL, so the view can be linked.
	 */
	private remember(): void {
		const win = this.doc.defaultView;
		if ( ! win ) {
			return;
		}
		const filters: Partial< Record< Filter, string > > = {
			group_id: this.group,
		};
		for ( const [ name, filter ] of Object.entries( this.el.filters ) ) {
			filters[ name as Filter ] = filter.control.value;
		}
		win.history.replaceState(
			win.history.state,
			'',
			filterSearch( win.location.search, filters )
		);
	}

	/**
	 * Load and show the current page of results. A newer load cancels an
	 * older one.
	 */
	private async load(): Promise< void > {
		this.remember();
		const query = this.query();
		for ( const { download, link } of this.el.links ) {
			const href = safely( `the download "${ download.id }"`, () =>
				download.href( { ...query } )
			);
			link.href =
				typeof href === 'string' && SAFE_HREF.test( href ) ? href : '#';
		}
		this.controller?.abort();
		const controller = new AbortController();
		this.controller = controller;
		this.el.root.setAttribute( 'aria-busy', 'true' );
		try {
			const { rows, total } = await this.deps.api.list(
				query,
				controller.signal
			);
			if ( controller.signal.aborted ) {
				return;
			}
			this.el.error.hidden = true;
			this.show( rows, total );
			this.say( resultsText( total ) );
		} catch ( error ) {
			if ( controller.signal.aborted ) {
				return;
			}
			const message =
				error instanceof Error && error.message
					? error.message
					: __( 'The issues could not be loaded.', 'accessus' );
			this.el.error.replaceChildren( h( this.doc, 'p', {}, message ) );
			this.el.error.hidden = false;
			this.say( message );
		} finally {
			if ( this.controller === controller ) {
				this.el.root.removeAttribute( 'aria-busy' );
			}
		}
	}

	/**
	 * Show a page of results.
	 *
	 * @param rows  Rows.
	 * @param total Matching rows.
	 */
	private show( rows: ListRow[], total: number ): void {
		const { el, doc } = this;
		this.pages = Math.max( 1, Math.ceil( total / PER_PAGE ) );
		const first = total ? ( this.page - 1 ) * PER_PAGE + 1 : 0;
		el.caption.textContent = captionText(
			first,
			first + rows.length - 1,
			total,
			this.sort,
			this.order
		);
		for ( const [ column, header ] of Object.entries( el.headers ) ) {
			if ( column === this.sort ) {
				header.setAttribute(
					'aria-sort',
					'asc' === this.order ? 'ascending' : 'descending'
				);
			} else {
				header.removeAttribute( 'aria-sort' );
			}
		}

		el.body.replaceChildren(
			...( rows.length
				? rows.map( ( row ) => this.row( row ) )
				: [
						h(
							doc,
							'tr',
							{},
							h(
								doc,
								'td',
								{ colspan: String( 6 + this.columns.length ) },
								__(
									'No issues match these filters.',
									'accessus'
								)
							)
						),
					] )
		);

		el.pageLabel.textContent = pageText( this.page, this.pages );
		// aria-disabled, not disabled, so a focused button keeps focus.
		el.previous.setAttribute( 'aria-disabled', String( this.page <= 1 ) );
		el.next.setAttribute(
			'aria-disabled',
			String( this.page >= this.pages )
		);
	}

	/**
	 * A table row.
	 *
	 * @param row Row.
	 * @return Element.
	 */
	private row( row: ListRow ): HTMLTableRowElement {
		const { doc } = this;
		const issue = h(
			doc,
			'td',
			{},
			h( doc, 'strong', {}, ruleTitle( row.rule_id ) )
		);
		if ( row.snippet ) {
			// textContent: the snippet is the page's HTML, shown as code.
			const code = h( doc, 'code', { class: 'accessus-issues-snippet' } );
			code.textContent = row.snippet;
			issue.append( h( doc, 'br' ), code );
		}
		const actions = this.rowActions( row );
		if ( actions ) {
			issue.append( actions );
		}

		const where = h( doc, 'td', {} );
		if ( 'group' === row.kind ) {
			const place = landmarkLabel( row.landmark );
			const link = h(
				doc,
				'a',
				{
					href: filterSearch(
						doc.defaultView?.location.search ?? '',
						{
							state: this.el.filters.state.control.value,
							group_id: String( row.id ),
						}
					),
					'aria-label': groupPagesLabel(
						row.pages,
						ruleTitle( row.rule_id )
					),
				},
				pagesText( row.pages )
			);
			where.append( link );
			if ( place ) {
				where.append( h( doc, 'br' ), place );
			}
		} else {
			let path = row.url;
			try {
				const url = new URL( row.url );
				path = url.pathname + url.search;
			} catch {
				// Not a URL: show it as it is.
			}
			where.append( h( doc, 'a', { href: row.url }, path ) );
			if ( 'mobile' === row.viewport ) {
				where.append(
					h( doc, 'br' ),
					__( 'At mobile width only', 'accessus' )
				);
			}
		}

		const status = h( doc, 'td', {} );
		const own = this.states.find( ( state ) => state.id === row.state );
		if ( own ) {
			status.append(
				h(
					doc,
					'span',
					{
						class: `accessus-issues-badge accessus-issues-state-${ own.id }`,
					},
					own.badge || own.label
				),
				...( own.note ? [ h( doc, 'br' ), own.note ] : [] )
			);
		} else {
			status.append( stateLabel( row.state ) );
		}
		if ( row.fix_available ) {
			const label = __( 'Fix available', 'accessus' );
			status.append(
				h( doc, 'br' ),
				this.deps.fixesUrl
					? h( doc, 'a', { href: this.deps.fixesUrl }, label )
					: h(
							doc,
							'span',
							{ class: 'accessus-issues-badge' },
							label
						)
			);
		}
		const reopened = reopenLabel( row.reopen_reason );
		if ( reopened && 'open' === row.state ) {
			status.append(
				h( doc, 'br' ),
				h( doc, 'span', { class: 'accessus-issues-badge' }, reopened )
			);
		}

		return h(
			doc,
			'tr',
			{},
			issue,
			h( doc, 'td', {}, severityLabel( row.severity ) ),
			h( doc, 'td', {}, typeLabel( row.type ) ),
			where,
			status,
			h( doc, 'td', {}, this.dateText( row.last_seen ) ),
			...this.columns.map( ( column ) => {
				const cell = h( doc, 'td', {} );
				const content = asNode(
					doc,
					safely( `the column "${ column.id }"`, () =>
						column.cell( row, doc )
					)
				);
				if ( content ) {
					cell.append( content );
				}
				return cell;
			} )
		);
	}

	/**
	 * The actions add-ons add under an issue, as a list of links and buttons.
	 *
	 * @param row Row.
	 * @return The list, or null when there are none.
	 */
	private rowActions( row: ListRow ): HTMLUListElement | null {
		const { doc } = this;
		const shown = this.actions.filter(
			( action ) =>
				! action.shows ||
				true ===
					safely( `the action "${ action.id }"`, () =>
						action.shows!( row )
					)
		);
		if ( ! shown.length ) {
			return null;
		}
		return h(
			doc,
			'ul',
			{ class: 'accessus-issues-actions' },
			...shown.map( ( action ) => {
				let control: HTMLElement;
				const href = action.href
					? safely( `the action "${ action.id }"`, () =>
							action.href!( row )
						)
					: null;
				if (
					typeof href === 'string' &&
					/^(https?:|\/|\?|#)/.test( href )
				) {
					control = h( doc, 'a', { href }, action.label );
				} else {
					control = h(
						doc,
						'button',
						{ type: 'button', class: 'button-link' },
						action.label
					);
					control.addEventListener( 'click', ( event ) =>
						safely( `the action "${ action.id }"`, () =>
							action.onClick?.( row, event )
						)
					);
				}
				return h( doc, 'li', {}, control );
			} )
		);
	}

	/**
	 * A date in the page's locale.
	 *
	 * @param value RFC 3339 date, or null.
	 * @return Text.
	 */
	private dateText( value: string | null ): string {
		if ( ! value ) {
			return '';
		}
		const date = new Date( value );
		return Number.isNaN( date.getTime() )
			? value
			: new Intl.DateTimeFormat(
					this.doc.documentElement.lang || undefined,
					{
						dateStyle: 'medium',
						timeStyle: 'short',
					}
				).format( date );
	}

	/**
	 * Announce a message, emptying the region first so repeats are read.
	 *
	 * @param message Text.
	 */
	private say( message: string ): void {
		this.el.announce.textContent = '';
		this.el.announce.textContent = message;
	}
}

/**
 * Start the screen in its root element.
 *
 * @param doc  Document.
 * @param deps Dependencies.
 * @return The screen, or null when the root isn't on the page.
 */
export function initIssues(
	doc: Document,
	deps: IssuesDeps
): IssuesScreen | null {
	const root = doc.getElementById( ROOT_ID );
	return root ? new IssuesScreen( root, deps ) : null;
}
