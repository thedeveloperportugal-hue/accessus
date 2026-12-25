/**
 * Notices from WordPress and other plugins, folded away on the plugin's
 * screens (Admin\Navigation): WordPress moves them into the box after the top
 * bar (its `.wp-header-end`), and the bar's Notices button shows how many
 * there are and opens or closes the box. Whether it's open is remembered in
 * this browser.
 *
 * The plugin's own notices, inside the screen (`.wrap`), are marked inline
 * before WordPress moves the others, so they stay where they are. This runs
 * from the footer, before WordPress's ready handlers.
 */

const STORE_KEY = 'accessus.notices.open';

/** Notices WordPress would move (wp-admin/js/common.js), inside a screen. */
const MOVED_IN_SCREEN = '.wrap div.notice, .wrap div.updated, .wrap div.error';

/**
 * Whether the box was left open.
 *
 * @return True when it was.
 */
function remembered(): boolean {
	try {
		return '1' === window.localStorage.getItem( STORE_KEY );
	} catch {
		return false;
	}
}

/**
 * Remember whether the box is open.
 *
 * @param open Whether it is.
 */
function remember( open: boolean ): void {
	try {
		window.localStorage.setItem( STORE_KEY, open ? '1' : '0' );
	} catch {
		// Storage is off: the box just starts closed next time.
	}
}

/**
 * Whether a notice is shown (dismissed ones are hidden, not removed).
 *
 * @param el Notice.
 * @return True when shown.
 */
function shown( el: Element ): boolean {
	return (
		el instanceof HTMLElement &&
		! el.hidden &&
		! el.classList.contains( 'hidden' ) &&
		'none' !== el.style.display
	);
}

/**
 * Keep the plugin's own notices in the screen.
 *
 * @param doc Document.
 */
export function keepOwnNotices( doc: Document = document ): void {
	doc.querySelectorAll( MOVED_IN_SCREEN ).forEach( ( el ) => {
		el.classList.add( 'inline' );
	} );
}

/**
 * Fold the notices into the box and wire the button.
 *
 * @param doc Document.
 * @return Whether there was a box to fold them into.
 */
export function foldNotices( doc: Document = document ): boolean {
	const box = doc.getElementById( 'accessus-notices' );
	const button = doc.querySelector< HTMLButtonElement >(
		'.accessus-bar__notices'
	);
	if ( ! box || ! button ) {
		return false;
	}
	const count = button.querySelector( '.accessus-bar__count' );
	let open = remembered();

	// Core's update nag is inline, so WordPress leaves it at the top: fold it too.
	doc.querySelectorAll( '#wpbody-content > .update-nag' ).forEach( ( el ) =>
		box.appendChild( el )
	);

	const update = (): void => {
		const notices = Array.from( box.children ).filter(
			( el ) =>
				! el.classList.contains( 'wp-header-end' ) &&
				! el.classList.contains( 'accessus-notices__intro' ) &&
				shown( el )
		);
		const error = notices.some(
			( el ) =>
				el.classList.contains( 'notice-error' ) ||
				el.classList.contains( 'error' )
		);
		if ( count ) {
			count.textContent = String( notices.length );
		}
		button.hidden = 0 === notices.length;
		button.classList.toggle( 'has-error', error );
		const hide = ! open || 0 === notices.length;
		if ( box.hidden !== hide ) {
			box.hidden = hide;
		}
		button.setAttribute(
			'aria-expanded',
			open && notices.length > 0 ? 'true' : 'false'
		);
	};

	button.addEventListener( 'click', () => {
		open = ! open;
		remember( open );
		update();
	} );
	if ( 'MutationObserver' in window ) {
		new MutationObserver( update ).observe( box, {
			childList: true,
			subtree: true,
			attributes: true,
			attributeFilter: [ 'class', 'style', 'hidden' ],
		} );
	}
	update();
	window.addEventListener( 'load', update );
	return true;
}
