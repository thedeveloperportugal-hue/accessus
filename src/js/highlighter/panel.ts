/**
 * The front-end highlighter panel (M1-19): steps through the page's open
 * issues, outlines each element, and shows the rule's description and fix.
 *
 * - Docks on the left, at the bottom or on the right (remembered in this
 *   browser); not modal, so focus moves freely between it and the page. On
 *   a first visit it sits at the end of the line, or at the bottom on a
 *   window under 1024 pixels wide, where a side panel leaves the page too
 *   little room. Under 600 pixels it's always at the bottom.
 * - While open, the page makes room for it (M1-23): padding on the side it
 *   is docked, or at the bottom, so nothing focused on the page is hidden
 *   under it (WCAG 2.4.11).
 * - On open, focus moves to the panel (to the issue when opened on one); on
 *   close it returns to the trigger. Esc closes it.
 * - Each issue change is announced in a polite live region.
 * - Snippets are shown as text, never as HTML.
 * - Everything it adds carries data-accessus-ui, so scans skip it.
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
import { highlighterFixes, safely } from '../shared/slots';
import { reopenLabel, severityLabel, typeLabel } from '../shared/labels';
import type { HighlighterApi, PageIssue } from './api';
import { MAX_ISSUES } from './api';
import { hasNoSize, locate } from './locate';
import { Outline } from './outline';
import { PRO_FIXABLE_RULES, proFixNote } from './pro-fix';
import type { ProFixNote } from './pro-fix';

/** ID of the panel; the toolbar link points at it. */
export const PANEL_ID = 'accessus-highlighter';

/** Browser storage key for the dock side. */
const DOCK_KEY = 'accessus-highlighter-dock';

export type Dock = 'left' | 'bottom' | 'right';

/** The places it docks, in the order the buttons show them. */
const DOCKS: Dock[] = [ 'left', 'bottom', 'right' ];

/** Below this window width, a first visit docks it at the bottom. */
export const BOTTOM_BELOW = 1024;

export interface HighlighterDeps {
	api: HighlighterApi;
	/** This page's URL, as stored for scans. */
	pageUrl: string;
	/** Whether "Report a false positive" is offered (dogfooding, M1-21). */
	reportFalsePositives?: boolean;
	/** Storage for the dock side; defaults to localStorage. */
	storage?: Pick< Storage, 'getItem' | 'setItem' > | null;
	/** Told the page's number of open issues once loaded; null when it was never scanned. */
	onCount?: ( total: number | null ) => void;
	/** The note on fixing from here with Accessus Pro; none when Pro is active or its previews are hidden. */
	proFix?: ProFixNote | null;
}

/** An issue with its element on this page. */
interface Located {
	issue: PageIssue;
	element: Element | null;
}

/**
 * Issues in page order; ones not found on the page last, most severe first.
 *
 * @param items Issues with their elements.
 * @return Sorted copy.
 */
export function pageOrder( items: Located[] ): Located[] {
	return [ ...items ].sort( ( a, b ) => {
		if ( a.element && b.element ) {
			if ( a.element === b.element ) {
				return a.issue.severity - b.issue.severity;
			}
			// eslint-disable-next-line no-bitwise -- compareDocumentPosition returns a bit mask.
			return a.element.compareDocumentPosition( b.element ) &
				Node.DOCUMENT_POSITION_FOLLOWING
				? -1
				: 1;
		}
		if ( a.element || b.element ) {
			return a.element ? -1 : 1;
		}
		return a.issue.severity - b.issue.severity;
	} );
}

/**
 * Rule copy, with a fallback for rules the bundle doesn't know.
 *
 * @param ruleId Rule ID.
 * @return Copy.
 */
function copyFor( ruleId: string ): {
	title: string;
	why: string;
	fix: string;
	fixWordPress: string;
} {
	const copy = RULE_COPY[ ruleId ]?.();
	return copy ?? { title: ruleId, why: '', fix: '', fixWordPress: '' };
}

export class HighlighterPanel {
	private readonly doc: Document;

	private readonly deps: HighlighterDeps;

	private readonly el: ReturnType< HighlighterPanel[ 'build' ] >;

	private readonly outline: Outline;

	private items: Located[] = [];

	private total = 0;

	private index = 0;

	private trigger: HTMLElement | null = null;

	private loaded: Promise< void > | null = null;

	/** Issues reported as false positives here (M1-21). */
	private readonly reportedIds = new Set< number >();

	/** Keeps the room the page makes for the panel the panel's size. */
	private sizer: ResizeObserver | null = null;

	constructor( doc: Document, deps: HighlighterDeps ) {
		this.doc = doc;
		this.deps = deps;
		this.outline = new Outline( doc );
		this.el = this.build();
		this.bind();
	}

	/** Whether the panel is showing. */
	get isOpen(): boolean {
		return this.el.root.isConnected && ! this.el.root.hidden;
	}

	/** The panel element. */
	get root(): HTMLElement {
		return this.el.root;
	}

	/**
	 * Set the element that opens the panel, where focus returns on close.
	 *
	 * @param trigger Element.
	 */
	setTrigger( trigger: HTMLElement | null ): void {
		this.trigger = trigger;
		if ( trigger ) {
			trigger.setAttribute( 'aria-controls', PANEL_ID );
			trigger.setAttribute( 'aria-expanded', 'false' );
			if ( 'A' === trigger.tagName ) {
				trigger.setAttribute( 'role', 'button' );
			}
		}
	}

	/**
	 * Open the panel, on one issue or on the first one.
	 *
	 * @param issueId Issue to show; 0 for the first.
	 * @return Resolves once the issue is shown.
	 */
	async open( issueId = 0 ): Promise< void > {
		if ( ! this.el.root.isConnected ) {
			this.doc.body.append( this.el.root );
		}
		this.el.root.hidden = false;
		this.makeRoom( true );
		this.trigger?.setAttribute( 'aria-expanded', 'true' );
		this.el.title.focus();

		this.loaded = this.loaded ?? this.load( issueId );
		await this.loaded;
		if ( ! this.isOpen ) {
			return;
		}
		const at = this.items.findIndex(
			( item ) => item.issue.id === issueId
		);
		this.go( at >= 0 ? at : this.index, true );
	}

	/**
	 * Close the panel and give focus back to the trigger.
	 */
	close(): void {
		if ( ! this.isOpen ) {
			return;
		}
		this.el.root.hidden = true;
		this.makeRoom( false );
		this.outline.show( null );
		this.trigger?.setAttribute( 'aria-expanded', 'false' );
		( this.trigger ?? this.doc.body ).focus();
	}

	/**
	 * Open or close.
	 */
	toggle(): void {
		if ( this.isOpen ) {
			this.close();
		} else {
			void this.open();
		}
	}

	/**
	 * Build the panel.
	 *
	 * @return Elements.
	 */
	private build() {
		const { doc } = this;
		const dock = this.storedDock();
		const title = h(
			doc,
			'h2',
			{
				id: 'accessus-hl-title',
				class: 'accessus-hl__title',
				tabindex: '-1',
			},
			__( 'Accessibility issues', 'accessus' )
		);
		// Where it sits: three buttons, the current one pressed.
		const dockLabels: Record< Dock, string > = {
			left: __( 'Dock on the left', 'accessus' ),
			bottom: __( 'Dock at the bottom', 'accessus' ),
			right: __( 'Dock on the right', 'accessus' ),
		};
		const dockButtons = Object.fromEntries(
			DOCKS.map( ( side ) => [
				side,
				h(
					doc,
					'button',
					{
						type: 'button',
						class: `accessus-hl__button accessus-hl__dock accessus-hl__dock--${ side }`,
						'aria-pressed': String( side === dock ),
						'data-dock': side,
					},
					dockLabels[ side ]
				),
			] )
		) as Record< Dock, HTMLButtonElement >;
		const dockButton = h(
			doc,
			'div',
			{
				class: 'accessus-hl__docks',
				role: 'group',
				'aria-label': __( 'Where the panel sits', 'accessus' ),
			},
			...DOCKS.map( ( side ) => dockButtons[ side ] )
		);
		const closeButton = h(
			doc,
			'button',
			{ type: 'button', class: 'accessus-hl__button' },
			__( 'Close', 'accessus' )
		);
		const announce = h( doc, 'div', {
			class: 'accessus-hl__sr',
			role: 'status',
			'aria-live': 'polite',
		} );
		const status = h( doc, 'p', { class: 'accessus-hl__status' } );

		const counter = h( doc, 'p', { class: 'accessus-hl__counter' } );
		const previous = h(
			doc,
			'button',
			{ type: 'button', class: 'accessus-hl__button' },
			__( 'Previous issue', 'accessus' )
		);
		const next = h(
			doc,
			'button',
			{ type: 'button', class: 'accessus-hl__button' },
			__( 'Next issue', 'accessus' )
		);
		const ruleTitle = h( doc, 'h3', {
			class: 'accessus-hl__rule',
			tabindex: '-1',
		} );
		const meta = h( doc, 'p', { class: 'accessus-hl__meta' } );
		const missing = h(
			doc,
			'p',
			{ class: 'accessus-hl__notice', hidden: true },
			__(
				'Element not found on this page (it may be hidden, dynamic, or changed).',
				'accessus'
			)
		);
		const why = h( doc, 'p', {} );
		const fix = h( doc, 'p', {} );
		const fixWordPress = h( doc, 'p', {} );
		// An add-on's way to fix it from here, or the note on Pro's.
		const fixBox = h( doc, 'div', {
			class: 'accessus-hl__fix',
			hidden: true,
		} );
		const code = h( doc, 'code', {} );
		const codeBox = h(
			doc,
			'pre',
			{
				id: 'accessus-hl-code',
				class: 'accessus-hl__code',
				hidden: true,
			},
			code
		);
		const showCode = h(
			doc,
			'button',
			{
				type: 'button',
				class: 'accessus-hl__button',
				'aria-expanded': 'false',
				'aria-controls': 'accessus-hl-code',
			},
			__( 'Show code', 'accessus' )
		);
		const reportToggle = h(
			doc,
			'button',
			{
				type: 'button',
				class: 'accessus-hl__button',
				'aria-expanded': 'false',
				'aria-controls': 'accessus-hl-report',
			},
			__( 'Report a false positive', 'accessus' )
		);
		const note = h( doc, 'textarea', {
			id: 'accessus-hl-note',
			class: 'accessus-hl__note',
			rows: '3',
			maxlength: '1000',
		} );
		const send = h(
			doc,
			'button',
			{ type: 'submit', class: 'accessus-hl__button' },
			__( 'Send report', 'accessus' )
		);
		const reportForm = h(
			doc,
			'form',
			{ id: 'accessus-hl-report', hidden: true },
			h(
				doc,
				'p',
				{},
				h(
					doc,
					'label',
					{ for: 'accessus-hl-note' },
					__( 'What’s wrong with this issue? (optional)', 'accessus' )
				),
				note
			),
			h( doc, 'p', {}, send )
		);
		const reported = h( doc, 'p', {
			class: 'accessus-hl__reported',
			hidden: true,
		} );
		const report = h(
			doc,
			'div',
			{
				class: 'accessus-hl__report',
				hidden: ! this.deps.reportFalsePositives,
			},
			h( doc, 'p', {}, reportToggle ),
			reportForm,
			reported
		);
		const issue = h(
			doc,
			'div',
			{ class: 'accessus-hl__issue', hidden: true },
			counter,
			h( doc, 'p', { class: 'accessus-hl__nav' }, previous, next ),
			ruleTitle,
			meta,
			missing,
			h( doc, 'h4', {}, __( 'Why it matters', 'accessus' ) ),
			why,
			h( doc, 'h4', {}, __( 'How to fix', 'accessus' ) ),
			fix,
			fixWordPress,
			fixBox,
			h( doc, 'p', {}, showCode ),
			codeBox,
			report
		);

		const root = h(
			doc,
			'aside',
			{
				id: PANEL_ID,
				class: `accessus-hl accessus-hl--${ dock }`,
				'aria-labelledby': 'accessus-hl-title',
				'data-accessus-ui': true,
				hidden: true,
			},
			h(
				doc,
				'div',
				{ class: 'accessus-hl__bar' },
				title,
				dockButton,
				closeButton
			),
			announce,
			status,
			issue
		);
		return {
			root,
			title,
			dockButton,
			dockButtons,
			closeButton,
			announce,
			status,
			issue,
			counter,
			previous,
			next,
			ruleTitle,
			meta,
			missing,
			why,
			fix,
			fixWordPress,
			fixBox,
			code,
			codeBox,
			showCode,
			report,
			reportToggle,
			reportForm,
			note,
			send,
			reported,
		};
	}

	/**
	 * Wire up the buttons and keys.
	 */
	private bind(): void {
		const { el } = this;
		this.showDock( this.storedDock() );
		el.closeButton.addEventListener( 'click', () => this.close() );
		for ( const side of DOCKS ) {
			el.dockButtons[ side ].addEventListener( 'click', () => {
				this.showDock( side );
				try {
					(
						this.deps.storage ?? this.doc.defaultView?.localStorage
					)?.setItem( DOCK_KEY, side );
				} catch {
					// Storage blocked: the side just isn't remembered.
				}
			} );
		}
		el.previous.addEventListener( 'click', () => this.step( -1 ) );
		el.next.addEventListener( 'click', () => this.step( 1 ) );
		el.reportToggle.addEventListener( 'click', () => {
			const show = el.reportForm.hidden;
			el.reportForm.hidden = ! show;
			el.reportToggle.setAttribute( 'aria-expanded', String( show ) );
			if ( show ) {
				el.note.focus();
			}
		} );
		el.reportForm.addEventListener( 'submit', ( event ) => {
			event.preventDefault();
			void this.reportFalsePositive();
		} );
		el.showCode.addEventListener( 'click', () => {
			const show = el.codeBox.hidden;
			el.codeBox.hidden = ! show;
			el.showCode.setAttribute( 'aria-expanded', String( show ) );
			el.showCode.textContent = show
				? __( 'Hide code', 'accessus' )
				: __( 'Show code', 'accessus' );
		} );
		el.root.addEventListener( 'keydown', ( event ) => {
			if ( 'Escape' === event.key ) {
				event.preventDefault();
				this.close();
			}
		} );
	}

	/**
	 * Where the panel was docked last. The first time: at the bottom on a
	 * window under BOTTOM_BELOW pixels, otherwise the end of the line (the
	 * right, or the left in right-to-left languages).
	 *
	 * @return Side.
	 */
	private storedDock(): Dock {
		const width = this.doc.defaultView?.innerWidth ?? BOTTOM_BELOW;
		let fallback: Dock =
			'rtl' === this.doc.documentElement.dir ? 'left' : 'right';
		if ( width < BOTTOM_BELOW ) {
			fallback = 'bottom';
		}
		try {
			const stored = (
				this.deps.storage ?? this.doc.defaultView?.localStorage
			)?.getItem( DOCK_KEY );
			return DOCKS.includes( stored as Dock )
				? ( stored as Dock )
				: fallback;
		} catch {
			return fallback;
		}
	}

	/**
	 * Where the panel is docked now.
	 *
	 * @return Side.
	 */
	private currentDock(): Dock {
		return (
			DOCKS.find( ( side ) =>
				this.el.root.classList.contains( `accessus-hl--${ side }` )
			) ?? 'right'
		);
	}

	/**
	 * Dock the panel on one side.
	 *
	 * @param side Side.
	 */
	private showDock( side: Dock ): void {
		const { root, dockButtons } = this.el;
		for ( const each of DOCKS ) {
			root.classList.toggle( `accessus-hl--${ each }`, each === side );
			dockButtons[ each ].setAttribute(
				'aria-pressed',
				String( each === side )
			);
		}
		if ( this.isOpen ) {
			this.makeRoom( true );
		}
	}

	/**
	 * Make room for the panel on the page, or give it back: the root element
	 * gets data-accessus-hl-room (the docked side) and the panel's size as
	 * custom properties, which highlighter.scss turns into padding.
	 *
	 * @param open Whether the panel is open.
	 */
	private makeRoom( open: boolean ): void {
		const html = this.doc.documentElement;
		const { root } = this.el;
		if ( ! open ) {
			this.sizer?.disconnect();
			this.sizer = null;
			delete html.dataset.accessusHlRoom;
			html.style.removeProperty( '--accessus-hl-width' );
			html.style.removeProperty( '--accessus-hl-height' );
			return;
		}
		html.dataset.accessusHlRoom = this.currentDock();
		const size = () => {
			html.style.setProperty(
				'--accessus-hl-width',
				`${ root.offsetWidth }px`
			);
			html.style.setProperty(
				'--accessus-hl-height',
				`${ root.offsetHeight }px`
			);
		};
		size();
		const Observer = this.doc.defaultView?.ResizeObserver;
		if ( Observer && ! this.sizer ) {
			this.sizer = new Observer( size );
			this.sizer.observe( root );
		}
	}

	/**
	 * Show the page's latest results, if the panel is open. They're fetched
	 * again the next time it opens otherwise.
	 */
	async refresh(): Promise< void > {
		this.loaded = null;
		if ( ! this.isOpen ) {
			return;
		}
		this.loaded = this.load( 0 );
		await this.loaded;
		if ( this.isOpen ) {
			this.go( 0, false );
		}
	}

	/**
	 * Load the page's open issues, plus the one asked for if it isn't open.
	 *
	 * @param issueId Issue asked for, or 0.
	 */
	private async load( issueId: number ): Promise< void > {
		const { api, pageUrl } = this.deps;
		this.showStatus( __( 'Loading the issues on this page…', 'accessus' ) );
		try {
			const asked = issueId ? await api.issue( issueId ) : null;
			const urlId = asked?.url_id ?? ( await api.urlId( pageUrl ) );
			if ( ! urlId ) {
				this.deps.onCount?.( null );
				this.showStatus(
					__(
						'This page hasn’t been scanned yet. Scan it from the editor or from Accessus > Scan.',
						'accessus'
					)
				);
				return;
			}
			const { issues, total } = await api.issues( urlId );
			if (
				asked &&
				! issues.some( ( issue ) => issue.id === asked.id )
			) {
				issues.push( asked );
			}
			this.total = Math.max( total, issues.length );
			// The asked-for issue may not be open; the count is of open ones.
			this.deps.onCount?.( total );
			this.items = pageOrder(
				issues.map( ( issue ) => ( {
					issue,
					element: locate( this.doc, issue ),
				} ) )
			);
			if ( ! this.items.length ) {
				this.showStatus(
					__(
						'No open issues were found on this page in the last scan.',
						'accessus'
					)
				);
				return;
			}
			this.el.status.hidden = this.total <= MAX_ISSUES;
			this.el.status.textContent = this.el.status.hidden
				? ''
				: sprintf(
						/* translators: 1: issues shown, 2: open issues on the page. */
						__(
							'Showing the first %1$d of %2$d issues.',
							'accessus'
						),
						this.items.length,
						this.total
					);
			this.el.issue.hidden = false;
		} catch ( error ) {
			this.showStatus(
				error instanceof Error && error.message
					? error.message
					: __( 'The issues could not be loaded.', 'accessus' )
			);
		}
	}

	/**
	 * Show a message instead of an issue.
	 *
	 * @param message Text.
	 */
	private showStatus( message: string ): void {
		this.el.issue.hidden = true;
		this.el.status.hidden = false;
		this.el.status.textContent = message;
		this.say( message );
	}

	/**
	 * Show the previous or next issue.
	 *
	 * @param step -1 or 1.
	 */
	private step( step: number ): void {
		const at = this.index + step;
		if ( at >= 0 && at < this.items.length ) {
			this.go( at, false );
		}
	}

	/**
	 * Show one issue: outline its element and announce it.
	 *
	 * @param at    Index.
	 * @param focus Whether to move focus to the issue (on open).
	 */
	private go( at: number, focus: boolean ): void {
		const item = this.items[ at ];
		if ( ! item ) {
			return;
		}
		this.index = at;
		const { el } = this;
		// Scripts may add or replace elements after the panel loaded: look
		// again when the stored one isn't on the page.
		if ( ! item.element?.isConnected ) {
			item.element = locate( this.doc, item.issue );
		}
		const { issue, element } = item;
		const copy = copyFor( issue.rule_id );
		const position = sprintf(
			/* translators: 1: issue number, 2: number of issues. */
			__( 'Issue %1$d of %2$d', 'accessus' ),
			at + 1,
			this.items.length
		);
		el.counter.textContent = position;
		el.ruleTitle.textContent = copy.title;
		el.meta.textContent = [
			severityLabel( issue.severity ),
			typeLabel( issue.type ),
			'mobile' === issue.viewport
				? __( 'At mobile width only', 'accessus' )
				: '',
			'open' === issue.state ? reopenLabel( issue.reopen_reason ) : '',
			issue.fix_available ? __( 'Fix available', 'accessus' ) : '',
		]
			.filter( Boolean )
			.join( ' · ' );
		const hidden = element && hasNoSize( element );
		el.missing.hidden = Boolean( element && ! hidden );
		el.missing.textContent = hidden
			? __(
					'The element is on the page but takes up no space here (it may be hidden at this width).',
					'accessus'
				)
			: __(
					'Element not found on this page (it may be hidden, dynamic, or changed).',
					'accessus'
				);
		el.why.textContent = copy.why;
		el.fix.textContent = copy.fix;
		el.fixWordPress.textContent = copy.fixWordPress;
		el.fixWordPress.hidden = ! copy.fixWordPress;
		this.showFix( issue, element );
		// textContent: the snippet is the page's HTML, shown as code.
		el.code.textContent = issue.snippet;
		el.codeBox.hidden = true;
		el.showCode.setAttribute( 'aria-expanded', 'false' );
		this.showReported( this.reportedIds.has( issue.id ) );
		el.showCode.textContent = __( 'Show code', 'accessus' );
		// aria-disabled, not disabled, so a focused button keeps focus.
		el.previous.setAttribute( 'aria-disabled', String( at === 0 ) );
		el.next.setAttribute(
			'aria-disabled',
			String( at === this.items.length - 1 )
		);

		this.outline.show( element && ! hidden ? element : null );
		this.say( `${ position }: ${ copy.title }.` );
		if ( focus ) {
			el.ruleTitle.focus();
		}
	}

	/**
	 * Under "How to fix": an add-on's way to fix the issue from here (its
	 * first for the rule), or, without one, the note on Accessus Pro's.
	 *
	 * @param issue   The issue shown.
	 * @param element Its element on this page, or null.
	 */
	private showFix( issue: PageIssue, element: Element | null ): void {
		const box = this.el.fixBox;
		box.replaceChildren();
		const fix = highlighterFixes().find( ( f ) =>
			f.rules.includes( issue.rule_id )
		);
		let node: Node | null = null;
		if ( fix ) {
			node = safely( `the highlighter fix "${ fix.id }"`, () =>
				fix.render( {
					issue,
					element,
					doc: this.doc,
					say: ( message ) => this.say( message ),
				} )
			);
		} else if (
			this.deps.proFix &&
			PRO_FIXABLE_RULES.includes( issue.rule_id )
		) {
			node = proFixNote( this.doc, this.deps.proFix );
		}
		if ( node && typeof ( node as Node ).nodeType === 'number' ) {
			box.append( node );
		}
		box.hidden = ! box.firstChild;
	}

	/**
	 * Send the current issue as a false positive, with the note.
	 */
	private async reportFalsePositive(): Promise< void > {
		const item = this.items[ this.index ];
		const { el } = this;
		if ( ! item || 'true' === el.send.getAttribute( 'aria-disabled' ) ) {
			return;
		}
		el.send.setAttribute( 'aria-disabled', 'true' );
		try {
			await this.deps.api.reportFalsePositive(
				item.issue.id,
				el.note.value.trim()
			);
			this.reportedIds.add( item.issue.id );
			this.showReported( true );
			el.reported.focus();
			this.say( el.reported.textContent ?? '' );
		} catch ( error ) {
			this.say(
				error instanceof Error && error.message
					? error.message
					: __( 'The report could not be sent.', 'accessus' )
			);
		} finally {
			el.send.setAttribute( 'aria-disabled', 'false' );
		}
	}

	/**
	 * Show the report button, or that this issue was reported.
	 *
	 * @param done Whether the current issue was reported.
	 */
	private showReported( done: boolean ): void {
		const { el } = this;
		el.reportToggle.hidden = done;
		el.reportToggle.setAttribute( 'aria-expanded', 'false' );
		el.reportForm.hidden = true;
		el.note.value = '';
		el.reported.hidden = ! done;
		el.reported.tabIndex = -1;
		el.reported.textContent = done
			? __(
					'Reported as a false positive. Thank you: it goes into the weekly triage.',
					'accessus'
				)
			: '';
	}

	/**
	 * Announce a message.
	 *
	 * @param message Text.
	 */
	private say( message: string ): void {
		this.el.announce.textContent = '';
		this.el.announce.textContent = message;
	}
}
