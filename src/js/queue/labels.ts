/**
 * Text for the Scan site screen: why pages could not be scanned, progress,
 * rate, time left, the summary and which pages need scanning.
 */

/**
 * WordPress dependencies
 */
import { __, _n, sprintf } from '@wordpress/i18n';

/**
 * Internal dependencies
 */
import type { RunStats } from './runner';

/** Default days after which a page is scanned again anyway (Options::RESCAN_AFTER_DAYS). */
export const RESCAN_AFTER_DAYS = 30;

/** What the screen offers for a group of failed pages. */
export type ReasonAction = 'retry' | 'popup' | 'none';

export interface Reason {
	/** Short name, e.g. "Page not found (404)". */
	title: string;
	/** What happened and what to do. */
	help: string;
	action: ReasonAction;
}

/**
 * A failure reason (Queue\RunService, src/js/queue/page.ts) in plain language.
 *
 * @param code Reason code, e.g. frame_blocked or http_404.
 * @return Reason.
 */
export function reason( code: string ): Reason {
	const status = /^http_(\d{3})$/.exec( code );
	if ( status ) {
		return httpReason( Number( status[ 1 ] ) );
	}
	switch ( code ) {
		case 'frame_blocked':
			return {
				title: __( 'Blocked from loading in a frame', 'accessus' ),
				help: __(
					'The site sends headers (X-Frame-Options or Content-Security-Policy frame-ancestors) that stop these pages loading inside the scanner. Scan them in a separate window instead.',
					'accessus'
				),
				action: 'popup',
			};
		case 'redirected_off_site':
			return {
				title: __( 'Redirects to another site', 'accessus' ),
				help: __(
					'These URLs send visitors to a different site, so there is nothing here to scan. Remove them from the custom URLs if they are listed there.',
					'accessus'
				),
				action: 'none',
			};
		case 'redirected':
			return {
				title: __( 'Redirects elsewhere', 'accessus' ),
				help: __(
					'These URLs redirect to another address. The page they lead to is scanned at its own URL.',
					'accessus'
				),
				action: 'none',
			};
		case 'timeout':
			return {
				title: __( 'Took too long', 'accessus' ),
				help: __(
					'These pages took more than 30 seconds to load and scan, even after retrying. The server may have been busy.',
					'accessus'
				),
				action: 'retry',
			};
		case 'lease_expired':
			return {
				title: __( 'Interrupted', 'accessus' ),
				help: __(
					'The scan of these pages stopped part-way several times, for example because the tab was closed.',
					'accessus'
				),
				action: 'retry',
			};
		case 'engine_blocked':
			return {
				title: __( 'Scanner blocked by the page', 'accessus' ),
				help: __(
					'A Content-Security-Policy on these pages stopped the scanner from running in them.',
					'accessus'
				),
				action: 'none',
			};
		case 'results_rejected':
			return {
				title: __( 'Results could not be saved', 'accessus' ),
				help: __(
					'The site refused the results for these pages, for example because a page has too many issues to store at once.',
					'accessus'
				),
				action: 'retry',
			};
		default:
			return {
				title: __( 'The scan failed', 'accessus' ),
				help: sprintf(
					/* translators: %s: error code. */
					__(
						'The scanner stopped with an error on these pages (%s).',
						'accessus'
					),
					code
				),
				action: 'retry',
			};
	}
}

/**
 * An HTTP error status in plain language.
 *
 * @param status Status code.
 * @return Reason.
 */
function httpReason( status: number ): Reason {
	if ( status === 404 || status === 410 ) {
		return {
			title: sprintf(
				/* translators: %d: HTTP status code. */
				__( 'Page not found (%d)', 'accessus' ),
				status
			),
			help: __(
				'These URLs no longer exist. Remove them from the custom URLs if they are listed there.',
				'accessus'
			),
			action: 'none',
		};
	}
	if ( status === 401 || status === 403 ) {
		return {
			title: sprintf(
				/* translators: %d: HTTP status code. */
				__( 'Access denied (%d)', 'accessus' ),
				status
			),
			help: __(
				'These pages are not open to logged-out visitors, which is how pages are scanned.',
				'accessus'
			),
			action: 'none',
		};
	}
	if ( status >= 500 ) {
		return {
			title: sprintf(
				/* translators: %d: HTTP status code. */
				__( 'Server error (%d)', 'accessus' ),
				status
			),
			help: __(
				'The server had an error on these pages, even after retrying.',
				'accessus'
			),
			action: 'retry',
		};
	}
	return {
		title: sprintf(
			/* translators: %d: HTTP status code. */
			__( 'Error %d', 'accessus' ),
			status
		),
		help: __(
			'The server answered these pages with an error.',
			'accessus'
		),
		action: 'none',
	};
}

/**
 * Pages finished (scanned or not) out of the total.
 *
 * @param stats Run stats.
 * @return Finished pages.
 */
export const finished = ( stats: RunStats ): number =>
	stats.done + stats.failed;

/**
 * Whole percent finished.
 *
 * @param stats Run stats.
 * @return 0 to 100.
 */
export function percent( stats: RunStats ): number {
	return stats.total
		? Math.floor( ( 100 * finished( stats ) ) / stats.total )
		: 100;
}

/**
 * Progress as one sentence, as shown under the progress bar.
 *
 * @param stats Run stats.
 * @return Text.
 */
export function progressText( stats: RunStats ): string {
	switch ( stats.state ) {
		case 'done':
			return summaryText( stats );
		case 'cancelled':
			return sprintf(
				/* translators: 1: pages finished, 2: all pages. */
				__(
					'The scan was cancelled after %1$s of %2$s pages.',
					'accessus'
				),
				number( finished( stats ) ),
				number( stats.total )
			);
		case 'paused':
			return sprintf(
				/* translators: 1: pages finished, 2: all pages, 3: percent. */
				__( 'Paused: %1$s of %2$s pages (%3$d%%).', 'accessus' ),
				number( finished( stats ) ),
				number( stats.total ),
				percent( stats )
			);
		default:
			return sprintf(
				/* translators: 1: pages finished, 2: all pages, 3: percent. */
				_n(
					'Scanning: %1$s of %2$s page (%3$d%%).',
					'Scanning: %1$s of %2$s pages (%3$d%%).',
					stats.total,
					'accessus'
				),
				number( finished( stats ) ),
				number( stats.total ),
				percent( stats )
			);
	}
}

/**
 * The end-of-scan summary.
 *
 * @param stats Run stats.
 * @return Text.
 */
export function summaryText( stats: RunStats ): string {
	if ( ! stats.total ) {
		return __(
			'Scan complete: nothing needed scanning. No pages have changed since the last scan.',
			'accessus'
		);
	}
	const parts: string[] = [
		sprintf(
			/* translators: %s: number of pages. */
			_n(
				'Scan complete: %s page scanned',
				'Scan complete: %s pages scanned',
				stats.done,
				'accessus'
			),
			number( stats.done )
		),
	];
	const took = durationText( stats );
	if ( took ) {
		parts[ 0 ] += ' ' + took;
	}
	parts.push(
		sprintf(
			/* translators: %s: number of issues. */
			_n(
				'%s issue found',
				'%s issues found',
				stats.issues_found,
				'accessus'
			),
			number( stats.issues_found )
		)
	);
	if ( stats.failed ) {
		parts.push(
			sprintf(
				/* translators: %s: number of pages. */
				_n(
					'%s page could not be scanned',
					'%s pages could not be scanned',
					stats.failed,
					'accessus'
				),
				number( stats.failed )
			)
		);
	}
	return parts.join( ', ' ) + '.';
}

/**
 * How long the run took, e.g. "in 12 minutes", or '' when unknown.
 *
 * @param stats Run stats.
 * @return Text.
 */
export function durationText( stats: RunStats ): string {
	const start = utc( stats.started_at );
	const end = utc( stats.finished_at );
	if ( null === start || null === end || end < start ) {
		return '';
	}
	const minutes = Math.round( ( end - start ) / 60_000 );
	if ( minutes < 1 ) {
		return __( 'in under a minute', 'accessus' );
	}
	return sprintf(
		/* translators: %s: duration, e.g. "12 minutes" or "1 h 5 min". */
		__( 'in %s', 'accessus' ),
		minutesText( minutes )
	);
}

/**
 * Pages a minute.
 *
 * @param stats Run stats.
 * @return Text, or '' before the first page.
 */
export function rateText( stats: RunStats ): string {
	if ( ! ( stats.rate > 0 ) ) {
		return '';
	}
	return sprintf(
		/* translators: %s: pages per minute, e.g. 12.5. */
		__( '%s pages a minute', 'accessus' ),
		number( stats.rate, 1 )
	);
}

/**
 * Time left.
 *
 * @param stats Run stats.
 * @return Text, or '' when it isn't known yet.
 */
export function etaText( stats: RunStats ): string {
	if ( null === stats.eta_minutes || stats.state !== 'running' ) {
		return '';
	}
	if ( stats.eta_minutes < 1 ) {
		return __( 'Less than a minute left', 'accessus' );
	}
	return sprintf(
		/* translators: %s: duration, e.g. "12 minutes" or "1 h 5 min". */
		__( 'About %s left', 'accessus' ),
		minutesText( stats.eta_minutes )
	);
}

/**
 * A number of minutes, e.g. "12 minutes" or "2 h 5 min".
 *
 * @param minutes Minutes.
 * @return Text.
 */
export function minutesText( minutes: number ): string {
	if ( minutes < 60 ) {
		return sprintf(
			/* translators: %s: number of minutes. */
			_n( '%s minute', '%s minutes', minutes, 'accessus' ),
			number( minutes )
		);
	}
	return sprintf(
		/* translators: 1: hours, 2: minutes. */
		__( '%1$s h %2$s min', 'accessus' ),
		number( Math.floor( minutes / 60 ) ),
		number( minutes % 60 )
	);
}

/**
 * Pages left out of the scan, by reason (Inventory\Exclusions).
 *
 * @param excluded Reason => count.
 * @return Text, or '' when none are.
 */
export function excludedText( excluded: Record< string, number > ): string {
	const parts = Object.entries( excluded )
		.filter( ( [ , count ] ) => count > 0 )
		.map( ( [ code, count ] ) =>
			sprintf(
				/* translators: 1: number of pages, 2: why they are left out. */
				__( '%1$s %2$s', 'accessus' ),
				number( count ),
				exclusionLabel( code )
			)
		);
	if ( ! parts.length ) {
		return '';
	}
	const total = Object.values( excluded ).reduce( ( a, b ) => a + b, 0 );
	return sprintf(
		/* translators: 1: number of pages, 2: list of reasons. */
		_n(
			'%1$s page is left out: %2$s.',
			'%1$s pages are left out: %2$s.',
			total,
			'accessus'
		),
		number( total ),
		parts.join( ', ' )
	);
}

/**
 * How many pages "Scan changed pages" would take.
 *
 * @param stale           Pages that need scanning.
 * @param templateChanged How many of them because the theme, plugins, menus,
 *                        widgets or templates changed since their last scan.
 * @return Text.
 */
export function staleText( stale: number, templateChanged: number ): string {
	if ( ! stale ) {
		return __(
			'No pages need scanning: none have changed since their last scan.',
			'accessus'
		);
	}
	if ( templateChanged ) {
		return sprintf(
			/* translators: 1: number of pages, 2: how many of them. */
			_n(
				'%1$s page needs scanning, %2$s of them because the theme, plugins, menus, widgets or templates changed since its last scan.',
				'%1$s pages need scanning, %2$s of them because the theme, plugins, menus, widgets or templates changed since their last scan.',
				stale,
				'accessus'
			),
			number( stale ),
			number( templateChanged )
		);
	}
	return sprintf(
		/* translators: %s: number of pages. */
		_n(
			'%s page needs scanning.',
			'%s pages need scanning.',
			stale,
			'accessus'
		),
		number( stale )
	);
}

/**
 * What the two kinds of scan do.
 *
 * @param days Days after which a page is scanned again anyway; 0 for never.
 * @return Text.
 */
export function modesText( days: number ): string {
	const changed = days
		? sprintf(
				/* translators: %d: number of days. */
				_n(
					'“Scan changed pages” checks pages that were never scanned, could not be scanned last time, have changed since their last scan, or were last scanned more than %d day ago.',
					'“Scan changed pages” checks pages that were never scanned, could not be scanned last time, have changed since their last scan, or were last scanned more than %d days ago.',
					days,
					'accessus'
				),
				days
			)
		: __(
				'“Scan changed pages” checks pages that were never scanned, could not be scanned last time, or have changed since their last scan.',
				'accessus'
			);
	return [
		changed,
		__(
			'A change to the theme, plugins, menus, widgets or templates counts as a change to every page.',
			'accessus'
		),
		__( '“Rescan everything” checks every page.', 'accessus' ),
	].join( ' ' );
}

/**
 * Why a page is left out of the scan.
 *
 * @param code Exclusion reason.
 * @return Label, after a count ("3 password-protected").
 */
export function exclusionLabel( code: string ): string {
	switch ( code ) {
		case 'password':
			return __( 'password-protected', 'accessus' );
		case 'noindex':
			return __( 'set to noindex by an SEO plugin', 'accessus' );
		case 'pattern':
			return __( 'matching an exclude pattern', 'accessus' );
		case 'shop':
			return __(
				'WooCommerce shop, cart, checkout or account pages',
				'accessus'
			);
		default:
			return sprintf(
				/* translators: %s: reason code from a filter. */
				__( 'excluded (%s)', 'accessus' ),
				code
			);
	}
}

/**
 * A stored UTC "Y-m-d H:i:s" time, in ms.
 *
 * @param value Time, or null.
 * @return Milliseconds, or null.
 */
function utc( value: string | null | undefined ): number | null {
	if ( ! value ) {
		return null;
	}
	const ms = Date.parse( value.replace( ' ', 'T' ) + 'Z' );
	return Number.isNaN( ms ) ? null : ms;
}

/**
 * A number formatted for the admin's locale.
 *
 * @param value    Number.
 * @param decimals Most decimals.
 * @return Text.
 */
export function number( value: number, decimals = 0 ): string {
	const locale = document.documentElement.lang || undefined;
	try {
		return new Intl.NumberFormat( locale, {
			maximumFractionDigits: decimals,
		} ).format( value );
	} catch {
		return String( value );
	}
}
