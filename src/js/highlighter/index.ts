/**
 * Front-end issue highlighter (M1-19). Loaded only for report viewers
 * (Frontend\Highlighter): the toolbar's "Accessibility issues" opens the
 * panel, and ?a11y_highlight=<issue ID> opens it on that issue.
 */

/**
 * WordPress dependencies
 */
import { _n, sprintf } from '@wordpress/i18n';

/**
 * Internal dependencies
 */
import { createRestClient } from '../scanner/rest';
import registerEntry from '../shared/register-entry';
import { restHighlighterApi } from './api';
import type { HighlighterApi, PageIssue } from './api';
import { locateWith } from './locate';
import { HighlighterPanel } from './panel';
import type { ProFixNote } from './pro-fix';
import './highlighter.scss';

/**
 * Sent on the window when an add-on's scan of this page (Accessus Pro's
 * passive scan) has saved new results: an open panel refreshes.
 */
export const SCANNED_EVENT = 'accessus:scanned';

/** Printed by PHP as window.accessusHighlighter (Frontend\Highlighter::config()). */
export interface HighlighterConfig {
	restUrl: string;
	nonce: string;
	pageUrl: string;
	/** Issue to open on; 0 for none. */
	issue: number;
	/** Whether the address asks for the panel, with or without an issue. */
	open?: boolean;
	/** ID of the toolbar item that opens the panel. */
	trigger: string;
	/** Whether to offer "Report a false positive" (developer tools, M1-21). */
	reportFalsePositives?: boolean;
	/** The note on fixing issues from here with Accessus Pro, or null. */
	proFix?: ProFixNote | null;
}

/**
 * Show the number of open issues on the toolbar item: the figure, and for
 * screen readers what it counts. Hidden when the page was never scanned.
 *
 * @param badge The toolbar item's count, if there is one.
 * @param total Open issues, or null.
 */
export function showCount(
	badge: HTMLElement | null,
	total: number | null
): void {
	if ( ! badge ) {
		return;
	}
	badge.replaceChildren();
	badge.hidden = null === total;
	badge.classList.toggle( 'is-clear', 0 === total );
	if ( null === total ) {
		return;
	}
	const doc = badge.ownerDocument;
	const figure = doc.createElement( 'span' );
	figure.setAttribute( 'aria-hidden', 'true' );
	figure.textContent = String( total );
	const said = doc.createElement( 'span' );
	said.className = 'screen-reader-text';
	said.textContent = sprintf(
		/* translators: %d: number of open issues on the page being viewed. */
		_n(
			'(%d open on this page)',
			'(%d open on this page)',
			total,
			'accessus'
		),
		total
	);
	badge.append( figure, said );
}

/**
 * Set up the panel and its trigger, and open it when a link asks to.
 *
 * @param win Window.
 * @return The panel, or null without config.
 */
export function bootHighlighter( win: Window ): HighlighterPanel | null {
	const config = (
		win as Window & { accessusHighlighter?: HighlighterConfig }
	 ).accessusHighlighter;
	if ( ! config ) {
		return null;
	}
	const api = restHighlighterApi(
		createRestClient( config.restUrl, config.nonce )
	);
	const badge = win.document.querySelector< HTMLElement >(
		`#${ config.trigger } .accessus-ab__count`
	);
	const panel = new HighlighterPanel( win.document, {
		api,
		pageUrl: config.pageUrl,
		reportFalsePositives: Boolean( config.reportFalsePositives ),
		onCount: ( total ) => showCount( badge, total ),
		proFix: config.proFix ?? null,
	} );
	const trigger = win.document.querySelector< HTMLElement >(
		`#${ config.trigger } > a, #${ config.trigger } > .ab-item`
	);
	panel.setTrigger( trigger );
	trigger?.addEventListener( 'click', ( event ) => {
		event.preventDefault();
		panel.toggle();
	} );
	// Space works like a button too (it's a link in the toolbar).
	trigger?.addEventListener( 'keydown', ( event ) => {
		if ( ' ' === event.key ) {
			event.preventDefault();
			panel.toggle();
		}
	} );
	if ( config.open || config.issue > 0 ) {
		void panel.open( config.issue );
	} else if ( badge ) {
		// The count on the toolbar item, without opening the panel.
		void countIssues( api, config.pageUrl ).then( ( total ) =>
			showCount( badge, total )
		);
	}
	// An add-on's scan of this page (Accessus Pro's passive scan) has new results.
	win.addEventListener( SCANNED_EVENT, () => void panel.refresh() );
	// For end-to-end tests and debugging: how an issue is found on this page.
	( win as Window & { accessus?: Record< string, unknown > } ).accessus = {
		...( win as Window & { accessus?: Record< string, unknown > } )
			.accessus,
		locate: ( issue: PageIssue ) => locateWith( win.document, issue ),
	};
	return panel;
}

/**
 * The number of open issues on a page; null when it was never scanned or the
 * count can't be read (the toolbar item then shows none).
 *
 * @param api     Highlighter API.
 * @param pageUrl The page's URL.
 * @return The count, or null.
 */
export async function countIssues(
	api: HighlighterApi,
	pageUrl: string
): Promise< number | null > {
	try {
		const urlId = await api.urlId( pageUrl );
		return urlId ? await api.count( urlId ) : null;
	} catch {
		return null;
	}
}

registerEntry( 'highlighter' );
if ( 'loading' === document.readyState ) {
	document.addEventListener( 'DOMContentLoaded', () =>
		bootHighlighter( window )
	);
} else {
	bootHighlighter( window );
}
