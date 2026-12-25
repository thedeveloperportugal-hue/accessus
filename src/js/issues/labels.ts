/**
 * Text for the issues list (src/js/issues/screen.ts).
 */

/**
 * WordPress dependencies
 */
import { __, _n, sprintf } from '@wordpress/i18n';

/**
 * Internal dependencies
 */
import type { SortColumn } from './api';

export { reopenLabel, typeLabel } from '../shared/labels';

/**
 * A number in the page's locale.
 *
 * @param value Number.
 * @return Text.
 */
export function number( value: number ): string {
	return new Intl.NumberFormat(
		document.documentElement.lang || undefined
	).format( value );
}

/**
 * A link to the pages of a group, naming the issue.
 *
 * @param pages Pages.
 * @param title The issue's title.
 * @return Label.
 */
export function groupPagesLabel( pages: number, title: string ): string {
	return sprintf(
		/* translators: 1: "On 3 pages", 2: the issue's title. */
		__( '%1$s: %2$s', 'accessus' ),
		pagesText( pages ),
		title
	);
}

/**
 * Status label.
 *
 * @param state open, dismissed or resolved.
 * @return Label.
 */
export function stateLabel( state: string ): string {
	switch ( state ) {
		case 'dismissed':
			return __( 'Dismissed', 'accessus' );
		case 'resolved':
			return __( 'Fixed', 'accessus' );
		default:
			return __( 'Open', 'accessus' );
	}
}

/**
 * Where on the site a landmark is, or ''.
 *
 * @param landmark Landmark role.
 * @return Label.
 */
export function landmarkLabel( landmark: string ): string {
	switch ( landmark ) {
		case 'banner':
			return __( 'Header', 'accessus' );
		case 'contentinfo':
			return __( 'Footer', 'accessus' );
		case 'navigation':
			return __( 'Menu', 'accessus' );
		case 'complementary':
			return __( 'Sidebar', 'accessus' );
		default:
			return '';
	}
}

/**
 * Pages a group is on.
 *
 * @param pages Page count.
 * @return Text.
 */
export function pagesText( pages: number ): string {
	return sprintf(
		/* translators: %s: number of pages. */
		_n( 'On %s page', 'On %s pages', pages, 'accessus' ),
		number( pages )
	);
}

/**
 * Column names, also used for the sort buttons.
 *
 * @param column Sortable column.
 * @return Name.
 */
export function columnLabel( column: SortColumn ): string {
	switch ( column ) {
		case 'severity':
			return __( 'Severity', 'accessus' );
		case 'pages':
			return __( 'Where', 'accessus' );
		case 'state':
			return __( 'Status', 'accessus' );
		default:
			return __( 'Last seen', 'accessus' );
	}
}

/**
 * How the table is sorted, for the caption.
 *
 * @param column Sort column.
 * @param order  asc or desc.
 * @return Text.
 */
export function sortText( column: SortColumn, order: 'asc' | 'desc' ): string {
	const asc = 'asc' === order;
	switch ( column ) {
		case 'severity':
			return asc
				? __( 'most severe first', 'accessus' )
				: __( 'least severe first', 'accessus' );
		case 'pages':
			return asc
				? __( 'fewest pages first', 'accessus' )
				: __( 'most pages first', 'accessus' );
		case 'state':
			return asc
				? __( 'by status, A to Z', 'accessus' )
				: __( 'by status, Z to A', 'accessus' );
		default:
			return asc
				? __( 'oldest first', 'accessus' )
				: __( 'newest first', 'accessus' );
	}
}

/**
 * The table caption: which results are shown, and how they are sorted.
 *
 * @param first  First row number, from 1.
 * @param last   Last row number.
 * @param total  Matching rows.
 * @param column Sort column.
 * @param order  Sort direction.
 * @return Text.
 */
export function captionText(
	first: number,
	last: number,
	total: number,
	column: SortColumn,
	order: 'asc' | 'desc'
): string {
	if ( ! total ) {
		return __( 'Issues: none match these filters.', 'accessus' );
	}
	return sprintf(
		/* translators: 1: first row number, 2: last row number, 3: number of results, 4: how they are sorted, e.g. "most severe first". */
		__( 'Issues: %1$s to %2$s of %3$s, %4$s', 'accessus' ),
		number( first ),
		number( last ),
		number( total ),
		sortText( column, order )
	);
}

/**
 * What to announce after a load.
 *
 * @param total Matching rows.
 * @return Text.
 */
export function resultsText( total: number ): string {
	if ( ! total ) {
		return __( 'No issues match these filters.', 'accessus' );
	}
	return sprintf(
		/* translators: %s: number of issues. */
		_n( '%s issue found.', '%s issues found.', total, 'accessus' ),
		number( total )
	);
}

/**
 * Which page of results this is.
 *
 * @param page  Page.
 * @param pages Pages.
 * @return Text.
 */
export function pageText( page: number, pages: number ): string {
	return sprintf(
		/* translators: 1: page number, 2: number of pages. */
		__( 'Page %1$s of %2$s', 'accessus' ),
		number( page ),
		number( pages )
	);
}
