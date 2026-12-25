/**
 * Color math for contrast rules: parsing computed CSS colors, alpha blending
 * and the WCAG contrast ratio.
 */

export interface Rgba {
	r: number;
	g: number;
	b: number;
	a: number;
}

const WHITE: Rgba = { r: 255, g: 255, b: 255, a: 1 };

/**
 * Parse a computed CSS color ("rgb(…)", "rgba(…)", "#rgb", "#rrggbb", "transparent").
 *
 * @param value CSS color.
 * @return Color, or null when it can't be parsed (e.g. "currentcolor").
 */
export function parseColor( value: string | null | undefined ): Rgba | null {
	const text = ( value ?? '' ).trim().toLowerCase();
	if ( text === 'transparent' ) {
		return { r: 0, g: 0, b: 0, a: 0 };
	}
	const rgb = text.match(
		/^rgba?\(\s*([\d.]+)[\s,]+([\d.]+)[\s,]+([\d.]+)(?:\s*[,/]\s*([\d.]+%?))?\s*\)$/
	);
	if ( rgb ) {
		const alpha = rgb[ 4 ] ?? '1';
		return {
			r: Number( rgb[ 1 ] ),
			g: Number( rgb[ 2 ] ),
			b: Number( rgb[ 3 ] ),
			a: alpha.endsWith( '%' )
				? parseFloat( alpha ) / 100
				: Number( alpha ),
		};
	}
	const hex = text.match( /^#([0-9a-f]{3}|[0-9a-f]{6})$/ );
	if ( hex ) {
		const digits =
			hex[ 1 ].length === 3
				? hex[ 1 ]
						.split( '' )
						.map( ( d ) => d + d )
						.join( '' )
				: hex[ 1 ];
		return {
			r: parseInt( digits.slice( 0, 2 ), 16 ),
			g: parseInt( digits.slice( 2, 4 ), 16 ),
			b: parseInt( digits.slice( 4, 6 ), 16 ),
			a: 1,
		};
	}
	return null;
}

/**
 * A color drawn over a background.
 *
 * @param top    Color on top (may be translucent).
 * @param bottom Opaque background.
 * @return Opaque result.
 */
export function blend( top: Rgba, bottom: Rgba ): Rgba {
	const a = top.a;
	return {
		r: Math.round( top.r * a + bottom.r * ( 1 - a ) ),
		g: Math.round( top.g * a + bottom.g * ( 1 - a ) ),
		b: Math.round( top.b * a + bottom.b * ( 1 - a ) ),
		a: 1,
	};
}

const channel = ( value: number ) => {
	const c = value / 255;
	return c <= 0.04045 ? c / 12.92 : Math.pow( ( c + 0.055 ) / 1.055, 2.4 );
};

/**
 * WCAG relative luminance.
 *
 * @param color Opaque color.
 * @return 0 (black) to 1 (white).
 */
export function luminance( color: Rgba ): number {
	return (
		0.2126 * channel( color.r ) +
		0.7152 * channel( color.g ) +
		0.0722 * channel( color.b )
	);
}

/**
 * WCAG contrast ratio between two opaque colors.
 *
 * @param a Color.
 * @param b Color.
 * @return 1 to 21.
 */
export function contrastRatio( a: Rgba, b: Rgba ): number {
	const [ light, dark ] = [ luminance( a ), luminance( b ) ].sort(
		( x, y ) => y - x
	);
	return ( light + 0.05 ) / ( dark + 0.05 );
}

/**
 * Hex form for reports ("#7f7f7f").
 *
 * @param color Color.
 * @return Hex string.
 */
export function toHex( color: Rgba ): string {
	return `#${ [ color.r, color.g, color.b ]
		.map( ( v ) => Math.round( v ).toString( 16 ).padStart( 2, '0' ) )
		.join( '' ) }`;
}

/**
 * The opaque background behind an element: its own and its ancestors'
 * background colors blended down to white. Null when a background image or
 * gradient is involved, because the color behind is then unknown.
 *
 * @param el Element.
 * @return Background, or null when it can't be determined.
 */
export function effectiveBackground( el: Element ): Rgba | null {
	const win = el.ownerDocument.defaultView;
	const layers: Rgba[] = [];
	for ( let node: Element | null = el; node; node = node.parentElement ) {
		const style = win?.getComputedStyle( node );
		if ( ! style ) {
			break;
		}
		if ( style.backgroundImage && style.backgroundImage !== 'none' ) {
			return null;
		}
		const color = parseColor( style.backgroundColor );
		if ( color && color.a > 0 ) {
			layers.push( color );
			if ( color.a >= 1 ) {
				break;
			}
		}
	}
	return layers.reduceRight(
		( below, layer ) => blend( layer, below ),
		WHITE
	);
}
