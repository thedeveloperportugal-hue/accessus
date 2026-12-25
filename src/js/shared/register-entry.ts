/**
 * Records that a bundle loaded, under window.accessus.entries.
 *
 * Lets end-to-end tests and the asset loader's checks confirm which entries are
 * on a page without depending on each entry's internals.
 *
 * @param name Entry name, e.g. 'editor'.
 */
export default function registerEntry( name: string ): void {
	const globals = window as unknown as {
		accessus?: { entries?: Record< string, boolean > };
	};
	globals.accessus = globals.accessus || {};
	globals.accessus.entries = globals.accessus.entries || {};
	globals.accessus.entries[ name ] = true;
}
