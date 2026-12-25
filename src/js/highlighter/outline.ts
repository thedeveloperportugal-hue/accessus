/**
 * The outline around the current issue's element: a 3px dark outline with a
 * white outer ring, so it shows on light and dark backgrounds, drawn as an
 * overlay so the page's own styles are never changed. In forced-colors mode
 * the system highlight color is used.
 */

export class Outline {
	private readonly doc: Document;

	private readonly box: HTMLDivElement;

	private target: Element | null = null;

	private frame = 0;

	/** Follows the page's layout (it changes when the panel makes room). */
	private resizer: ResizeObserver | null = null;

	private readonly update = () => {
		cancelAnimationFrame( this.frame );
		this.frame = requestAnimationFrame( () => this.place() );
	};

	constructor( doc: Document ) {
		this.doc = doc;
		this.box = doc.createElement( 'div' );
		this.box.className = 'accessus-hl-outline';
		this.box.setAttribute( 'data-accessus-ui', '' );
		this.box.setAttribute( 'aria-hidden', 'true' );
		this.box.hidden = true;
	}

	/**
	 * Outline an element and scroll it into view, or remove the outline.
	 *
	 * @param target Element, or null.
	 */
	show( target: Element | null ): void {
		this.target = target;
		const win = this.doc.defaultView;
		if ( ! target || ! win ) {
			this.box.hidden = true;
			win?.removeEventListener( 'scroll', this.update, true );
			win?.removeEventListener( 'resize', this.update );
			this.resizer?.disconnect();
			this.resizer = null;
			return;
		}
		if ( ! this.box.isConnected ) {
			this.doc.body.append( this.box );
		}
		const reduce = win.matchMedia?.(
			'(prefers-reduced-motion: reduce)'
		).matches;
		// On narrow screens the panel covers the bottom half: keep the
		// element in the top half.
		const narrow = win.matchMedia?.( '(max-width: 600px)' ).matches;
		target.scrollIntoView( {
			block: narrow ? 'start' : 'center',
			inline: 'nearest',
			behavior: reduce ? 'auto' : 'smooth',
		} );
		win.addEventListener( 'scroll', this.update, true );
		win.addEventListener( 'resize', this.update );
		if ( win.ResizeObserver && ! this.resizer ) {
			this.resizer = new win.ResizeObserver( this.update );
			this.resizer.observe( this.doc.documentElement );
		}
		this.place();
	}

	/** The outlined element. */
	get current(): Element | null {
		return this.target;
	}

	/** Remove the outline and its listeners. */
	remove(): void {
		this.show( null );
		this.box.remove();
	}

	/**
	 * Put the box over the element, in page coordinates.
	 */
	private place(): void {
		const win = this.doc.defaultView;
		if ( ! this.target || ! win ) {
			return;
		}
		const rect = this.target.getBoundingClientRect();
		this.box.hidden = rect.width === 0 && rect.height === 0;
		Object.assign( this.box.style, {
			top: `${ rect.top + win.scrollY }px`,
			left: `${ rect.left + win.scrollX }px`,
			width: `${ rect.width }px`,
			height: `${ rect.height }px`,
		} );
	}
}
