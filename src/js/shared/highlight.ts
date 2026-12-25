/**
 * Links to the front-end highlighter (M1-19), shared by the editor's "View on
 * page" and the highlighter itself (Frontend\Highlighter::PARAM).
 */

/** Query parameter with the issue to open on. */
export const HIGHLIGHT_PARAM = 'a11y_highlight';

/**
 * A page URL that opens the highlighter on one issue.
 *
 * @param pageUrl Page URL.
 * @param issueId Issue ID.
 * @return URL, or '' when the page URL isn't one.
 */
export function highlightUrl( pageUrl: string, issueId: number ): string {
	let url: URL;
	try {
		url = new URL( pageUrl );
	} catch {
		return '';
	}
	url.searchParams.set( HIGHLIGHT_PARAM, String( issueId ) );
	url.hash = '';
	return url.toString();
}
