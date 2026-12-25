/**
 * Reflow and text spacing (M2-02): rules for a separate pass, at 320 px wide
 * with the WCAG 1.4.12 spacing applied (the "reflow" pass in engine/index.ts).
 * Both are for a person to check: a layout that overflows may be a data table
 * or a map, which WCAG allows, and the page can't say which.
 */

/**
 * Internal dependencies
 */
import { ENGINE_EXCLUDE } from '../constants';
import { isVisibleOnScreen } from '../dom';
import type { CustomRule } from './framework';

/** The narrow width WCAG 1.4.10 asks for, in CSS pixels. */
const REFLOW_WIDTH = 320;

/** Pixels that don't count: rounding, and hairline overflow. */
const TOLERANCE = 2;

/** Content WCAG lets scroll in two dimensions, or that sizes itself. */
const EXEMPT =
	'table, pre, code, svg, canvas, video, iframe, map, object, embed, img';

const isExcluded = ( el: Element ) =>
	ENGINE_EXCLUDE.some( ( selector ) => !! el.closest( selector ) );

const style = ( el: Element ) =>
	el.ownerDocument.defaultView!.getComputedStyle( el );

/**
 * How far an element reaches past the right or left of the page.
 *
 * @param el Element.
 * @return Pixels.
 */
function overflowOf( el: Element ): number {
	const rect = el.getBoundingClientRect();
	const width = el.ownerDocument.documentElement.clientWidth;
	return Math.max( rect.right - width, -rect.left, 0 );
}

/**
 * Whether an ancestor scrolls or hides it, so the page itself doesn't overflow.
 *
 * @param el Element.
 * @return True when contained.
 */
function isContained( el: Element ): boolean {
	const root = el.ownerDocument.documentElement;
	for (
		let parent = el.parentElement;
		parent && parent !== root && parent.localName !== 'body';
		parent = parent.parentElement
	) {
		const { overflowX } = style( parent );
		if ( 'visible' !== overflowX ) {
			return true;
		}
	}
	return false;
}

/**
 * Whether an element's own text is cut off by a box that hides what overflows.
 *
 * @param el Element.
 * @return Pixels hidden, or 0.
 */
function clippedBy( el: HTMLElement ): number {
	const { overflowX, overflowY } = style( el );
	const hidden = ( value: string ) => 'hidden' === value || 'clip' === value;
	return Math.max(
		hidden( overflowY ) ? el.scrollHeight - el.clientHeight : 0,
		hidden( overflowX ) ? el.scrollWidth - el.clientWidth : 0,
		0
	);
}

/**
 * Whether an element has text of its own.
 *
 * @param el Element.
 * @return True when it does.
 */
const hasText = ( el: Element ) =>
	[ ...el.childNodes ].some(
		( node ) => 3 === node.nodeType && node.textContent?.trim()
	);

export const REFLOW_RULES: readonly CustomRule[] = [
	{
		id: 'accessus-reflow-overflow',
		description:
			'Content should fit a 320 px wide screen without scrolling sideways, unless it needs two dimensions.',
		selector: 'body *',
		matches: ( el ) =>
			! isExcluded( el ) &&
			! el.closest( EXEMPT ) &&
			isVisibleOnScreen( el ) &&
			'fixed' !== style( el ).position &&
			overflowOf( el ) > TOLERANCE &&
			! isContained( el ) &&
			// The outermost element that overflows: the rest follow it.
			! (
				el.parentElement &&
				'body' !== el.parentElement.localName &&
				overflowOf( el.parentElement ) > TOLERANCE
			),
		evaluate: () => undefined,
		details: ( el ) => ( {
			overflow_px: Math.round( overflowOf( el ) ),
			width_px: REFLOW_WIDTH,
			condition: 'at 320 px wide',
		} ),
	},
	{
		id: 'accessus-text-spacing-clipped',
		description:
			'Text should stay readable with the WCAG 1.4.12 spacing, not be cut off by its box.',
		selector: 'body *',
		matches: ( el ) =>
			! isExcluded( el ) &&
			isVisibleOnScreen( el ) &&
			hasText( el ) &&
			clippedBy( el as HTMLElement ) > TOLERANCE,
		evaluate: () => undefined,
		details: ( el ) => ( {
			clipped_px: Math.round( clippedBy( el as HTMLElement ) ),
			condition: 'with WCAG 1.4.12 text spacing, at 320 px wide',
		} ),
	},
];
