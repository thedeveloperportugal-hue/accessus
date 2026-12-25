/**
 * Accessus > Scan > Page speed (Admin\SpeedScreen): a page's speed
 * score, its metrics, what to improve and what's already good, from a check
 * run in this tab (run.ts). Accessus checks the home page; add-ons add panels
 * after the result (`accessus.speed.panels`), such as other pages and their
 * history.
 *
 * Plain DOM with core admin classes, like the other screens. The button and
 * the status stay put while the result is redrawn, so focus isn't lost; the
 * steps and the outcome are announced through a polite live region.
 */

/**
 * WordPress dependencies
 */
import { __, sprintf } from '@wordpress/i18n';

/**
 * Internal dependencies
 */
import { isAbortError } from '../scanner/abort';
import { h } from '../shared/dom';
import { asNode, safely, speedPanels } from '../shared/slots';
import type { SpeedPanelContext } from '../shared/slots';
import type { SpeedApi } from './api';
import type { Audit, Check } from './constants';
import {
	METRICS,
	auditFix,
	auditGood,
	auditSummary,
	auditTitle,
	itemDetail,
	ratingText,
	size,
	verdict,
	when,
} from './labels';
import { checkPage } from './run';
import type { RunDeps, Step } from './run';
import { rating } from './score';

/** Element the screen is built in (Admin\SpeedScreen::render()). */
export const ROOT_ID = 'accessus-speed-app';

export interface SpeedDeps {
	api: SpeedApi;
	timeoutMs: number;
	/** Google's PageSpeed Insights. */
	pagespeedUrl: string;
	/** For tests: the check. */
	run?: ( url: string, deps: RunDeps ) => Promise< Check >;
}

/**
 * A URL as the server stores it, for comparing.
 *
 * @param url URL.
 * @return Normalized URL.
 */
export function sameUrl( url: string ): string {
	try {
		const parsed = new URL( url );
		parsed.hash = '';
		return parsed.href;
	} catch {
		return url;
	}
}

/** Order of the audits to improve. */
const WEIGHT: Record< string, number > = { fail: 0, warn: 1, info: 2, pass: 3 };

export class SpeedScreen {
	/** Resolves once the screen shows its data or its error. */
	public ready: Promise< void >;

	private readonly root: HTMLElement;

	private readonly doc: Document;

	private readonly deps: SpeedDeps;

	private home = '';

	private current = '';

	private checks = new Map< string, Check >();

	private listeners = new Set< () => void >();

	private running = false;

	private heading!: HTMLElement;

	private address!: HTMLElement;

	private button!: HTMLButtonElement;

	private external!: HTMLAnchorElement;

	private status!: HTMLElement;

	private error!: HTMLElement;

	private figures!: HTMLElement;

	private details!: HTMLElement;

	constructor( root: HTMLElement, deps: SpeedDeps ) {
		this.root = root;
		this.doc = root.ownerDocument;
		this.deps = deps;
		this.ready = this.load();
	}

	/**
	 * Load the latest checks and build the screen.
	 */
	private async load(): Promise< void > {
		const { doc, root, deps } = this;
		root.setAttribute( 'aria-busy', 'true' );
		root.replaceChildren( h( doc, 'p', {}, __( 'Loading…', 'accessus' ) ) );
		try {
			const overview = await deps.api.overview();
			this.home = overview.home;
			this.current = overview.home;
			for ( const check of overview.pages ) {
				this.checks.set( sameUrl( check.url ), check );
			}
			root.replaceChildren( this.build() );
			this.redraw();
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
								'The page speed results couldn’t be loaded: %s',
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
	 * The screen's parts that stay: the lead panel's heading, button and
	 * status, then the add-ons' panels, then the result's details.
	 *
	 * @return Element.
	 */
	private build(): HTMLElement {
		const { doc } = this;
		this.heading = h( doc, 'h2', { id: 'accessus-speed-page' } );
		this.address = h( doc, 'p', { class: 'accessus-speed-url' } );
		this.button = h( doc, 'button', {
			type: 'button',
			class: 'button button-primary',
		} );
		this.button.addEventListener( 'click', () => {
			// aria-disabled, not disabled, while it runs: a disabled button
			// loses focus, and keyboard users their place.
			if ( ! this.running ) {
				this.check( this.current ).catch( () => undefined );
			}
		} );
		this.external = h(
			doc,
			'a',
			{
				class: 'accessus-speed-external',
				target: '_blank',
				rel: 'noopener noreferrer',
			},
			__( 'Open in PageSpeed Insights', 'accessus' ),
			h(
				doc,
				'span',
				{ class: 'screen-reader-text' },
				__( '(opens in a new tab)', 'accessus' )
			)
		);
		this.status = h( doc, 'p', {
			class: 'accessus-speed-status',
			role: 'status',
		} );
		this.error = h( doc, 'div', { class: 'accessus-speed-error' } );
		this.figures = h( doc, 'div', { class: 'accessus-speed-figures' } );
		this.details = h( doc, 'div', { class: 'accessus-speed-details' } );

		const lead = h(
			doc,
			'section',
			{
				class: 'accessus-speed-lead accessus-panel',
				'aria-labelledby': 'accessus-speed-page',
			},
			h(
				doc,
				'div',
				{ class: 'accessus-speed-head' },
				this.heading,
				this.address
			),
			this.figures,
			h(
				doc,
				'div',
				{ class: 'accessus-speed-actions' },
				this.button,
				this.external
			),
			this.status,
			this.error
		);
		return h(
			doc,
			'div',
			{ class: 'accessus-speed' },
			lead,
			...this.panels(),
			this.details
		);
	}

	/**
	 * What add-ons' panels may use.
	 *
	 * @return Context.
	 */
	private context(): SpeedPanelContext {
		return {
			home: this.home,
			current: () => this.current,
			latest: () =>
				[ ...this.checks.values() ].sort( ( a, b ) => b.id - a.id ),
			check: ( url ) => this.check( url ),
			show: ( url ) => {
				this.current = url;
				this.redraw();
				this.notify();
			},
			subscribe: ( listener ) => {
				this.listeners.add( listener );
				return () => this.listeners.delete( listener );
			},
		};
	}

	/**
	 * Tell the panels something changed.
	 */
	private notify(): void {
		for ( const listener of [ ...this.listeners ] ) {
			safely( 'a page speed panel', listener );
		}
	}

	/**
	 * The add-ons' panels: each with its heading at once, and its content as
	 * soon as it's ready.
	 *
	 * @return Sections.
	 */
	private panels(): HTMLElement[] {
		const { doc } = this;
		const context = this.context();
		return speedPanels().map( ( panel ) => {
			const body = h( doc, 'div', {
				class: 'accessus-speed-panel-body',
			} );
			const fill = ( value: Node | string | null | undefined ) => {
				const node = asNode( doc, value );
				body.replaceChildren( ...( node ? [ node ] : [] ) );
			};
			const what = `the page speed panel "${ panel.id }"`;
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
			const id = `accessus-speed-panel-${ panel.id }`;
			return h(
				doc,
				'section',
				{
					class: 'accessus-speed-section accessus-card',
					'aria-labelledby': id,
				},
				h( doc, 'h2', { id }, panel.title ),
				body
			);
		} );
	}

	/**
	 * Check a page and show its result.
	 *
	 * @param url The page.
	 */
	public async check( url: string ): Promise< void > {
		if ( this.running ) {
			throw new Error( __( 'A check is already running.', 'accessus' ) );
		}
		this.running = true;
		this.current = url;
		this.error.replaceChildren();
		this.redraw();
		this.notify();
		const steps: Record< Step, string > = {
			loading: __( 'Loading the page…', 'accessus' ),
			measuring: __( 'Measuring the page as it loads…', 'accessus' ),
			caching: __(
				'Checking how long browsers may keep its files…',
				'accessus'
			),
			saving: __( 'Saving the result…', 'accessus' ),
		};
		try {
			const check = await ( this.deps.run ?? checkPage )( url, {
				api: this.deps.api,
				doc: this.doc,
				timeoutMs: this.deps.timeoutMs,
				onStep: ( step ) => {
					this.status.textContent = steps[ step ];
				},
			} );
			this.checks.set( sameUrl( check.url ), check );
			this.current = check.url;
			this.status.textContent = sprintf(
				/* translators: 1: score from 0 to 100, 2: verdict, e.g. Fast. */
				__( 'Checked. Speed score %1$s out of 100: %2$s.', 'accessus' ),
				String( check.score ),
				verdict( rating( 'score', check.score ) ?? 'poor' )
			);
		} catch ( error ) {
			this.status.textContent = '';
			if ( ! isAbortError( error ) ) {
				this.error.replaceChildren(
					h(
						this.doc,
						'div',
						{ class: 'notice notice-error inline', role: 'alert' },
						h(
							this.doc,
							'p',
							{},
							sprintf(
								/* translators: %s: error message. */
								__(
									'The page couldn’t be checked: %s',
									'accessus'
								),
								error instanceof Error
									? error.message
									: String( error )
							)
						)
					)
				);
			}
			throw error;
		} finally {
			this.running = false;
			this.redraw();
			this.notify();
		}
	}

	/**
	 * Redraw the current page's result.
	 */
	private redraw(): void {
		const { doc } = this;
		const check = this.checks.get( sameUrl( this.current ) ) ?? null;
		const isHome = sameUrl( this.current ) === sameUrl( this.home );
		this.heading.textContent = isHome
			? __( 'Home page', 'accessus' )
			: this.label( this.current );
		this.address.replaceChildren(
			this.current,
			...( check?.measured_at
				? [
						' · ',
						sprintf(
							/* translators: %s: date and time. */
							__( 'Checked %s', 'accessus' ),
							when( check.measured_at )
						),
					]
				: [] )
		);
		if ( this.running ) {
			this.button.setAttribute( 'aria-disabled', 'true' );
		} else {
			this.button.removeAttribute( 'aria-disabled' );
		}
		let label: string = __( 'Check speed', 'accessus' );
		if ( this.running ) {
			label = __( 'Checking…', 'accessus' );
		} else if ( check ) {
			label = __( 'Check again', 'accessus' );
		}
		this.button.textContent = label;
		this.external.href = `${ this.deps.pagespeedUrl }?url=${ encodeURIComponent( this.current ) }`;

		if ( ! check ) {
			this.figures.replaceChildren(
				h(
					doc,
					'p',
					{ class: 'accessus-speed-empty' },
					__(
						'This page hasn’t been checked yet. The check takes a few seconds: keep this tab in front while it runs.',
						'accessus'
					)
				)
			);
			this.details.replaceChildren();
			return;
		}
		this.figures.replaceChildren(
			this.score( check ),
			this.metrics( check )
		);
		this.details.replaceChildren(
			...this.audits( check ),
			this.notes( check )
		);
	}

	/**
	 * A page's label: its path.
	 *
	 * @param url URL.
	 * @return Text.
	 */
	private label( url: string ): string {
		try {
			const parsed = new URL( url );
			return decodeURI( parsed.pathname + parsed.search );
		} catch {
			return url;
		}
	}

	/**
	 * The score, large, with its verdict.
	 *
	 * @param check Check.
	 * @return Element.
	 */
	private score( check: Check ): HTMLElement {
		const { doc } = this;
		const level = rating( 'score', check.score ) ?? 'poor';
		return h(
			doc,
			'div',
			{ class: `accessus-speed-score accessus-speed-score--${ level }` },
			h(
				doc,
				'p',
				{ class: 'accessus-speed-score-label' },
				__( 'Speed score', 'accessus' )
			),
			h(
				doc,
				'p',
				{ class: 'accessus-speed-score-value' },
				h(
					doc,
					'span',
					{ class: 'accessus-speed-score-number' },
					String( check.score )
				),
				h(
					doc,
					'span',
					{ class: 'accessus-speed-score-of' },
					__( '/100', 'accessus' )
				),
				h(
					doc,
					'span',
					{ class: 'screen-reader-text' },
					__( 'out of 100', 'accessus' )
				)
			),
			h(
				doc,
				'p',
				{ class: 'accessus-speed-verdict' },
				verdict( level )
			),
			h(
				doc,
				'span',
				{ class: 'accessus-speed-meter', 'aria-hidden': 'true' },
				h( doc, 'span', {
					style: `inline-size: ${ Math.min( 100, Math.max( 0, check.score ) ) }%`,
				} )
			)
		);
	}

	/**
	 * The metrics.
	 *
	 * @param check Check.
	 * @return Element.
	 */
	private metrics( check: Check ): HTMLElement {
		const { doc } = this;
		return h(
			doc,
			'dl',
			{ class: 'accessus-speed-metrics' },
			...METRICS.map( ( metric ) => {
				const value = check.metrics[ metric.key ];
				const level = rating( metric.key, value ?? null );
				return h(
					doc,
					'div',
					{
						class: `accessus-speed-metric${ level ? ` accessus-speed-metric--${ level }` : '' }`,
					},
					h( doc, 'dt', {}, metric.label() ),
					h(
						doc,
						'dd',
						{},
						h(
							doc,
							'span',
							{ class: 'accessus-speed-metric-value' },
							value === null || value === undefined
								? __( 'Not measured', 'accessus' )
								: metric.format( value )
						),
						...( level
							? [
									h(
										doc,
										'span',
										{ class: 'accessus-speed-rating' },
										ratingText( level )
									),
								]
							: [] ),
						h(
							doc,
							'span',
							{ class: 'accessus-speed-help' },
							metric.help()
						)
					)
				);
			} )
		);
	}

	/**
	 * What to improve, then what's already good.
	 *
	 * @param check Check.
	 * @return Sections.
	 */
	private audits( check: Check ): HTMLElement[] {
		const { doc } = this;
		const todo = check.audits
			.filter(
				( a ) =>
					a.status === 'fail' ||
					a.status === 'warn' ||
					( a.status === 'info' && a.items.length > 0 )
			)
			.sort(
				( a, b ) =>
					WEIGHT[ a.status ] - WEIGHT[ b.status ] ||
					b.savings_bytes - a.savings_bytes
			);
		const good = check.audits.filter( ( a ) => a.status === 'pass' );

		const sections: HTMLElement[] = [
			h(
				doc,
				'section',
				{
					class: 'accessus-speed-section accessus-card',
					'aria-labelledby': 'accessus-speed-todo',
				},
				h(
					doc,
					'h2',
					{ id: 'accessus-speed-todo' },
					__( 'What to improve', 'accessus' )
				),
				todo.length
					? h(
							doc,
							'ul',
							{ class: 'accessus-speed-audits' },
							...todo.map( ( a ) =>
								h( doc, 'li', {}, this.audit( a ) )
							)
						)
					: h(
							doc,
							'p',
							{},
							__( 'Nothing to improve was found.', 'accessus' )
						)
			),
		];
		if ( good.length ) {
			sections.push(
				h(
					doc,
					'section',
					{
						class: 'accessus-speed-section accessus-card',
						'aria-labelledby': 'accessus-speed-good',
					},
					h(
						doc,
						'h2',
						{ id: 'accessus-speed-good' },
						__( 'What’s already good', 'accessus' )
					),
					h(
						doc,
						'ul',
						{ class: 'accessus-speed-passed' },
						...good.map( ( a ) => {
							const summary =
								a.id === 'third-party' ? '' : auditSummary( a );
							return h(
								doc,
								'li',
								{},
								h( doc, 'strong', {}, auditGood( a.id ) ),
								...( summary ? [ ' ', summary ] : [] )
							);
						} )
					)
				)
			);
		}
		return sections;
	}

	/**
	 * An audit to improve, folded: what it found, then what to do and the files.
	 *
	 * @param a Audit.
	 * @return Element.
	 */
	private audit( a: Audit ): HTMLElement {
		const { doc } = this;
		const tag = {
			fail: __( 'Fix first', 'accessus' ),
			warn: __( 'Worth improving', 'accessus' ),
			info: __( 'For information', 'accessus' ),
			pass: '',
		}[ a.status ];
		const summary = auditSummary( a );
		const rows = a.items.filter( ( i ) => i.url || i.label );
		return h(
			doc,
			'details',
			{
				class: `accessus-speed-audit accessus-speed-audit--${ a.status }`,
			},
			h(
				doc,
				'summary',
				{},
				h( doc, 'span', { class: 'accessus-speed-tag' }, tag ),
				h(
					doc,
					'span',
					{ class: 'accessus-speed-audit-title' },
					auditTitle( a.id )
				),
				...( summary
					? [
							h(
								doc,
								'span',
								{ class: 'accessus-speed-audit-summary' },
								summary
							),
						]
					: [] )
			),
			h( doc, 'p', {}, auditFix( a.id ) ),
			...( rows.length
				? [
						h(
							doc,
							'table',
							{ class: 'widefat striped accessus-speed-files' },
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
										a.id === 'third-party'
											? __( 'Site', 'accessus' )
											: __( 'File', 'accessus' )
									),
									h(
										doc,
										'th',
										{ scope: 'col' },
										a.savings_bytes > 0
											? __( 'Could save', 'accessus' )
											: __( 'Size', 'accessus' )
									),
									h(
										doc,
										'th',
										{ scope: 'col' },
										__( 'Details', 'accessus' )
									)
								)
							),
							h(
								doc,
								'tbody',
								{},
								...rows.map( ( row ) =>
									h(
										doc,
										'tr',
										{},
										h(
											doc,
											'td',
											{ class: 'accessus-speed-file' },
											row.url || row.label
										),
										h(
											doc,
											'td',
											{},
											row.bytes > 0
												? size( row.bytes )
												: '—'
										),
										h(
											doc,
											'td',
											{},
											itemDetail( a.id, row.detail )
										)
									)
								)
							)
						),
					]
				: [] )
		);
	}

	/**
	 * What the numbers are, and what they leave out.
	 *
	 * @param check Check.
	 * @return Section.
	 */
	private notes( check: Check ): HTMLElement {
		const { doc } = this;
		const m = check.metrics;
		const notes: string[] = [
			__(
				'Measured in this browser at 1280 pixels wide, on your own connection, with nothing slowed down. Visitors on phones and slow connections wait longer, so use these numbers to compare pages and to see whether a change made a page faster.',
				'accessus'
			),
		];
		if ( ( m.cached ?? 0 ) > 0 ) {
			notes.push(
				sprintf(
					/* translators: %s: number of files. */
					__(
						'%s of the site’s files came from this browser’s cache, so a first visit may take longer than measured. The page size counts them as a first-time visitor downloads them.',
						'accessus'
					),
					String( m.cached )
				)
			);
		}
		if ( ( m.blocked ?? 0 ) > 0 ) {
			notes.push(
				sprintf(
					/* translators: %s: number of sites. */
					__(
						'Scripts from %s other sites didn’t run during the check, as in the scans, so that they can’t act as you. Visitors load them, so the page is slower for them.',
						'accessus'
					),
					String( m.blocked )
				)
			);
		}
		if ( ( m.unsized ?? 0 ) > 0 ) {
			notes.push(
				sprintf(
					/* translators: %s: number of files. */
					__(
						'Other sites don’t say how large %s of their files are, so the page size leaves them out.',
						'accessus'
					),
					String( m.unsized )
				)
			);
		}
		if ( m.lcp === null || m.cls === null || m.tbt === null ) {
			notes.push(
				__(
					'This browser doesn’t measure everything. For every measure, check in Chrome or Edge.',
					'accessus'
				)
			);
		}
		notes.push(
			__(
				'The speed score follows the method of Google’s Lighthouse, but it isn’t Lighthouse’s score. Page speed isn’t part of WCAG or the European Accessibility Act, so it doesn’t change the accessibility results or the statement. PageSpeed Insights gives Google’s own report; it sends the page’s address to Google.',
				'accessus'
			)
		);
		return h(
			doc,
			'section',
			{
				class: 'accessus-speed-section accessus-card accessus-speed-notes',
				'aria-labelledby': 'accessus-speed-about',
			},
			h(
				doc,
				'h2',
				{ id: 'accessus-speed-about' },
				__( 'About these numbers', 'accessus' )
			),
			h(
				doc,
				'ul',
				{ class: 'ul-disc' },
				...notes.map( ( note ) => h( doc, 'li', {}, note ) )
			)
		);
	}
}

/**
 * Start the screen in its element.
 *
 * @param doc  Document.
 * @param deps Dependencies.
 * @return The screen, or null without its element.
 */
export function initSpeed(
	doc: Document,
	deps: SpeedDeps
): SpeedScreen | null {
	const root = doc.getElementById( ROOT_ID );
	return root ? new SpeedScreen( root, deps ) : null;
}
