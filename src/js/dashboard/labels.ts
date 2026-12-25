/**
 * Text for the dashboard (src/js/dashboard/screen.ts).
 */

/**
 * WordPress dependencies
 */
import { __, _n, sprintf } from '@wordpress/i18n';

/**
 * Internal dependencies
 */
import type { RunSummary } from './api';

/**
 * The page's language, for numbers and dates.
 *
 * @return Language tag, or undefined for the browser's.
 */
function locale(): string | undefined {
	return document.documentElement.lang || undefined;
}

/**
 * A number in the page's locale.
 *
 * @param value Number.
 * @return Text.
 */
export function number( value: number ): string {
	return new Intl.NumberFormat( locale() ).format( value );
}

/**
 * A date and time in the page's locale.
 *
 * @param value RFC 3339 date.
 * @return Text.
 */
export function dateTime( value: string ): string {
	const date = new Date( value );
	return Number.isNaN( date.getTime() )
		? value
		: new Intl.DateTimeFormat( locale(), {
				dateStyle: 'medium',
				timeStyle: 'short',
			} ).format( date );
}

/**
 * "56 of 57".
 *
 * @param part  Part.
 * @param whole Whole.
 * @return Text.
 */
export function ofText( part: number, whole: number ): string {
	return sprintf(
		/* translators: 1: a number, 2: the total, e.g. "56 of 57" pages. */
		__( '%1$s of %2$s', 'accessus' ),
		number( part ),
		number( whole )
	);
}

/**
 * The last scan run.
 *
 * @param run Run, or null.
 * @return Text.
 */
export function runText( run: RunSummary | null ): string {
	if ( ! run ) {
		return __( 'No full-site scan yet.', 'accessus' );
	}
	const failed = run.failed
		? ' ' +
			sprintf(
				/* translators: %s: number of pages. */
				_n(
					'%s page couldn’t be scanned.',
					'%s pages couldn’t be scanned.',
					run.failed,
					'accessus'
				),
				number( run.failed )
			)
		: '';
	switch ( run.state ) {
		case 'running':
			return (
				sprintf(
					/* translators: 1: pages done, 2: pages in the scan. */
					__(
						'A full-site scan is running: %1$s of %2$s pages done.',
						'accessus'
					),
					number( run.done ),
					number( run.total )
				) + failed
			);
		case 'paused':
			return (
				sprintf(
					/* translators: 1: pages done, 2: pages in the scan. */
					__(
						'A full-site scan is paused: %1$s of %2$s pages done.',
						'accessus'
					),
					number( run.done ),
					number( run.total )
				) + failed
			);
		case 'cancelled':
			return (
				sprintf(
					/* translators: 1: date, 2: pages done, 3: pages in the scan. */
					__(
						'The last full-site scan was cancelled on %1$s, with %2$s of %3$s pages done.',
						'accessus'
					),
					dateTime( run.finished_at ?? run.started_at ?? '' ),
					number( run.done ),
					number( run.total )
				) + failed
			);
		default:
			return (
				sprintf(
					/* translators: 1: date, 2: pages scanned, 3: pages in the scan. */
					__(
						'The last full-site scan finished on %1$s: %2$s of %3$s pages scanned.',
						'accessus'
					),
					dateTime( run.finished_at ?? run.started_at ?? '' ),
					number( run.done ),
					number( run.total )
				) + failed
			);
	}
}
