/**
 * Sidebar content (M1-08): a status card (passed-checks score, problems, needs
 * review), then issues grouped by rule. Each group expands to the rule's
 * plain-language copy and its issues, with the HTML of each one.
 *
 * Headings: the sidebar title is h2; sections are h3; rule groups are h4
 * containing their expand button.
 */

/**
 * WordPress dependencies
 */
import {
	Button,
	ExternalLink,
	Notice,
	Spinner,
	VisuallyHidden,
} from '@wordpress/components';
import { useId, useState } from '@wordpress/element';
import { __, _n, sprintf } from '@wordpress/i18n';

/**
 * Internal dependencies
 */
import { RULE_COPY } from '../rules/copy.generated';
import type { RuleCopy } from '../rules/copy.generated';
import { blockedText } from '../scanner/scan';
import type { StoredIssue } from '../scanner/scan';
import { highlightUrl } from '../shared/highlight';
import { severityLabel } from '../shared/labels';
import type { IssueCounts, PageResult, ScanState } from './controller';

export const NO_ISSUES = __(
	'No issues found. Automated checks can’t confirm full conformance.',
	'accessus'
);

/** Issues of one rule. */
export interface RuleGroup {
	ruleId: string;
	/** Most severe issue's severity (1 critical … 4 low). */
	severity: number;
	/** True when every issue needs review (none is a confirmed problem). */
	needsReview: boolean;
	issues: StoredIssue[];
}

/**
 * Issues grouped by rule: problems before needs-review groups, then by
 * severity, then by count.
 *
 * @param issues Stored issues.
 * @return Groups.
 */
export function groupByRule( issues: StoredIssue[] ): RuleGroup[] {
	const groups = new Map< string, RuleGroup >();
	for ( const issue of issues ) {
		const group = groups.get( issue.rule_id ) ?? {
			ruleId: issue.rule_id,
			severity: issue.severity,
			needsReview: true,
			issues: [],
		};
		group.issues.push( issue );
		group.severity = Math.min( group.severity, issue.severity );
		group.needsReview = group.needsReview && issue.type !== 'violation';
		groups.set( issue.rule_id, group );
	}
	return [ ...groups.values() ].sort(
		( a, b ) =>
			Number( a.needsReview ) - Number( b.needsReview ) ||
			a.severity - b.severity ||
			b.issues.length - a.issues.length ||
			a.ruleId.localeCompare( b.ruleId )
	);
}

/**
 * Copy for a rule, with a fallback for rules the bundle doesn't know (a newer
 * server with an older cached script).
 *
 * @param ruleId Rule ID.
 * @return Copy.
 */
export function copyFor( ruleId: string ): RuleCopy {
	return (
		RULE_COPY[ ruleId ]?.() ?? {
			title: ruleId,
			summary: ( count: number ) =>
				sprintf(
					/* translators: %d: number of issues. */
					_n( '%d issue.', '%d issues.', count, 'accessus' ),
					count
				),
			why: '',
			fix: '',
			fixWordPress: '',
			references: [],
			draft: true,
		}
	);
}

/**
 * Problems and needs-review counts as one sentence.
 *
 * @param counts Counts.
 * @return Text.
 */
export function countsText( counts: IssueCounts ): string {
	return sprintf(
		/* translators: 1: number of problems, 2: number of issues that need review. */
		__( '%1$s, %2$s.', 'accessus' ),
		sprintf(
			/* translators: %d: number of problems. */
			_n( '%d problem', '%d problems', counts.problems, 'accessus' ),
			counts.problems
		),
		sprintf(
			/* translators: %d: number of issues that need review. */
			_n(
				'%d needs review',
				'%d need review',
				counts.needsReview,
				'accessus'
			),
			counts.needsReview
		)
	);
}

/**
 * The text announced in the polite live region: progress while scanning, and
 * the counts when a scan finishes. Results loaded on open aren't announced.
 *
 * @param state Scan state.
 * @return Text, empty when there is nothing to announce.
 */
export function statusText( state: ScanState ): string {
	switch ( state.status ) {
		case 'scanning':
			return state.message;
		case 'done':
			if ( state.result.source !== 'scan' ) {
				return '';
			}
			return state.result.total === 0
				? sprintf(
						/* translators: %s: "No issues found…" message. */
						__( 'Scan complete. %s', 'accessus' ),
						NO_ISSUES
					)
				: sprintf(
						/* translators: %s: problems and needs-review counts. */
						__( 'Scan complete: %s', 'accessus' ),
						countsText( state.result.counts )
					);
		case 'error':
			return __( 'The scan failed.', 'accessus' );
		default:
			return '';
	}
}

/**
 * Passed-checks score as text.
 *
 * @param result Page result.
 * @return "92%", or "—" when nothing was checked.
 */
export function scoreText( result: PageResult ): string {
	const score = result.score?.score;
	return typeof score === 'number'
		? sprintf(
				/* translators: %d: percentage of checks passed. */
				__( '%d%%', 'accessus' ),
				score
			)
		: '—';
}

/**
 * When results were stored, for display.
 *
 * @param iso RFC 3339 date.
 * @return Local date and time.
 */
function scannedAtText( iso: string ): string {
	const date = new Date( iso );
	return Number.isNaN( date.getTime() ) ? iso : date.toLocaleString();
}

/**
 * Status card: score, counts and when the page was scanned.
 *
 * @param props        Props.
 * @param props.result Page result.
 * @return Element.
 */
function StatusCard( { result }: { result: PageResult } ) {
	const score = result.score;
	return (
		<div className="accessus-status">
			<h3 className="accessus-heading">{ __( 'Status', 'accessus' ) }</h3>
			<dl className="accessus-status__stats">
				<div>
					<dt>{ __( 'Passed checks', 'accessus' ) }</dt>
					<dd className="accessus-status__score">
						{ scoreText( result ) }
						{ score && score.applicable > 0 && (
							<span className="accessus-status__detail">
								{ sprintf(
									/* translators: 1: checks passed, 2: checks that applied. */
									__( '%1$d of %2$d', 'accessus' ),
									score.passed,
									score.applicable
								) }
							</span>
						) }
					</dd>
				</div>
				<div>
					<dt>{ __( 'Problems', 'accessus' ) }</dt>
					<dd>{ result.counts.problems }</dd>
				</div>
				<div>
					<dt>{ __( 'Needs review', 'accessus' ) }</dt>
					<dd>{ result.counts.needsReview }</dd>
				</div>
			</dl>
			{ result.preview && (
				<p className="accessus-status__preview">
					{ __(
						'Draft preview: these results stay out of site-wide reports until you publish.',
						'accessus'
					) }
				</p>
			) }
			{ !! result.blocked?.length && (
				<p className="accessus-status__blocked">
					{ blockedText( result.blocked ) }
				</p>
			) }
			{ result.scannedAt && (
				<p className="accessus-status__time">
					{ sprintf(
						/* translators: %s: date and time. */
						__( 'Last scanned %s', 'accessus' ),
						scannedAtText( result.scannedAt )
					) }
				</p>
			) }
		</div>
	);
}

/**
 * One issue: where it is, measured values, and its HTML (collapsed).
 *
 * @param props         Props.
 * @param props.issue   Issue.
 * @param props.number  Position in the group, from 1.
 * @param props.pageUrl The page, for "View on page".
 * @return Element.
 */
function IssueItem( {
	issue,
	number,
	pageUrl,
}: {
	issue: StoredIssue;
	number: number;
	pageUrl?: string;
} ) {
	const [ showCode, setShowCode ] = useState( false );
	const codeId = useId();
	const details = Object.entries( issue.details ?? {} );
	const viewUrl = pageUrl ? highlightUrl( pageUrl, issue.id ) : '';
	return (
		<li className="accessus-issue">
			<p className="accessus-issue__where">
				{ issue.type === 'needs-review' && (
					<span className="accessus-badge is-review">
						{ __( 'Needs review', 'accessus' ) }
					</span>
				) }{ ' ' }
				{ issue.fix_available && (
					<span className="accessus-badge">
						{ __( 'Fix available', 'accessus' ) }
					</span>
				) }{ ' ' }
				<code>{ issue.selector }</code>
			</p>
			{ details.length > 0 && (
				<dl className="accessus-issue__details">
					{ details.map( ( [ key, value ] ) => (
						<div key={ key }>
							<dt>{ key.replace( /_/g, ' ' ) }</dt>
							<dd>{ String( value ) }</dd>
						</div>
					) ) }
				</dl>
			) }
			{ viewUrl && (
				<p className="accessus-issue__view">
					<ExternalLink href={ viewUrl }>
						{ __( 'View on page', 'accessus' ) }
						<VisuallyHidden>
							{ sprintf(
								/* translators: %d: issue number in the list. */
								__( 'for issue %d', 'accessus' ),
								number
							) }
						</VisuallyHidden>
					</ExternalLink>
				</p>
			) }
			<Button
				variant="link"
				aria-expanded={ showCode }
				aria-controls={ codeId }
				onClick={ () => setShowCode( ! showCode ) }
			>
				{ showCode
					? __( 'Hide code', 'accessus' )
					: __( 'Show code', 'accessus' ) }
				<VisuallyHidden>
					{ sprintf(
						/* translators: %d: issue number in the list. */
						__( 'for issue %d', 'accessus' ),
						number
					) }
				</VisuallyHidden>
			</Button>
			<figure
				id={ codeId }
				className="accessus-code"
				hidden={ ! showCode }
			>
				<figcaption>
					{ sprintf(
						/* translators: %d: issue number in the list. */
						__( 'HTML of issue %d', 'accessus' ),
						number
					) }
				</figcaption>
				{ /* Scrollable, so reachable by keyboard. */ }
				{  }
				<pre tabIndex={ 0 }>
					<code>{ issue.snippet }</code>
				</pre>
			</figure>
		</li>
	);
}

/**
 * One rule's issues: a heading with an expand button, then the rule's copy and
 * the issues.
 *
 * @param props         Props.
 * @param props.group   Group.
 * @param props.pageUrl The page, for "View on page".
 * @return Element.
 */
function RuleGroupItem( {
	group,
	pageUrl,
}: {
	group: RuleGroup;
	pageUrl?: string;
} ) {
	const [ open, setOpen ] = useState( false );
	const bodyId = useId();
	const copy = copyFor( group.ruleId );
	const count = group.issues.length;
	return (
		<li className="accessus-group">
			<h4 className="accessus-group__heading">
				<Button
					className="accessus-group__toggle"
					aria-expanded={ open }
					aria-controls={ bodyId }
					onClick={ () => setOpen( ! open ) }
					icon={ open ? 'arrow-down-alt2' : 'arrow-right-alt2' }
				>
					<span className="accessus-group__title">
						{ copy.title }
					</span>
					<span className="accessus-group__meta">
						<span
							className={ `accessus-badge is-severity-${ group.severity }` }
						>
							{ group.needsReview
								? __( 'Needs review', 'accessus' )
								: severityLabel( group.severity ) }
						</span>{ ' ' }
						<span className="accessus-group__count">
							{ sprintf(
								/* translators: %d: number of issues. */
								_n(
									'%d issue',
									'%d issues',
									count,
									'accessus'
								),
								count
							) }
						</span>
					</span>
				</Button>
			</h4>
			<div
				id={ bodyId }
				className="accessus-group__body"
				hidden={ ! open }
			>
				<p>{ copy.summary( count ) }</p>
				{ copy.why && (
					<>
						<h5>{ __( 'Why it matters', 'accessus' ) }</h5>
						<p>{ copy.why }</p>
					</>
				) }
				{ copy.fix && (
					<>
						<h5>{ __( 'How to fix', 'accessus' ) }</h5>
						<p>{ copy.fix }</p>
						<p>{ copy.fixWordPress }</p>
					</>
				) }
				{ copy.references.length > 0 && (
					<ul className="accessus-group__references">
						{ copy.references.map( ( reference ) => (
							<li key={ reference.url }>
								<ExternalLink href={ reference.url }>
									{ sprintf(
										/* translators: %s: WCAG success criterion, e.g. "1.1.1 Non-text Content". */
										__( 'WCAG %s', 'accessus' ),
										reference.label
									) }
								</ExternalLink>
							</li>
						) ) }
					</ul>
				) }
				<h5>{ __( 'Where', 'accessus' ) }</h5>
				<ol className="accessus-group__issues">
					{ group.issues.map( ( issue, index ) => (
						<IssueItem
							key={ issue.id }
							issue={ issue }
							number={ index + 1 }
							pageUrl={ pageUrl }
						/>
					) ) }
				</ol>
			</div>
		</li>
	);
}

/**
 * Issues section of a result.
 *
 * @param props        Props.
 * @param props.result Page result.
 * @return Element.
 */
function Issues( { result }: { result: PageResult } ) {
	if ( result.total === 0 ) {
		return <p>{ NO_ISSUES }</p>;
	}
	return (
		<>
			<h3 className="accessus-heading">{ __( 'Issues', 'accessus' ) }</h3>
			<ul className="accessus-groups">
				{ groupByRule( result.issues ).map( ( group ) => (
					<RuleGroupItem
						key={ group.ruleId }
						group={ group }
						pageUrl={ result.url }
					/>
				) ) }
			</ul>
			{ result.total > result.issues.length && (
				<p>
					{ sprintf(
						/* translators: 1: issues shown, 2: all issues. */
						__(
							'Showing the %1$d most severe of %2$d issues.',
							'accessus'
						),
						result.issues.length,
						result.total
					) }
				</p>
			) }
		</>
	);
}

interface PanelProps {
	state: ScanState;
	onScan: () => void;
}

/**
 * Panel content for a scan state.
 *
 * @param props        Props.
 * @param props.state  Scan state.
 * @param props.onScan Starts a scan (Scan now, Scan again, Retry).
 * @return Element.
 */
export function ScanPanel( { state, onScan }: PanelProps ) {
	const busy = state.status === 'scanning' || state.status === 'loading';
	return (
		<div className="accessus-scan-panel">
			<p role="status" aria-live="polite" className="accessus-live">
				{ state.status === 'scanning' && <Spinner /> }
				{ statusText( state ) }
			</p>
			{ state.status === 'loading' && (
				<p>
					<Spinner />
					{ __( 'Loading the last results…', 'accessus' ) }
				</p>
			) }
			{ state.status === 'idle' && (
				<p>
					{ __(
						'Not scanned yet. The post is scanned each time you save it.',
						'accessus'
					) }
				</p>
			) }
			{ state.status === 'unavailable' && <p>{ state.message }</p> }
			{ state.status === 'error' && (
				<Notice
					status="error"
					isDismissible={ false }
					actions={ [
						{
							label: __( 'Retry', 'accessus' ),
							onClick: onScan,
							variant: 'secondary',
						},
					] }
				>
					{ state.message }
				</Notice>
			) }
			{ state.status === 'done' && (
				<>
					<StatusCard result={ state.result } />
					<Issues result={ state.result } />
				</>
			) }
			{ state.status !== 'unavailable' && state.status !== 'error' && (
				<Button
					variant="secondary"
					onClick={ onScan }
					disabled={ busy }
					accessibleWhenDisabled
				>
					{ state.status === 'done'
						? __( 'Scan again', 'accessus' )
						: __( 'Scan now', 'accessus' ) }
				</Button>
			) }
		</div>
	);
}
