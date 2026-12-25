/**
 * Values computed once per scan and shared by every element a rule checks,
 * such as the page's body text size. The engine clears the cache when each
 * scan starts, so a page that changes between scans is measured again.
 */

let cache = new WeakMap< Document, Map< string, unknown > >();

/**
 * A value for this scan of a document, computed on first use.
 *
 * @param doc     Document.
 * @param key     Name of the value.
 * @param compute Computes it.
 * @return The value.
 */
export function pageValue< T >(
	doc: Document,
	key: string,
	compute: () => T
): T {
	let values = cache.get( doc );
	if ( ! values ) {
		values = new Map();
		cache.set( doc, values );
	}
	if ( ! values.has( key ) ) {
		values.set( key, compute() );
	}
	return values.get( key ) as T;
}

/** Forget every value. Called when a scan starts. */
export function clearPageCache(): void {
	cache = new WeakMap();
}
