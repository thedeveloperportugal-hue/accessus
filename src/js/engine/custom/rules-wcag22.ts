/**
 * WCAG 2.2 and gap rules (M1-02) that axe-core doesn't cover: focus hidden
 * behind sticky bars (2.4.11) and non-text contrast of form fields and icon
 * buttons (1.4.11). Both are needs-review heuristics that need layout, so they
 * are tested in Chrome: tests/e2e/harness/browser-rules.spec.ts.
 */

/**
 * Internal dependencies
 */
import {
	blend,
	contrastRatio,
	effectiveBackground,
	parseColor,
	toHex,
	type Rgba,
} from '../color';
import { ENGINE_EXCLUDE } from '../constants';
import { isInert, isVisibleOnScreen } from '../dom';
import type { IssueDetails } from '../types';
import type { CustomRule } from './framework';

/** WCAG 1.4.11 minimum for component boundaries and icons. */
export const NON_TEXT_CONTRAST = 3;

/** Text-like input types whose boundary must be visible. */
const TEXT_INPUTS = [
	'',
	'text',
	'email',
	'search',
	'tel',
	'url',
	'password',
	'number',
	'date',
	'datetime-local',
	'month',
	'week',
	'time',
];

const isExcluded = ( el: Element ) =>
	ENGINE_EXCLUDE.some( ( selector ) => !! el.closest( selector ) );

const style = ( el: Element ) =>
	el.ownerDocument.defaultView!.getComputedStyle( el );

const round = ( value: number ) => Math.round( value * 100 ) / 100;

/**
 * Whether an element is fixed or sticky positioned.
 *
 * @param el Element.
 * @return True for position fixed or sticky.
 */
const isPinned = ( el: Element ) => {
	const position = style( el ).position;
	return position === 'fixed' || position === 'sticky';
};

/**
 * The viewport edge a pinned bar sits on, or null when it isn't a bar.
 *
 * @param el Pinned element.
 * @return "top", "bottom" or null.
 */
const pinnedEdge = ( el: Element ): 'top' | 'bottom' | null => {
	const computed = style( el );
	if ( computed.position === 'sticky' ) {
		if ( computed.top !== 'auto' ) {
			return 'top';
		}
		return computed.bottom !== 'auto' ? 'bottom' : null;
	}
	const win = el.ownerDocument.defaultView!;
	const rect = el.getBoundingClientRect();
	if ( rect.top <= 1 ) {
		return 'top';
	}
	return rect.bottom >= win.innerHeight - 1 ? 'bottom' : null;
};

/**
 * Measurements for a pinned bar.
 *
 * @param el Pinned element.
 * @return Edge, height and the page's scroll padding on that edge.
 */
const barMetrics = ( el: Element ) => {
	const edge = pinnedEdge( el );
	const root = el.ownerDocument.documentElement;
	const padding =
		parseFloat(
			edge === 'bottom'
				? style( root ).scrollPaddingBottom
				: style( root ).scrollPaddingTop
		) || 0;
	return {
		edge,
		height: el.getBoundingClientRect().height,
		padding,
	};
};

/**
 * Whether a control's visible text is empty (an icon-only control).
 *
 * @param el Control.
 * @return True when it shows no text.
 */
const showsNoText = ( el: Element ): boolean =>
	( el.textContent ?? '' ).replace( /\u00a0/g, ' ' ).trim() === '';

/**
 * The icon inside an icon-only control: an SVG or an icon-font element.
 *
 * @param el Control.
 * @return Icon element, or null.
 */
const iconOf = ( el: Element ): Element | null =>
	el.querySelector( 'svg, i, [class*="icon"]' );

/**
 * Whether a field is a text-like form field.
 *
 * @param el Element.
 * @return True for text inputs, selects and textareas.
 */
const isTextField = ( el: Element ): boolean =>
	el.localName === 'select' ||
	el.localName === 'textarea' ||
	( el.localName === 'input' &&
		TEXT_INPUTS.includes(
			( el.getAttribute( 'type' ) ?? '' ).toLowerCase()
		) );

interface Measurement {
	ratio: number;
	foreground: Rgba;
	background: Rgba;
	part: 'border' | 'icon';
}

/**
 * The best boundary contrast of a field: its own background, or its most
 * visible border, against what's around it. Null when unknown.
 *
 * @param field Form field.
 * @return Measurement, or null.
 */
const fieldContrast = ( field: Element ): Measurement | null => {
	const outside = field.parentElement
		? effectiveBackground( field.parentElement )
		: null;
	if ( ! outside ) {
		return null;
	}
	const computed = style( field );
	if ( computed.backgroundImage && computed.backgroundImage !== 'none' ) {
		return null;
	}

	const candidates: Measurement[] = [];
	const own = parseColor( computed.backgroundColor );
	if ( own && own.a > 0 ) {
		const fill = blend( own, outside );
		candidates.push( {
			ratio: contrastRatio( fill, outside ),
			foreground: fill,
			background: outside,
			part: 'border',
		} );
	}
	for ( const side of [ 'Top', 'Right', 'Bottom', 'Left' ] ) {
		const width = parseFloat(
			computed.getPropertyValue( `border-${ side.toLowerCase() }-width` )
		);
		const lineStyle = computed.getPropertyValue(
			`border-${ side.toLowerCase() }-style`
		);
		const color = parseColor(
			computed.getPropertyValue( `border-${ side.toLowerCase() }-color` )
		);
		if (
			width >= 1 &&
			color &&
			! [ 'none', 'hidden' ].includes( lineStyle )
		) {
			const line = blend( color, outside );
			candidates.push( {
				ratio: contrastRatio( line, outside ),
				foreground: line,
				background: outside,
				part: 'border',
			} );
		}
	}
	if ( ! candidates.length ) {
		// No background and no border: the boundary is invisible.
		return {
			ratio: 1,
			foreground: outside,
			background: outside,
			part: 'border',
		};
	}
	return candidates.reduce( ( best, c ) =>
		c.ratio > best.ratio ? c : best
	);
};

/**
 * Contrast of an icon-only control's icon against the control's background.
 *
 * @param control Control.
 * @return Measurement, or null when unknown.
 */
const iconContrast = ( control: Element ): Measurement | null => {
	const icon = iconOf( control );
	const background = effectiveBackground( control );
	if ( ! icon || ! background ) {
		return null;
	}
	// SVG icons are drawn by their shapes (fill, else stroke); icon fonts by
	// their text color. The most visible part decides.
	const paints: Rgba[] = [];
	if ( icon.localName === 'svg' ) {
		for ( const shape of Array.from(
			icon.querySelectorAll(
				'path, circle, rect, ellipse, polygon, polyline, line, text, use'
			)
		) ) {
			const computed = style( shape );
			const paint = [ computed.fill, computed.stroke ]
				.map( parseColor )
				.find( ( c ) => c && c.a > 0 );
			if ( paint ) {
				paints.push( paint );
			}
		}
	} else {
		const color = parseColor( style( icon ).color );
		if ( color ) {
			paints.push( color );
		}
	}
	if ( ! paints.length ) {
		return null;
	}
	return paints
		.map( ( paint ) => {
			const color = blend( paint, background );
			return {
				ratio: contrastRatio( color, background ),
				foreground: color,
				background,
				part: 'icon' as const,
			};
		} )
		.reduce( ( best, m ) => ( m.ratio > best.ratio ? m : best ) );
};

/**
 * Measurement for a non-text contrast candidate.
 *
 * @param el Field or icon-only control.
 * @return Measurement, or null when unknown.
 */
const measure = ( el: Element ): Measurement | null =>
	isTextField( el ) ? fieldContrast( el ) : iconContrast( el );

export const WCAG22_RULES: readonly CustomRule[] = [
	{
		id: 'accessus-focus-not-obscured',
		description:
			'A sticky or fixed bar can hide the focused element when keyboard users tab through the page; reserve its height with scroll-padding.',
		selector: '*',
		// Visual rule: aria-hidden content is still seen (hidden-content policy, constants.ts).
		excludeHidden: false,
		matches: ( el ) => {
			if (
				isExcluded( el ) ||
				! isPinned( el ) ||
				! isVisibleOnScreen( el ) ||
				isInert( el ) ||
				el.closest(
					'dialog, [role="dialog"], [role="alertdialog"], [aria-modal="true"]'
				)
			) {
				return false;
			}
			// Only the outermost pinned element.
			for (
				let node = el.parentElement;
				node;
				node = node.parentElement
			) {
				if ( isPinned( node ) ) {
					return false;
				}
			}
			return true;
		},
		evaluate: ( el ) => {
			const win = el.ownerDocument.defaultView!;
			const rect = el.getBoundingClientRect();
			const root = el.ownerDocument.documentElement;
			if (
				rect.width < win.innerWidth * 0.5 ||
				rect.height < 1 ||
				rect.height > win.innerHeight * 0.5 ||
				root.scrollHeight <= win.innerHeight + 1
			) {
				// Small widgets, full-screen overlays, or a page that doesn't scroll.
				return true;
			}
			const { edge, height, padding } = barMetrics( el );
			return ! edge || padding >= height - 1;
		},
		details: ( el ): IssueDetails => {
			const { edge, height, padding } = barMetrics( el );
			return {
				position: style( el ).position,
				edge: edge ?? '',
				height: `${ Math.round( height ) }px`,
				scroll_padding: `${ Math.round( padding ) }px`,
			};
		},
	},
	{
		id: 'accessus-non-text-contrast',
		description:
			'Form field boundaries and icon-only buttons need 3:1 contrast against what surrounds them (WCAG 1.4.11).',
		selector: 'input, select, textarea, button, [role="button"], a[href]',
		// Visual rule: aria-hidden content is still seen (hidden-content policy, constants.ts).
		excludeHidden: false,
		matches: ( el ) =>
			! isExcluded( el ) &&
			isVisibleOnScreen( el ) &&
			! isInert( el ) &&
			! el.hasAttribute( 'disabled' ) &&
			( isTextField( el ) ||
				( el.localName !== 'input' &&
					showsNoText( el ) &&
					!! iconOf( el ) ) ),
		evaluate: ( el ) => {
			// Without layout (no rendered size) nothing can be measured.
			const rect = el.getBoundingClientRect();
			if ( rect.width === 0 && rect.height === 0 ) {
				return true;
			}
			const result = measure( el );
			// Unknown (background images, gradients): not reported.
			return ! result || result.ratio >= NON_TEXT_CONTRAST;
		},
		details: ( el ) => {
			const result = measure( el );
			return result
				? {
						part: result.part,
						ratio: round( result.ratio ),
						foreground: toHex( result.foreground ),
						background: toHex( result.background ),
						required: NON_TEXT_CONTRAST,
					}
				: null;
		},
	},
];
