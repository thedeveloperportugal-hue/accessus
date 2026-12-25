/**
 * Accessus > Scan site (Admin\ScanScreen, M1-14): the pages that will be
 * scanned, starting an incremental or full scan, progress with rate and time
 * left, pause, resume and cancel, the pages that could not be scanned with
 * their reasons and a retry, and a summary at the end.
 *
 * The queue runner (M1-13) does the scanning in this tab. Opening the screen
 * while a scan is running joins it, so closing the tab and coming back
 * carries on where it stopped.
 *
 * The screen is built once and parts are shown or hidden, so focus stays put
 * while progress updates. Progress is announced through a polite live region
 * at most every 10%, and on every change of state.
 */

/**
 * WordPress dependencies
 */
import { __, _n, sprintf } from '@wordpress/i18n';

/**
 * Internal dependencies
 */
import { h } from '../shared/dom';
import { openPopup, popupSurface } from './api';
import type { InventoryStatus, restQueueApi } from './api';
import {
	RESCAN_AFTER_DAYS,
	etaText,
	excludedText,
	finished,
	modesText,
	number,
	percent,
	progressText,
	rateText,
	reason,
	staleText,
	summaryText,
} from './labels';
import { QueueRunner } from './runner';
import type { RunStats, RunnerOptions } from './runner';
import type { Surface } from './page';

/** Element the screen is built in (Admin\ScanScreen::render()). */
export const ROOT_ID = 'accessus-scan-app';

export interface ScreenDeps {
	api: ReturnType< typeof restQueueApi >;
	surface: Surface;
	runner: Partial< RunnerOptions >;
	engineUrl: string;
	timeoutMs: number;
	throttleMs: number;
	/** Hosts scans blocked scripts from, for those who can allow them. */
	blockedHosts?: number;
	settingsUrl?: string;
	/** Opens the scan window; must be called in a click handler. */
	openWindow?: () => Window | null;
}

/**
 * Whether an element is hidden, itself or through an ancestor.
 *
 * @param element Element.
 * @return Hidden.
 */
const isHidden = ( element: Element ) => null !== element.closest( '[hidden]' );

/**
 * Whether a run in this state is still going.
 *
 * @param state Run state.
 * @return Running or paused.
 */
const isActive = ( state: string ) => state === 'running' || state === 'paused';

export class ScanScreen {
	/** Resolves once the screen shows the inventory and the latest run. */
	readonly ready: Promise< void >;

	private readonly doc: Document;
	private readonly deps: ScreenDeps;
	private readonly title: string;
	private readonly el: ReturnType< ScanScreen[ 'build' ] >;
	private run: RunStats | null = null;
	private runner: QueueRunner | null = null;
	private busy = false;
	private lastTenth = -1;
	private lastState = '';
	private failuresKey = '';

	constructor( root: HTMLElement, deps: ScreenDeps ) {
		this.doc = root.ownerDocument;
		this.deps = deps;
		this.title = this.doc.title;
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
		const doc = this.doc;
		const button = ( label: string, primary = false ) =>
			h(
				doc,
				'button',
				{
					type: 'button',
					class: primary ? 'button button-primary' : 'button',
				},
				label
			);

		const pagesText = h(
			doc,
			'p',
			{},
			__( 'Loading the list of pages…', 'accessus' )
		);
		const excludedLine = h( doc, 'p', { hidden: true } );
		const rebuild = button( __( 'Update the page list', 'accessus' ) );
		const pages = h(
			doc,
			'section',
			{ 'aria-labelledby': 'accessus-scan-pages-title' },
			h(
				doc,
				'h2',
				{ id: 'accessus-scan-pages-title' },
				__( 'Pages', 'accessus' )
			),
			pagesText,
			excludedLine,
			h( doc, 'p', {}, rebuild )
		);

		const incremental = button(
			__( 'Scan changed pages', 'accessus' ),
			true
		);
		const full = button( __( 'Rescan everything', 'accessus' ) );
		const lastTitle = h(
			doc,
			'h3',
			{ id: 'accessus-scan-last-title', tabindex: '-1' },
			__( 'Last scan', 'accessus' )
		);
		const lastText = h( doc, 'p', {} );
		const lastDate = h( doc, 'p', { class: 'description' } );
		const last = h(
			doc,
			'div',
			{ class: 'accessus-scan-last', hidden: true },
			lastTitle,
			lastText,
			lastDate
		);
		const staleLine = h( doc, 'p', {
			id: 'accessus-scan-stale',
			hidden: true,
		} );
		const modes = h(
			doc,
			'p',
			{ class: 'description', id: 'accessus-scan-modes' },
			modesText( RESCAN_AFTER_DAYS )
		);
		const idle = h(
			doc,
			'div',
			{},
			last,
			staleLine,
			modes,
			h( doc, 'p', { class: 'accessus-scan-actions' }, incremental, full )
		);
		incremental.setAttribute(
			'aria-describedby',
			'accessus-scan-stale accessus-scan-modes'
		);
		full.setAttribute( 'aria-describedby', 'accessus-scan-modes' );

		const visible = h(
			doc,
			'div',
			{ class: 'notice notice-warning inline', hidden: true },
			h(
				doc,
				'p',
				{},
				__(
					'Keep this tab open and visible while the scan runs. Pages are scanned in this tab, and browsers slow down tabs in the background.',
					'accessus'
				)
			)
		);
		const bar = h( doc, 'progress', {
			id: 'accessus-scan-progress',
			max: '1',
			value: '0',
			'aria-labelledby': 'accessus-scan-progress-label',
			'aria-describedby': 'accessus-scan-progress-text',
		} );
		const barText = h( doc, 'p', { id: 'accessus-scan-progress-text' } );
		const facts = h( doc, 'ul', { class: 'accessus-scan-facts' } );
		const pause = button( __( 'Pause', 'accessus' ) );
		const resume = button( __( 'Resume', 'accessus' ), true );
		const cancel = button( __( 'Cancel scan', 'accessus' ) );
		const progress = h(
			doc,
			'div',
			{ hidden: true },
			h(
				doc,
				'p',
				{ id: 'accessus-scan-progress-label' },
				h( doc, 'strong', {}, __( 'Scan progress', 'accessus' ) )
			),
			bar,
			barText,
			facts,
			h(
				doc,
				'p',
				{ class: 'accessus-scan-actions' },
				pause,
				resume,
				cancel
			)
		);

		const error = h(
			doc,
			'div',
			{ class: 'notice notice-error inline', hidden: true },
			h( doc, 'p', {} )
		);
		const announce = h( doc, 'p', {
			class: 'screen-reader-text',
			role: 'status',
			'aria-live': 'polite',
			'aria-atomic': 'true',
		} );
		const scan = h(
			doc,
			'section',
			{
				'aria-labelledby': 'accessus-scan-run-title',
				// The screen's lead (ui.scss).
				class: 'accessus-panel',
			},
			h(
				doc,
				'h2',
				{ id: 'accessus-scan-run-title' },
				__( 'Scan', 'accessus' )
			),
			error,
			visible,
			progress,
			idle
		);

		const failuresBody = h( doc, 'div', {} );
		const failures = h(
			doc,
			'section',
			{ 'aria-labelledby': 'accessus-scan-failed-title', hidden: true },
			h(
				doc,
				'h2',
				{ id: 'accessus-scan-failed-title' },
				__( 'Pages that could not be scanned', 'accessus' )
			),
			failuresBody
		);

		const root = h(
			doc,
			'div',
			{ class: 'accessus-scan' },
			announce,
			pages,
			scan,
			failures
		);
		const blocked = this.deps.blockedHosts ?? 0;
		if ( blocked > 0 && this.deps.settingsUrl ) {
			root.append(
				h(
					doc,
					'p',
					{ class: 'accessus-scan-blocked-hosts' },
					sprintf(
						/* translators: %d: number of hosts. */
						_n(
							'Scans blocked scripts from %d host, so pages that need them may look different.',
							'Scans blocked scripts from %d hosts, so pages that need them may look different.',
							blocked,
							'accessus'
						),
						blocked
					),
					' ',
					h(
						doc,
						'a',
						{ href: this.deps.settingsUrl },
						__( 'Review them in Settings', 'accessus' )
					)
				)
			);
		}
		return {
			root,
			announce,
			pagesText,
			excludedLine,
			rebuild,
			incremental,
			full,
			staleLine,
			modes,
			idle,
			last,
			lastTitle,
			lastText,
			lastDate,
			visible,
			progress,
			bar,
			barText,
			facts,
			pause,
			resume,
			cancel,
			error,
			failures,
			failuresBody,
		};
	}

	/**
	 * Wire up the buttons and the tab's visibility.
	 */
	private bind(): void {
		const { el } = this;
		el.incremental.addEventListener( 'click', () =>
			this.start( 'incremental' )
		);
		el.full.addEventListener( 'click', () => this.start( 'full' ) );
		el.rebuild.addEventListener( 'click', () =>
			this.action( () => this.buildInventory( true ) )
		);
		el.pause.addEventListener( 'click', () =>
			this.control( 'pause', el.resume )
		);
		el.resume.addEventListener( 'click', () =>
			this.control( 'resume', el.pause )
		);
		el.cancel.addEventListener( 'click', () =>
			this.control( 'cancel', el.incremental )
		);
		this.doc.addEventListener( 'visibilitychange', () => this.showTitle() );
	}

	/**
	 * Show the inventory and the latest run, joining it when it's running.
	 */
	private async load(): Promise< void > {
		try {
			const [ inventory, latest ] = await Promise.all( [
				this.deps.api.inventory(),
				this.deps.api.latest(),
			] );
			this.showInventory( inventory );
			if ( latest ) {
				this.lastState = latest.state;
				this.lastTenth = Math.floor( percent( latest ) / 10 );
				this.show( latest, false );
				void this.work( latest );
			} else {
				this.render();
			}
		} catch ( error ) {
			this.fail( error );
		}
	}

	/**
	 * Run an action with the buttons disabled, showing any error.
	 *
	 * @param action Action.
	 */
	private async action( action: () => Promise< void > ): Promise< void > {
		if ( this.busy ) {
			return;
		}
		this.busy = true;
		this.el.error.hidden = true;
		this.render();
		try {
			await action();
		} catch ( error ) {
			this.fail( error );
		} finally {
			this.busy = false;
			this.render();
		}
	}

	/**
	 * Start a scan, listing the site's pages first if that was never done.
	 *
	 * @param mode 'incremental' or 'full'.
	 */
	private start( mode: string ): Promise< void > {
		return this.action( async () => {
			const inventory = await this.deps.api.inventory();
			if ( ! inventory.build?.done ) {
				await this.buildInventory( false );
			}
			const stats = await this.deps.api.start(
				mode,
				this.deps.throttleMs
			);
			this.say(
				stats.total
					? sprintf(
							/* translators: %s: number of pages. */
							_n(
								'Scan started: %s page to scan.',
								'Scan started: %s pages to scan.',
								stats.total,
								'accessus'
							),
							number( stats.total )
						)
					: summaryText( stats )
			);
			this.lastState = stats.state;
			this.lastTenth = 0;
			this.show( stats, false );
			this.after( stats.state === 'running' ? this.el.pause : null );
			void this.work( stats );
		} );
	}

	/**
	 * Pause, resume or cancel.
	 *
	 * @param verb  Action.
	 * @param focus Where focus goes afterwards.
	 */
	private control(
		verb: 'pause' | 'resume' | 'cancel',
		focus: HTMLElement
	): Promise< void > {
		const run = this.run;
		if ( ! run ) {
			return Promise.resolve();
		}
		return this.action( async () => {
			// A paused run hands out no more pages, so the workers finish the
			// pages they have and stop: nothing is left leased for Resume.
			if ( verb === 'cancel' ) {
				this.runner?.stop();
			}
			const stats = await this.deps.api.control( run.id, verb );
			this.show( stats );
			this.after( focus );
			if ( verb === 'resume' ) {
				void this.work( stats );
			}
		} );
	}

	/**
	 * Queue a group of failed pages again and scan them.
	 *
	 * @param code  Reason to retry.
	 * @param popup Scan window, for pages that refuse frames.
	 */
	private retry( code: string, popup: Window | null = null ): void {
		const run = this.run;
		if ( ! run ) {
			return;
		}
		void this.action( async () => {
			await this.runner?.drain();
			const stats = await this.deps.api.retry( run.id, [ code ] );
			this.say( __( 'Scanning those pages again.', 'accessus' ) );
			this.lastState = stats.state;
			this.show( stats, false );
			this.after( null );
			if ( popup ) {
				void this.work(
					stats,
					popupSurface(
						popup,
						this.deps.engineUrl,
						this.deps.timeoutMs
					),
					{ ...this.deps.runner, concurrency: 1 }
				).finally( () => popup.close() );
			} else {
				void this.work( stats );
			}
		} );
	}

	/**
	 * Build the URL inventory, step by step.
	 *
	 * @param restart Start over rather than continue.
	 */
	private async buildInventory( restart: boolean ): Promise< void > {
		this.el.pagesText.textContent = __(
			'Listing the site’s pages…',
			'accessus'
		);
		this.say( __( 'Listing the site’s pages.', 'accessus' ) );
		let status = await this.deps.api.buildInventory( restart );
		for ( let step = 1; ! status.build?.done && step < 10_000; step++ ) {
			this.el.pagesText.textContent = sprintf(
				/* translators: %s: number of pages. */
				__( 'Listing the site’s pages: %s found so far…', 'accessus' ),
				number( status.build?.listed ?? 0 )
			);
			status = await this.deps.api.buildInventory( false );
		}
		this.showInventory( status );
		this.say(
			sprintf(
				/* translators: %s: number of pages. */
				_n(
					'Page list updated: %s page can be scanned.',
					'Page list updated: %s pages can be scanned.',
					status.counts.active,
					'accessus'
				),
				number( status.counts.active )
			)
		);
	}

	/**
	 * Run the queue in this tab while the run is running.
	 *
	 * @param stats   Run.
	 * @param surface Where pages load.
	 * @param options Runner options.
	 */
	private async work(
		stats: RunStats,
		surface = this.deps.surface,
		options = this.deps.runner
	): Promise< void > {
		if ( stats.state !== 'running' || this.runner?.running ) {
			return;
		}
		const runner = new QueueRunner( this.deps.api, surface, options, {
			onProgress: ( progress ) => this.show( progress ),
		} );
		this.runner = runner;
		try {
			await runner.start( stats.id );
			const latest = await this.deps.api.get( stats.id );
			// Another runner (the scan window's) may have taken over meanwhile.
			if ( this.runner === runner ) {
				this.show( latest );
			}
		} catch ( error ) {
			this.fail( error );
		}
	}

	/**
	 * Show a run, announcing what changed.
	 *
	 * @param stats    Run.
	 * @param announce Whether to announce changes (false when the caller does).
	 */
	private show( stats: RunStats, announce = true ): void {
		this.run = stats;
		if ( announce ) {
			const tenth = Math.floor( percent( stats ) / 10 );
			if ( stats.state !== this.lastState ) {
				this.say( this.stateText( stats ) );
				this.lastTenth = tenth;
			} else if (
				stats.state === 'running' &&
				tenth !== this.lastTenth
			) {
				this.say( progressText( stats ) );
				this.lastTenth = tenth;
			}
		}
		const ended = isActive( this.lastState ) && ! isActive( stats.state );
		this.lastState = stats.state;
		this.render();
		if ( ended ) {
			void this.refreshPages();
		}
	}

	/**
	 * Show the inventory again, e.g. how many pages still need scanning after
	 * a run.
	 */
	private async refreshPages(): Promise< void > {
		try {
			this.showInventory( await this.deps.api.inventory() );
		} catch ( error ) {
			this.fail( error );
		}
	}

	/**
	 * What to announce when a run changes state.
	 *
	 * @param stats Run.
	 * @return Text.
	 */
	private stateText( stats: RunStats ): string {
		switch ( stats.state ) {
			case 'paused':
				return __( 'Scan paused.', 'accessus' );
			case 'running':
				return __( 'Scan resumed.', 'accessus' );
			case 'cancelled':
				return __( 'Scan cancelled.', 'accessus' );
			default:
				return progressText( stats );
		}
	}

	/**
	 * Update every part of the screen from the current state.
	 */
	private render(): void {
		const { el, run } = this;
		const state = run?.state ?? 'none';
		const active = isActive( state );
		const focused = this.focusInside();

		el.idle.hidden = active;
		el.progress.hidden = ! active;
		el.visible.hidden = state !== 'running';
		el.pause.hidden = state !== 'running';
		el.resume.hidden = state !== 'paused';
		for ( const button of [
			el.incremental,
			el.full,
			el.rebuild,
			el.pause,
			el.resume,
			el.cancel,
		] ) {
			// aria-disabled rather than disabled, so a focused button keeps focus.
			button.setAttribute( 'aria-disabled', String( this.busy ) );
		}

		if ( run && active ) {
			el.bar.max = Math.max( 1, run.total );
			el.bar.value = finished( run );
			el.barText.textContent = progressText( run );
			el.facts.replaceChildren(
				...[ rateText( run ), etaText( run ) ]
					.filter( Boolean )
					.map( ( text ) => h( this.doc, 'li', {}, text ) )
			);
		}

		el.last.hidden = ! run || active;
		if ( run && ! active ) {
			el.lastText.textContent = progressText( run );
			el.lastDate.textContent = this.dateText( run );
			el.lastDate.hidden = '' === el.lastDate.textContent;
		}

		this.renderFailures( run );
		this.showTitle();

		// The focused control went away (e.g. Pause when the scan finished):
		// move focus to where the user can carry on.
		if ( focused && ( ! focused.isConnected || isHidden( focused ) ) ) {
			this.after( null );
		}
	}

	/**
	 * The pages that could not be scanned, grouped by reason, each group with
	 * what can be done, then the latest of them. Rebuilt only when they change.
	 *
	 * @param run Run.
	 */
	private renderFailures( run: RunStats | null ): void {
		const { el, doc } = this;
		const counts = run?.error_counts ?? {};
		const key = JSON.stringify( [
			run?.id,
			run?.state,
			this.busy,
			counts,
			run?.errors,
		] );
		if ( key === this.failuresKey ) {
			return;
		}
		this.failuresKey = key;
		el.failures.hidden = ! run || ! run.failed;
		if ( ! run || ! run.failed ) {
			el.failuresBody.replaceChildren();
			return;
		}

		const groups = h( doc, 'ul', { class: 'accessus-scan-reasons' } );
		const codes = Object.keys( counts ).length
			? Object.keys( counts )
			: [ ...new Set( run.errors.map( ( e ) => e.error ) ) ];
		for ( const code of codes ) {
			const info = reason( code );
			const count =
				counts[ code ] ??
				run.errors.filter( ( e ) => e.error === code ).length;
			const item = h(
				doc,
				'li',
				{},
				h(
					doc,
					'h3',
					{},
					sprintf(
						/* translators: 1: reason, 2: number of pages. */
						_n(
							'%1$s: %2$s page',
							'%1$s: %2$s pages',
							count,
							'accessus'
						),
						info.title,
						number( count )
					)
				),
				h( doc, 'p', {}, info.help )
			);
			const action = this.reasonAction( code, info.action, run );
			if ( action ) {
				item.append( h( doc, 'p', {}, action ) );
			}
			groups.append( item );
		}

		const table = h(
			doc,
			'table',
			{ class: 'widefat striped accessus-scan-failed' },
			h(
				doc,
				'caption',
				{},
				run.errors.length < run.failed
					? sprintf(
							/* translators: 1: pages listed, 2: all pages that could not be scanned. */
							__(
								'The latest %1$s of %2$s pages that could not be scanned',
								'accessus'
							),
							number( run.errors.length ),
							number( run.failed )
						)
					: __( 'Each page that could not be scanned', 'accessus' )
			),
			h(
				doc,
				'thead',
				{},
				h(
					doc,
					'tr',
					{},
					h( doc, 'th', { scope: 'col' }, __( 'Page', 'accessus' ) ),
					h( doc, 'th', { scope: 'col' }, __( 'Reason', 'accessus' ) )
				)
			),
			h(
				doc,
				'tbody',
				{},
				...run.errors.map( ( e ) =>
					h(
						doc,
						'tr',
						{},
						h(
							doc,
							'td',
							{},
							h( doc, 'a', { href: e.url }, e.url )
						),
						h( doc, 'td', {}, reason( e.error ).title )
					)
				)
			)
		);
		el.failuresBody.replaceChildren( groups, table );
	}

	/**
	 * The button for a group of failed pages, or a note on when it can be used.
	 *
	 * @param code   Reason code.
	 * @param action What can be done.
	 * @param run    Run.
	 * @return Button or note, or null.
	 */
	private reasonAction(
		code: string,
		action: string,
		run: RunStats
	): HTMLElement | null {
		const { doc } = this;
		if ( action === 'none' || run.state === 'cancelled' ) {
			return null;
		}
		if ( action === 'popup' && run.state !== 'done' ) {
			// The window takes over the run, so it waits until the rest is done.
			return h(
				doc,
				'span',
				{ class: 'description' },
				__(
					'When the scan has finished, you can scan these pages in a separate window.',
					'accessus'
				)
			);
		}
		const button = h(
			doc,
			'button',
			{
				type: 'button',
				class: 'button',
				'aria-disabled': String( this.busy ),
			},
			action === 'popup'
				? __( 'Scan these pages in a window', 'accessus' )
				: __( 'Try these pages again', 'accessus' )
		);
		button.addEventListener( 'click', () => {
			if ( this.busy ) {
				return;
			}
			if ( action !== 'popup' ) {
				this.retry( code );
				return;
			}
			// Opened in the click handler, before any await (M0-14 spike, P4).
			const popup = ( this.deps.openWindow ?? openPopup )();
			if ( ! popup ) {
				this.fail(
					new Error(
						__(
							'The browser blocked the scan window. Allow pop-ups for this site and try again.',
							'accessus'
						)
					)
				);
				return;
			}
			this.retry( code, popup );
		} );
		return button;
	}

	/**
	 * Show the inventory counts.
	 *
	 * @param status Inventory status.
	 */
	private showInventory( status: InventoryStatus ): void {
		const { el } = this;
		el.modes.textContent = modesText( status.rescan_after_days );
		el.staleLine.hidden = ! status.build?.done;
		if ( status.build?.done ) {
			el.staleLine.textContent = staleText(
				status.counts.stale,
				status.counts.template_changed
			);
		}
		if ( ! status.build ) {
			el.pagesText.textContent = __(
				'The list of pages to scan has not been made yet. It is made when you start the first scan.',
				'accessus'
			);
			el.excludedLine.hidden = true;
			return;
		}
		el.pagesText.textContent = sprintf(
			/* translators: %s: number of pages. */
			_n(
				'%s page on this site can be scanned.',
				'%s pages on this site can be scanned.',
				status.counts.active,
				'accessus'
			),
			number( status.counts.active )
		);
		el.excludedLine.textContent = excludedText( status.counts.excluded );
		el.excludedLine.hidden = '' === el.excludedLine.textContent;
	}

	/**
	 * When the run finished or was cancelled.
	 *
	 * @param run Run.
	 * @return Text, or ''.
	 */
	private dateText( run: RunStats ): string {
		const at = run.finished_at;
		if ( ! at || ( run.state !== 'done' && run.state !== 'cancelled' ) ) {
			return '';
		}
		const date = new Date( at.replace( ' ', 'T' ) + 'Z' );
		if ( Number.isNaN( date.getTime() ) ) {
			return '';
		}
		let when: string;
		try {
			when = new Intl.DateTimeFormat(
				this.doc.documentElement.lang || undefined,
				{ dateStyle: 'long', timeStyle: 'short' }
			).format( date );
		} catch {
			when = date.toLocaleString();
		}
		return run.state === 'done'
			? sprintf(
					/* translators: %s: date and time. */
					__( 'Finished %s.', 'accessus' ),
					when
				)
			: sprintf(
					/* translators: %s: date and time. */
					__( 'Cancelled %s.', 'accessus' ),
					when
				);
	}

	/**
	 * Show progress in the tab's title while scanning, so it can be followed
	 * from other tabs.
	 */
	private showTitle(): void {
		const run = this.run;
		this.doc.title =
			run?.state === 'running'
				? sprintf(
						/* translators: 1: percent scanned, 2: page title. */
						__( '%1$d%% scanned ‹ %2$s', 'accessus' ),
						percent( run ),
						this.title
					)
				: this.title;
	}

	/**
	 * Announce text through the live region. It's emptied first so the same
	 * text is announced again.
	 *
	 * @param text Text.
	 */
	private say( text: string ): void {
		this.el.announce.textContent = '';
		this.el.announce.textContent = text;
	}

	/**
	 * Show an error.
	 *
	 * @param error Error.
	 */
	private fail( error: unknown ): void {
		const message =
			error instanceof Error && error.message
				? error.message
				: __( 'The scan stopped because of an error.', 'accessus' );
		this.el.error.querySelector( 'p' )!.textContent = message;
		this.el.error.hidden = false;
		this.say( message );
	}

	/**
	 * The focused element, when it's inside the screen.
	 *
	 * @return Element, or null.
	 */
	private focusInside(): HTMLElement | null {
		const focused = this.doc.activeElement;
		return focused instanceof HTMLElement &&
			this.el.root.contains( focused )
			? focused
			: null;
	}

	/**
	 * Move focus after an action: to a target, or (null) to the current
	 * state's first control.
	 *
	 * @param target Element, or null.
	 */
	private after( target: HTMLElement | null ): void {
		const state = this.run?.state;
		let fallback: HTMLElement = this.el.lastTitle;
		if ( state === 'running' ) {
			fallback = this.el.pause;
		} else if ( state === 'paused' ) {
			fallback = this.el.resume;
		} else if ( this.el.last.hidden ) {
			fallback = this.el.incremental;
		}
		( target && ! isHidden( target ) ? target : fallback ).focus();
	}
}

/**
 * Start the screen in its root element.
 *
 * @param doc  Document.
 * @param deps Collaborators.
 * @return The screen, or null when the root isn't there.
 */
export function initScreen(
	doc: Document,
	deps: ScreenDeps
): ScanScreen | null {
	const root = doc.getElementById( ROOT_ID );
	return root ? new ScanScreen( root, deps ) : null;
}
