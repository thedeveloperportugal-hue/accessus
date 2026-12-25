/**
 * Where add-ons add to the plugin's screens (docs/dev/extending.md), through
 * WordPress's JavaScript hooks (wp.hooks):
 *
 * - `accessus.issues.columns`: columns at the end of the Issues table.
 * - `accessus.issues.rowActions`: buttons or links under each issue.
 * - `accessus.issues.downloads`: links to files of the issues matching the
 *   filters, next to the list.
 * - `accessus.issues.states`: statuses of the add-on's own, in the Status
 *   filter and on the rows in them.
 * - `accessus.dashboard.cards`: sections at the end of the dashboard.
 * - `accessus.statement.panels`: sections in the statement editor, under
 *   its toolbar.
 * - `accessus.speed.panels`: sections on the Page speed screen, after the
 *   page's result.
 * - `accessus.highlighter.fixes`: a way to fix an issue from the front-end
 *   highlighter, under "How to fix", for the rules it lists.
 *
 * Each is a filter over a list: an add-on adds its items, before the screen
 * starts (enqueue its script with the screen's as a dependency, or earlier).
 * An item with a missing or malformed id, label or function is left out, and
 * an add-on's function that throws shows nothing in its place instead of
 * stopping the screen.
 */

/**
 * WordPress dependencies
 */
import { applyFilters } from '@wordpress/hooks';

/**
 * Internal dependencies
 */
import type { Check } from '../speed/constants';

/** A row of the Issues table, as the REST API gives it (issues/api.ts). */
export interface SlotRow {
	kind: 'issue' | 'group';
	id: number;
	fingerprint: string;
	rule_id: string;
	state: string;
	url_id: number;
	url: string;
}

export interface IssueColumn {
	/** Lowercase letters, digits and hyphens. */
	id: string;
	/** The column's header. */
	label: string;
	/** The cell for a row: text, an element, or null for nothing. */
	cell: ( row: SlotRow, doc: Document ) => Node | string | null;
}

export interface IssueRowAction {
	id: string;
	label: string;
	/** A link to here, if given… */
	href?: ( row: SlotRow ) => string;
	/** …or a button that does this. */
	onClick?: ( row: SlotRow, event: Event ) => void;
	/** Whether it's shown for a row; every row when absent. */
	shows?: ( row: SlotRow ) => boolean;
}

export interface IssueState {
	/** The state's value in the issues API: lowercase letters, digits and hyphens. */
	id: string;
	/** Its option in the Status filter, e.g. "Possible issues". */
	label: string;
	/** What a row in it says, e.g. "Possible issue"; the label when absent. */
	badge?: string;
	/** A sentence under it, e.g. how to confirm it. */
	note?: string;
}

export interface IssueDownload {
	id: string;
	/** The link's text, e.g. "Download as CSV". */
	label: string;
	/** Its address, for the list's query (its page is ignored). */
	href: ( query: Record< string, unknown > ) => string;
}

export interface DashboardCard {
	id: string;
	/** The section's heading. */
	title: string;
	/** Its content, now or once fetched. */
	render: (
		doc: Document
	) => Node | string | Promise< Node | string | null > | null;
}

/** What a statement panel can use of the editor. */
export interface StatementPanelContext {
	/** The statement's language. */
	lang: string;
	/** Save, then fill the draft in from the scans again. */
	refill: () => Promise< void >;
}

export interface StatementPanel {
	id: string;
	/** The section's heading. */
	title: string;
	/** Its content, now or once fetched. */
	render: (
		doc: Document,
		context: StatementPanelContext
	) => Node | string | Promise< Node | string | null > | null;
}

/** What a Page speed panel can use of the screen. */
export interface SpeedPanelContext {
	/** The site's home page. */
	home: string;
	/** The page whose result is shown. */
	current: () => string;
	/** Each page's latest check, newest first. */
	latest: () => Check[];
	/** Check a page's speed and show it; rejects when the check fails. */
	check: ( url: string ) => Promise< void >;
	/** Show a page's latest result. */
	show: ( url: string ) => void;
	/** Call a function when the page shown changes or a check is saved; returns a function that stops. */
	subscribe: ( listener: () => void ) => () => void;
}

export interface SpeedPanel {
	id: string;
	/** The section's heading. */
	title: string;
	/** Its content, now or once fetched. */
	render: (
		doc: Document,
		context: SpeedPanelContext
	) => Node | string | Promise< Node | string | null > | null;
}

const ID = /^[a-z0-9-]{1,40}$/;

/**
 * The valid items of a list from a filter.
 *
 * @param hook  Filter name.
 * @param valid Whether an item is valid.
 * @return Items.
 */
function items< T >( hook: string, valid: ( item: T ) => boolean ): T[] {
	const list = applyFilters( hook, [] ) as unknown;
	if ( ! Array.isArray( list ) ) {
		return [];
	}
	const seen = new Set< string >();
	return ( list as T[] ).filter( ( item ) => {
		if ( ! item || typeof item !== 'object' || ! valid( item ) ) {
			return false;
		}
		const id = ( item as unknown as { id: string } ).id;
		if ( seen.has( id ) ) {
			return false;
		}
		seen.add( id );
		return true;
	} );
}

const named = ( item: { id?: unknown; label?: unknown } ): boolean =>
	typeof item.id === 'string' &&
	ID.test( item.id ) &&
	typeof item.label === 'string' &&
	'' !== item.label;

/**
 * Columns add-ons add to the Issues table.
 *
 * @return Columns.
 */
export function issueColumns(): IssueColumn[] {
	return items< IssueColumn >(
		'accessus.issues.columns',
		( c ) => named( c ) && typeof c.cell === 'function'
	);
}

/**
 * Actions add-ons add under each issue.
 *
 * @return Actions.
 */
export function issueRowActions(): IssueRowAction[] {
	return items< IssueRowAction >(
		'accessus.issues.rowActions',
		( a ) =>
			named( a ) &&
			( typeof a.href === 'function' || typeof a.onClick === 'function' )
	);
}

/** The issue a highlighter fix is for, as GET /issues gives it. */
export interface HighlighterFixIssue {
	id: number;
	url_id: number;
	rule_id: string;
	selector: string;
	/** Raw HTML from the page: use as text only. */
	snippet: string;
	landmark: string;
}

/** What a highlighter fix can use. */
export interface HighlighterFixContext {
	issue: HighlighterFixIssue;
	/** The element on this page, or null when it isn't found. */
	element: Element | null;
	doc: Document;
	/** Announce a message to screen readers, in the panel's live region. */
	say: ( message: string ) => void;
}

export interface HighlighterFix {
	/** Lowercase letters, digits and hyphens. */
	id: string;
	/** The rule IDs it fixes. */
	rules: string[];
	/** Its section, under "How to fix": an element, or null for nothing. */
	render: ( context: HighlighterFixContext ) => Node | null;
}

/** Accessus's own states, which add-ons can't redefine. */
const CORE_STATES = [ 'open', 'dismissed', 'resolved' ];

/**
 * Downloads add-ons add to the Issues screen.
 *
 * @return Downloads.
 */
export function issueDownloads(): IssueDownload[] {
	return items< IssueDownload >(
		'accessus.issues.downloads',
		( d ) => named( d ) && typeof d.href === 'function'
	);
}

/**
 * Statuses add-ons add to the Issues screen.
 *
 * @return States.
 */
export function issueStates(): IssueState[] {
	return items< IssueState >(
		'accessus.issues.states',
		( s ) =>
			named( s ) &&
			! CORE_STATES.includes( s.id ) &&
			( undefined === s.badge || typeof s.badge === 'string' ) &&
			( undefined === s.note || typeof s.note === 'string' )
	);
}

/**
 * Cards add-ons add to the dashboard.
 *
 * @return Cards.
 */
export function dashboardCards(): DashboardCard[] {
	return items< DashboardCard >(
		'accessus.dashboard.cards',
		( c ) =>
			typeof c.id === 'string' &&
			ID.test( c.id ) &&
			typeof c.title === 'string' &&
			'' !== c.title &&
			typeof c.render === 'function'
	);
}

/**
 * Panels add-ons add to the statement editor.
 *
 * @return Panels.
 */
export function statementPanels(): StatementPanel[] {
	return items< StatementPanel >(
		'accessus.statement.panels',
		( p ) =>
			typeof p.id === 'string' &&
			ID.test( p.id ) &&
			typeof p.title === 'string' &&
			'' !== p.title &&
			typeof p.render === 'function'
	);
}

/**
 * Panels add-ons add to the Page speed screen.
 *
 * @return Panels.
 */
export function speedPanels(): SpeedPanel[] {
	return items< SpeedPanel >(
		'accessus.speed.panels',
		( p ) =>
			typeof p.id === 'string' &&
			ID.test( p.id ) &&
			typeof p.title === 'string' &&
			'' !== p.title &&
			typeof p.render === 'function'
	);
}

/**
 * Ways add-ons fix issues from the front-end highlighter. Its first fix for a
 * rule is the one shown.
 *
 * @return Fixes.
 */
export function highlighterFixes(): HighlighterFix[] {
	return items< HighlighterFix >(
		'accessus.highlighter.fixes',
		( f ) =>
			typeof f.id === 'string' &&
			ID.test( f.id ) &&
			Array.isArray( f.rules ) &&
			f.rules.every( ( rule ) => typeof rule === 'string' ) &&
			typeof f.render === 'function'
	);
}

/**
 * Run an add-on's function; on an error, log it and give null.
 *
 * @param what What it is, for the log.
 * @param run  The function.
 * @return Its result, or null.
 */
export function safely< T >( what: string, run: () => T ): T | null {
	try {
		return run();
	} catch ( error ) {
		// eslint-disable-next-line no-console
		console.error( `Accessus: ${ what } failed`, error );
		return null;
	}
}

/**
 * Something an add-on gave, as a node: text as text, never as HTML.
 *
 * @param doc   Document.
 * @param value Node, text, or null.
 * @return Node, or null.
 */
export function asNode(
	doc: Document,
	value: Node | string | null | undefined
): Node | null {
	if ( null === value || undefined === value ) {
		return null;
	}
	return typeof value === 'string' ? doc.createTextNode( value ) : value;
}
