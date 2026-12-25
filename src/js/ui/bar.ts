/**
 * The top bar on narrow screens (Admin\Navigation): the sections fold behind
 * a Menu button, which Escape closes. Without JavaScript the button stays
 * hidden and the sections wrap instead.
 *
 * The bar sticks below WordPress's toolbar, so the page's scroll padding is
 * kept at its lower edge: an element that gets focus is scrolled clear of it
 * (WCAG 2.4.11).
 *
 * And two small helpers of the plugin's server-rendered screens: a button
 * that copies a text box (`data-copy`, the box's id), and a confirmation
 * before a button whose action can't be undone (`data-confirm`).
 */

/** Width at and below which the sections fold (WordPress's mobile admin). */
const NARROW = '(max-width: 782px)';

/** Space kept between the bar and a focused element, in pixels. */
const GAP = 12;

/**
 * Keep the page's scroll padding at the stuck bar's lower edge.
 *
 * @param bar The bar.
 */
export function keepClearOfBar( bar: HTMLElement ): void {
	const root = bar.ownerDocument.documentElement;
	const update = (): void => {
		const view = bar.ownerDocument.defaultView;
		const top = parseFloat( view?.getComputedStyle( bar ).top ?? '' ) || 0;
		root.style.scrollPaddingTop = `${ Math.ceil(
			top + bar.offsetHeight + GAP
		) }px`;
	};
	update();
	if ( 'ResizeObserver' in window ) {
		new ResizeObserver( update ).observe( bar );
	}
	window.addEventListener( 'resize', update );
}

/**
 * Wire the Menu button.
 *
 * @param doc Document.
 * @return Whether there was a bar.
 */
export function initBar( doc: Document = document ): boolean {
	const bar = doc.querySelector< HTMLElement >( '.accessus-bar' );
	const toggle = bar?.querySelector< HTMLButtonElement >(
		'.accessus-bar__toggle'
	);
	if ( ! bar || ! toggle ) {
		return false;
	}
	bar.classList.add( 'has-js' );
	toggle.hidden = false;

	const set = ( open: boolean ): void => {
		bar.classList.toggle( 'is-open', open );
		toggle.setAttribute( 'aria-expanded', open ? 'true' : 'false' );
	};
	toggle.addEventListener( 'click', () =>
		set( ! bar.classList.contains( 'is-open' ) )
	);
	bar.addEventListener( 'keydown', ( event ) => {
		if ( 'Escape' === event.key && bar.classList.contains( 'is-open' ) ) {
			set( false );
			toggle.focus();
		}
	} );
	const narrow = window.matchMedia?.( NARROW );
	narrow?.addEventListener?.( 'change', () => set( false ) );
	keepClearOfBar( bar );
	return true;
}

/**
 * Wire the copy buttons and the confirmations.
 *
 * @param doc Document.
 */
export function initHelpers( doc: Document = document ): void {
	doc.querySelectorAll< HTMLButtonElement >( 'button[data-copy]' ).forEach(
		( button ) => {
			const box = doc.getElementById( button.dataset.copy ?? '' );
			if (
				! ( box instanceof HTMLTextAreaElement ) ||
				! navigator.clipboard
			) {
				return;
			}
			const label = button.textContent ?? '';
			button.hidden = false;
			button.addEventListener( 'click', () => {
				navigator.clipboard.writeText( box.value ).then(
					() => {
						button.textContent = button.dataset.copied ?? label;
						window.setTimeout( () => {
							button.textContent = label;
						}, 2000 );
					},
					() => {
						box.select();
					}
				);
			} );
		}
	);
	doc.querySelectorAll< HTMLButtonElement >( 'button[data-confirm]' ).forEach(
		( button ) => {
			button.addEventListener( 'click', ( event ) => {
				// eslint-disable-next-line no-alert -- A plain confirmation before deleting.
				if ( ! window.confirm( button.dataset.confirm ?? '' ) ) {
					event.preventDefault();
				}
			} );
		}
	);
}

/**
 * The theme switch in the bar (Admin\Theme): without JavaScript it's a form
 * that saves and reloads; with it, the theme changes at once and is saved
 * through admin-ajax.php. If saving fails, the page keeps the new theme and
 * the next page shows the saved one.
 *
 * @param doc Document.
 * @return Whether there was a switch.
 */
export function initTheme( doc: Document = document ): boolean {
	const form = doc.querySelector< HTMLFormElement >( '.accessus-theme' );
	const button = form?.querySelector< HTMLButtonElement >( 'button' );
	const input = form?.querySelector< HTMLInputElement >(
		'input[name="theme"]'
	);
	if ( ! form || ! button || ! input ) {
		return false;
	}
	form.addEventListener( 'submit', ( event ) => {
		event.preventDefault();
		const theme = 'light' === input.value ? 'light' : 'dark';
		const body = doc.body;
		body.classList.remove( 'accessus-theme-dark', 'accessus-theme-light' );
		body.classList.add( `accessus-theme-${ theme }` );
		button.setAttribute(
			'aria-pressed',
			'dark' === theme ? 'true' : 'false'
		);
		const data = new FormData( form );
		input.value = 'dark' === theme ? 'light' : 'dark';
		// getAttribute: the field named "action" hides the form's own property.
		const url = ( form.getAttribute( 'action' ) ?? '' ).replace(
			/admin-post\.php$/,
			'admin-ajax.php'
		);
		if ( 'function' === typeof fetch ) {
			fetch( url, {
				method: 'POST',
				body: data,
				credentials: 'same-origin',
			} ).catch( () => undefined );
		}
	} );
	return true;
}
