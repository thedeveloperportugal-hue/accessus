/**
 * Cancelling scans: a new save in the editor cancels the scan in progress.
 */

/**
 * Whether an error means the scan was cancelled, not that it failed.
 *
 * @param error Caught value.
 * @return True for AbortError.
 */
export function isAbortError( error: unknown ): boolean {
	return (
		typeof error === 'object' &&
		error !== null &&
		( error as { name?: unknown } ).name === 'AbortError'
	);
}

/**
 * The error a cancelled step rejects with.
 *
 * @param signal Aborted signal.
 * @return Its reason, or a new AbortError.
 */
export function abortError( signal: AbortSignal ): unknown {
	return (
		signal.reason ??
		new DOMException( 'The scan was cancelled.', 'AbortError' )
	);
}

/**
 * Settle with a promise, or reject as soon as the signal aborts. The promise
 * itself keeps running (axe-core can't be stopped), but its result is ignored.
 *
 * @param promise Work to wait for.
 * @param signal  Cancellation signal.
 * @return The promise's result.
 */
export function untilAborted< T >(
	promise: Promise< T >,
	signal?: AbortSignal
): Promise< T > {
	if ( ! signal ) {
		return promise;
	}
	if ( signal.aborted ) {
		promise.catch( () => {} );
		return Promise.reject( abortError( signal ) );
	}
	return new Promise< T >( ( resolve, reject ) => {
		const onAbort = () => reject( abortError( signal ) );
		signal.addEventListener( 'abort', onAbort, { once: true } );
		promise.then(
			( value ) => {
				signal.removeEventListener( 'abort', onAbort );
				resolve( value );
			},
			( error ) => {
				signal.removeEventListener( 'abort', onAbort );
				reject( error );
			}
		);
	} );
}
