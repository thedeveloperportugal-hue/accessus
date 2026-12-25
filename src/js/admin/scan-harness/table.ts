/**
 * Renders scan outcomes as a raw issues table.
 *
 * Snippets are HTML copied from the scanned page, so everything is written with
 * textContent, never innerHTML.
 */

/**
 * WordPress dependencies
 */
import { __, _n, sprintf } from '@wordpress/i18n';

/**
 * Internal dependencies
 */
import { blockedText } from '../../scanner/scan';
import type { ScanOutcome } from '../../scanner/scan';
import { confidenceLabel, severityLabel } from '../../shared/labels';

export { confidenceLabel, severityLabel };

function element< K extends keyof HTMLElementTagNameMap >(
	doc: Document,
	tag: K,
	text?: string
): HTMLElementTagNameMap[ K ] {
	const el = doc.createElement( tag );
	if ( text !== undefined ) {
		el.textContent = text;
	}
	return el;
}

/**
 * Details as "key: value" pairs ("ratio: 2.32; foreground: #999999").
 *
 * @param details Issue details.
 * @return Text, or "—" when there are none.
 */
export function detailsText(
	details?: Record< string, string | number >
): string {
	const entries = Object.entries( details ?? {} );
	return entries.length
		? entries
				.map( ( [ key, value ] ) => `${ key }: ${ value }` )
				.join( '; ' )
		: '—';
}

/**
 * One-sentence summary of what changed.
 *
 * @param outcome Scan outcome.
 * @return Text.
 */
export function summaryText( outcome: ScanOutcome ): string {
	const { summary } = outcome;
	return sprintf(
		/* translators: 1: issues found, 2: new, 3: still present, 4: reopened, 5: resolved. */
		_n(
			'Found %1$d issue: %2$d new, %3$d still present, %4$d reopened. %5$d resolved since the last scan.',
			'Found %1$d issues: %2$d new, %3$d still present, %4$d reopened. %5$d resolved since the last scan.',
			outcome.found,
			'accessus'
		),
		outcome.found,
		summary.new,
		summary.still_present,
		summary.reopened,
		summary.resolved
	);
}

/**
 * Replace the container's content with the outcome.
 *
 * @param container Results container.
 * @param outcome   Scan outcome.
 * @return The results heading, for moving focus.
 */
export function renderOutcome(
	container: HTMLElement,
	outcome: ScanOutcome
): HTMLElement {
	const doc = container.ownerDocument;
	container.replaceChildren();

	const heading = element(
		doc,
		'h2',
		sprintf(
			/* translators: 1: URL, 2: viewport name. */
			__( 'Results for %1$s (%2$s)', 'accessus' ),
			outcome.url,
			outcome.viewport === 'mobile'
				? __( 'mobile', 'accessus' )
				: __( 'desktop', 'accessus' )
		)
	);
	heading.tabIndex = -1;
	container.append( heading, element( doc, 'p', summaryText( outcome ) ) );

	if ( outcome.blocked.length ) {
		container.append( element( doc, 'p', blockedText( outcome.blocked ) ) );
	}

	const { summary } = outcome;
	if ( summary.skipped_unknown_rules || summary.fingerprint_mismatches ) {
		container.append(
			element(
				doc,
				'p',
				sprintf(
					/* translators: 1: number of issues, 2: number of issues. */
					__(
						'Diagnostics: %1$d issues for unknown rules skipped; %2$d fingerprints differed between the browser and the server.',
						'accessus'
					),
					summary.skipped_unknown_rules,
					summary.fingerprint_mismatches
				)
			)
		);
	}

	if ( ! outcome.issues.length ) {
		container.append(
			element(
				doc,
				'p',
				__( 'No stored issues for this page and viewport.', 'accessus' )
			)
		);
		return heading;
	}

	const table = element( doc, 'table' );
	table.className = 'widefat striped';
	table.append(
		element(
			doc,
			'caption',
			outcome.total > outcome.issues.length
				? sprintf(
						/* translators: 1: number shown, 2: total number. */
						__( 'Stored issues (first %1$d of %2$d)', 'accessus' ),
						outcome.issues.length,
						outcome.total
					)
				: __( 'Stored issues', 'accessus' )
		)
	);

	const head = element( doc, 'thead' );
	const headRow = element( doc, 'tr' );
	for ( const label of [
		__( 'Rule', 'accessus' ),
		__( 'Type', 'accessus' ),
		__( 'Severity', 'accessus' ),
		__( 'Confidence', 'accessus' ),
		__( 'State', 'accessus' ),
		__( 'Landmark', 'accessus' ),
		__( 'Selector', 'accessus' ),
		__( 'Details', 'accessus' ),
		__( 'Snippet', 'accessus' ),
	] ) {
		const th = element( doc, 'th', label );
		th.scope = 'col';
		headRow.append( th );
	}
	head.append( headRow );

	const body = element( doc, 'tbody' );
	for ( const issue of outcome.issues ) {
		const row = element( doc, 'tr' );
		row.dataset.ruleId = issue.rule_id;
		row.dataset.state = issue.state;
		row.dataset.selector = issue.selector;
		const rule = element( doc, 'th', issue.rule_id );
		rule.scope = 'row';
		const snippet = element( doc, 'td' );
		snippet.append( element( doc, 'code', issue.snippet ) );
		row.append(
			rule,
			element( doc, 'td', issue.type ),
			element( doc, 'td', severityLabel( issue.severity ) ),
			element( doc, 'td', confidenceLabel( issue.confidence ) ),
			element( doc, 'td', issue.state ),
			element( doc, 'td', issue.landmark || '—' ),
			element( doc, 'td', issue.selector ),
			element( doc, 'td', detailsText( issue.details ) ),
			snippet
		);
		body.append( row );
	}

	table.append( head, body );
	container.append( table );
	return heading;
}

/**
 * Replace the container's content with an error.
 *
 * @param container Results container.
 * @param message   Error message.
 */
export function renderError( container: HTMLElement, message: string ): void {
	const doc = container.ownerDocument;
	const notice = element( doc, 'div' );
	notice.className = 'notice notice-error inline';
	notice.append( element( doc, 'p', message ) );
	container.replaceChildren( notice );
}
