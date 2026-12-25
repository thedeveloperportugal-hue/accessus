/**
 * Table rules (M1-01b): empty header cells and data tables without headers.
 * Fixtures: tests/js/rules/fixtures.ts.
 */

/**
 * Internal dependencies
 */
import { ENGINE_EXCLUDE } from '../constants';
import { isHiddenFromAT, isPresentational } from '../dom';
import { accessibleName, type CustomRule } from './framework';

const isExcluded = ( el: Element ) =>
	ENGINE_EXCLUDE.some( ( selector ) => !! el.closest( selector ) );

/**
 * Whether a cell is a header cell (th, or role columnheader/rowheader).
 *
 * @param cell Cell.
 * @return True for headers.
 */
const isHeaderCell = ( cell: Element ): boolean => {
	const role = cell.getAttribute( 'role' );
	return (
		role === 'columnheader' ||
		role === 'rowheader' ||
		( cell.localName === 'th' && ! role )
	);
};

/**
 * The table as a grid of cells, with colspan and rowspan applied: a cell that
 * spans several slots appears in each of them.
 *
 * @param table Table.
 * @return Rows of cells.
 */
export function tableGrid( table: HTMLTableElement ): Element[][] {
	const grid: Element[][] = [];
	Array.from( table.rows ).forEach( ( row, r ) => {
		grid[ r ] = grid[ r ] ?? [];
		let c = 0;
		for ( const cell of Array.from( row.cells ) ) {
			while ( grid[ r ][ c ] ) {
				c++;
			}
			const colspan = Math.max( 1, cell.colSpan || 1 );
			// rowspan="0" spans to the end of the table section.
			const rowspan =
				cell.rowSpan === 0
					? table.rows.length - r
					: Math.max( 1, cell.rowSpan || 1 );
			for ( let dr = 0; dr < rowspan; dr++ ) {
				grid[ r + dr ] = grid[ r + dr ] ?? [];
				for ( let dc = 0; dc < colspan; dc++ ) {
					grid[ r + dr ][ c + dc ] = cell;
				}
			}
			c += colspan;
		}
	} );
	return grid.filter( ( row ) => row.length > 0 );
}

/**
 * Whether every headers="…" reference points to a header cell in this table.
 *
 * @param table Table.
 * @return True when all references are valid.
 */
const headersAttributesValid = ( table: HTMLTableElement ): boolean =>
	Array.from( table.querySelectorAll( 'td[headers], th[headers]' ) )
		.filter( ( cell ) => cell.closest( 'table' ) === table )
		.every( ( cell ) =>
			cell
				.getAttribute( 'headers' )!
				.split( /\s+/ )
				.filter( Boolean )
				.every( ( id ) => {
					const target = table.ownerDocument.getElementById( id );
					return (
						!! target &&
						table.contains( target ) &&
						isHeaderCell( target )
					);
				} )
		);

/**
 * Whether a data table has header cells for its rows or columns.
 *
 * Column headers: a row whose cells are all headers, apart from an optional
 * empty top-left corner cell. Row headers: every row's first cell is a header,
 * apart from the header row's corner.
 *
 * @param table Table.
 * @return True when it has headers (or is too small to need them).
 */
export function tableHasHeaders( table: HTMLTableElement ): boolean {
	const grid = tableGrid( table );
	const cells = grid.reduce( ( sum, row ) => sum + row.length, 0 );
	if ( cells <= 1 ) {
		return true;
	}
	if ( ! headersAttributesValid( table ) ) {
		return false;
	}

	const isCorner = ( cell: Element | undefined ) =>
		!! cell && ( cell.textContent ?? '' ).trim() === '';

	const columnHeaders = grid.some(
		( row ) =>
			row.length > 1 &&
			row.slice( 1 ).every( isHeaderCell ) &&
			( isHeaderCell( row[ 0 ] ) || isCorner( row[ 0 ] ) )
	);
	const rowHeaders =
		grid.length > 1 &&
		grid
			.slice( 1 )
			.every( ( row ) => !! row[ 0 ] && isHeaderCell( row[ 0 ] ) ) &&
		( isHeaderCell( grid[ 0 ][ 0 ] ) || isCorner( grid[ 0 ][ 0 ] ) );

	return columnHeaders || rowHeaders;
}

const inPresentationalTable = ( el: Element ) => {
	const table = el.closest( 'table' );
	return !! table && isPresentational( table );
};

export const TABLE_RULES: readonly CustomRule[] = [
	{
		id: 'accessus-empty-table-header',
		description:
			'Table header cells need text; an empty header (or one that is only a dash) labels nothing.',
		selector: 'th, [role="columnheader"], [role="rowheader"]',
		matches: ( th ) =>
			! isExcluded( th ) &&
			! isHiddenFromAT( th ) &&
			! inPresentationalTable( th ) &&
			! isPresentational( th ),
		evaluate: ( th ) =>
			accessibleName( th ).replace( /[\s\u00a0\-–—_]/g, '' ) !== '',
	},
	{
		id: 'accessus-missing-table-header',
		description:
			'Data tables need header cells (th) for their columns or rows, and headers="…" must point to header cells.',
		selector: 'table',
		matches: ( table ) =>
			! isExcluded( table ) &&
			! isHiddenFromAT( table ) &&
			! isPresentational( table ),
		evaluate: ( table ) => tableHasHeaders( table as HTMLTableElement ),
	},
];
