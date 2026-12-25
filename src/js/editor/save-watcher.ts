/**
 * Calls back once a post save has finished: the post itself, then any meta
 * boxes (which can change what the page shows). Autosaves, including the
 * autosave behind "Preview", and failed saves are ignored.
 */

/** Save state read from the editor stores. */
export interface SaveState {
	/** core/editor isSavingPost(): true during saves and autosaves. */
	saving: boolean;
	/** core/editor isAutosavingPost(). */
	autosaving: boolean;
	/** core/editor didPostSaveRequestSucceed(). */
	succeeded: boolean;
	/** core/edit-post isSavingMetaBoxes(), false where it doesn't exist. */
	savingMetaBoxes: boolean;
}

/**
 * Wait after a save before calling back. Meta boxes start saving in the store
 * update after the post save ends, so this gives them time to start.
 */
export const SETTLE_MS = 300;

/**
 * Watch the editor for completed saves.
 *
 * @param subscribe Store subscription (wp.data.subscribe).
 * @param read      Reads the current save state.
 * @param onSaved   Called once per completed save.
 * @param settleMs  Wait before calling back.
 * @return Stops watching.
 */
export function watchSaves(
	subscribe: ( listener: () => void ) => () => void,
	read: () => SaveState,
	onSaved: () => void,
	settleMs: number = SETTLE_MS
): () => void {
	let previous = read();
	let pending = false;
	let timer: ReturnType< typeof setTimeout > | undefined;

	const busy = ( state: SaveState ) => state.saving || state.savingMetaBoxes;

	const settle = () => {
		timer = undefined;
		// Still saving (meta boxes started, or another save): the next idle
		// update schedules this again.
		if ( pending && ! busy( read() ) ) {
			pending = false;
			onSaved();
		}
	};

	const unsubscribe = subscribe( () => {
		const current = read();
		if (
			previous.saving &&
			! current.saving &&
			! previous.autosaving &&
			current.succeeded
		) {
			pending = true;
		}
		previous = current;
		if ( pending && ! busy( current ) && timer === undefined ) {
			timer = setTimeout( settle, settleMs );
		}
	} );

	return () => {
		unsubscribe();
		if ( timer !== undefined ) {
			clearTimeout( timer );
		}
	};
}
