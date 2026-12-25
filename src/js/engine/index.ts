/**
 * Scan engine: runs axe-core with the plugin's rule registry on a document and
 * returns issues in the shape the server stores.
 *
 * The engine must run in the window that owns the document (the scan runner
 * injects it into the scan frame). It never makes network requests: axe-core's
 * preload, which re-downloads stylesheets and media, is always off.
 */

/**
 * External dependencies
 */
import axe from 'axe-core';

/**
 * Internal dependencies
 */
import registerEntry from '../shared/register-entry';
import {
	ENGINE_EXCLUDE,
	HIDDEN_CONTENT_RULES,
	INERT_EXEMPT_RULES,
	VISUAL_RULES,
} from './constants';
import { isHiddenFromAT, isInert, isVisibleOnScreen } from './dom';
import { configureCustomRules } from './custom/framework';
import { clearPageCache } from './custom/page-cache';
import { CUSTOM_RULES } from './custom/rules';
import { REFLOW_RULES } from './custom/rules-reflow';
import {
	contentFingerprint,
	issueFingerprint,
	normalizeSelector,
	snippetHash,
} from './fingerprint';
import { nearestLandmark } from './landmark';
import { RULES } from './rules.generated';
import type {
	IssueDetails,
	NormalizedResult,
	RuleMeta,
	ScanOptions,
} from './types';

export type { NormalizedResult, RuleMeta, ScanOptions } from './types';
export { ENGINE_EXCLUDE } from './constants';
export { CUSTOM_RULES } from './custom/rules';

// Register the plugin's custom rules with axe-core once, when the engine loads.
configureCustomRules( [ ...CUSTOM_RULES, ...REFLOW_RULES ] );

// axe's own visual rules follow the plugin's hidden-content policy too: by
// default axe skips aria-hidden content, which people still see.
axe.configure( {
	rules: [
		{ id: 'color-contrast', excludeHidden: false },
		{ id: 'target-size', excludeHidden: false },
	],
} as unknown as axe.Spec );

/** Longest snippet stored, in characters. */
export const SNIPPET_MAX = 2048;

/**
 * axe rules whose "incomplete" results are dropped instead of becoming
 * needs-review issues. axe can't measure contrast over gradients, images or
 * overlapping elements (or anywhere without layout), which would turn most
 * text on such pages into review items.
 */
export const IGNORE_INCOMPLETE = new Set( [
	'color-contrast',
	// "Incomplete" only when the page has iframes: axe can't see a <main> inside
	// frames, and the scanner doesn't scan frames.
	'landmark-one-main',
	// Undecidable without layout, and for symbol-only text such as "×" with
	// aria-label="Close" (a correct pattern). Mismatches are violations.
	'label-content-name-mismatch',
] );

/**
 * Whether an issue on an element should be reported under the hidden-content
 * policy (constants.ts). Document-level elements (html, body, head content)
 * always are.
 *
 * @param ruleId Registry rule ID.
 * @param el     Element the issue is on.
 * @return True when reportable.
 */
export function reportable( ruleId: string, el: Element | undefined ): boolean {
	if (
		! el ||
		el === el.ownerDocument.documentElement ||
		el.localName === 'body' ||
		el.closest( 'head' ) ||
		HIDDEN_CONTENT_RULES.includes( ruleId )
	) {
		return true;
	}
	if ( VISUAL_RULES.includes( ruleId ) ) {
		return (
			isVisibleOnScreen( el ) &&
			! ( INERT_EXEMPT_RULES.includes( ruleId ) && isInert( el ) )
		);
	}
	return ! isHiddenFromAT( el );
}

/** Most details kept per issue (the server enforces the same limit). */
const MAX_DETAILS = 10;

/**
 * Measured values for an issue from its axe check data.
 *
 * - color-contrast: ratio, foreground, background, required ratio, font size and weight
 * - target-size: width, height, required size, distance to the closest target and the required distance
 * - custom rules: whatever their details() returned
 *
 * @param axeId axe rule ID.
 * @param node  axe node result.
 * @return Details, or undefined when there are none.
 */
export function issueDetails(
	axeId: string,
	node: axe.NodeResult
): IssueDetails | undefined {
	const data = [ ...node.any, ...node.all, ...node.none ]
		.map( ( check ) => check.data as unknown )
		.find( ( value ) => value && typeof value === 'object' ) as
		Record< string, unknown > | undefined;
	if ( ! data ) {
		return undefined;
	}

	let details: Record< string, unknown > = data;
	if ( axeId === 'target-size' ) {
		// Size and spacing come from two checks.
		const merged = Object.assign(
			{},
			...[ ...node.any, ...node.all, ...node.none ]
				.map( ( check ) => check.data as unknown )
				.filter( ( value ) => value && typeof value === 'object' )
		) as Record< string, unknown >;
		details = {
			width: merged.width,
			height: merged.height,
			required: merged.minSize,
			closest_offset: merged.closestOffset,
			required_offset: merged.minOffset,
		};
	} else if ( axeId === 'color-contrast' ) {
		details = {
			ratio: data.contrastRatio,
			foreground: data.fgColor,
			background: data.bgColor,
			required: parseFloat( String( data.expectedContrastRatio ?? '' ) ),
			font_size: data.fontSize,
			font_weight: data.fontWeight,
		};
	} else if ( ! axeId.startsWith( 'accessus-' ) ) {
		return undefined;
	}

	const clean: IssueDetails = {};
	for ( const [ key, value ] of Object.entries( details ) ) {
		if ( Object.keys( clean ).length >= MAX_DETAILS ) {
			break;
		}
		if ( typeof value === 'number' && Number.isFinite( value ) ) {
			clean[ key ] = Math.round( value * 100 ) / 100;
		} else if ( typeof value === 'string' && value !== '' ) {
			clean[ key ] = value.slice( 0, 200 );
		}
	}
	return Object.keys( clean ).length ? clean : undefined;
}

/** axe-core rule ID => registry rule. */
const RULE_BY_AXE_ID = new Map< string, RuleMeta >(
	RULES.flatMap( ( rule ) =>
		rule.axe.map( ( axeId ) => [ axeId, rule ] as [ string, RuleMeta ] )
	)
);

/** Axe rule IDs of the reflow pass. */
const REFLOW_IDS = REFLOW_RULES.map( ( rule ) => rule.id );

/**
 * Options passed to axe.run(). Exported for tests.
 *
 * @param reflow Whether this is the reflow pass.
 * @return axe-core run options.
 */
export function axeRunOptions( reflow = false ): axe.RunOptions {
	return {
		runOnly: {
			type: 'rule',
			values: reflow
				? REFLOW_IDS
				: [ ...RULE_BY_AXE_ID.keys() ].filter(
						( id ) => ! REFLOW_IDS.includes( id )
					),
		},
		resultTypes: [ 'violations', 'incomplete' ],
		selectors: true,
		ancestry: true,
		xpath: true,
		elementRef: true,
		// Never fetch anything: preload re-downloads cross-origin stylesheets and media.
		preload: false,
		// Frames are scanned by their own engine instance, not from the parent.
		iframes: false,
	};
}

/**
 * Join an axe target (one selector per frame or shadow root) into one string.
 *
 * @param target axe node target.
 * @return Selector.
 */
function joinTarget( target: unknown ): string {
	if ( ! Array.isArray( target ) ) {
		return String( target ?? '' );
	}
	return target
		.map( ( part ) =>
			Array.isArray( part ) ? part.join( ' >>> ' ) : String( part )
		)
		.join( ' >>> ' );
}

/**
 * Trim an HTML snippet to SNIPPET_MAX characters.
 *
 * @param html Outer HTML.
 * @return Trimmed snippet.
 */
export function trimSnippet( html: string ): string {
	const chars = Array.from( html );
	return chars.length <= SNIPPET_MAX
		? html
		: chars.slice( 0, SNIPPET_MAX - 1 ).join( '' ) + '…';
}

/**
 * Escape an ID for use in a CSS selector.
 *
 * @param id Element ID.
 * @return Escaped ID.
 */
function cssEscape( id: string ): string {
	if ( typeof CSS !== 'undefined' && typeof CSS.escape === 'function' ) {
		return CSS.escape( id );
	}
	return id.replace( /([^\w-])/g, '\\$1' ).replace( /^(\d)/, '\\3$1 ' );
}

/**
 * Stable selector for an element: its unique #id, or a tag:nth-of-type path
 * from the nearest ancestor with a unique ID (or from body).
 *
 * @param el Element.
 * @return Selector.
 */
export function elementSelector( el: Element ): string {
	const doc = el.ownerDocument;
	const uniqueId = ( node: Element ) =>
		node.id &&
		doc.querySelectorAll( `#${ cssEscape( node.id ) }` ).length === 1
			? `#${ cssEscape( node.id ) }`
			: '';

	const parts: string[] = [];
	for (
		let current: Element | null = el;
		current && current !== doc.documentElement;
		current = current.parentElement
	) {
		const id = uniqueId( current );
		if ( id ) {
			parts.unshift( id );
			return parts.join( ' > ' );
		}
		if ( current === doc.body ) {
			parts.unshift( 'body' );
			return parts.join( ' > ' );
		}

		const tag = current.localName;
		const sameTag = current.parentElement
			? Array.from( current.parentElement.children ).filter(
					( sibling ) => sibling.localName === tag
				)
			: [];
		parts.unshift(
			sameTag.length > 1
				? `${ tag }:nth-of-type(${ sameTag.indexOf( current ) + 1 })`
				: tag
		);
	}
	return [ 'html', ...parts ].join( ' > ' );
}

/**
 * Turn axe results into normalized, de-duplicated, sorted issues.
 *
 * @param results axe results.
 * @param options Scan options.
 * @return Issues.
 */
export function normalize(
	results: Pick< axe.AxeResults, 'violations' | 'incomplete' >,
	options: ScanOptions
): NormalizedResult[] {
	const issues = new Map< string, NormalizedResult >();

	const add = ( result: axe.Result, incomplete: boolean ) => {
		const rule = RULE_BY_AXE_ID.get( result.id );
		if ( ! rule || ( incomplete && IGNORE_INCOMPLETE.has( result.id ) ) ) {
			return;
		}
		for ( const node of result.nodes ) {
			const element = ( node as axe.NodeResult & { element?: Element } )
				.element;
			if ( ! reportable( rule.id, element ) ) {
				continue;
			}
			const landmark = element ? nearestLandmark( element ) : null;
			const snippet = trimSnippet( node.html ?? '' );
			const issue: NormalizedResult = {
				rule_id: rule.id,
				// axe "incomplete" means it could not decide: a person must check.
				type: incomplete ? 'needs-review' : rule.type,
				severity: rule.severity,
				confidence: incomplete ? 'manual' : rule.confidence,
				selector: joinTarget( node.target ),
				ancestry: joinTarget( node.ancestry ),
				xpath: joinTarget( node.xpath ),
				// Hashed from the stored (trimmed) snippet so the server can recompute it.
				snippet,
				snippet_hash: snippetHash( snippet ),
				fingerprint: '',
				landmark: landmark?.role ?? '',
				landmark_selector: landmark
					? elementSelector( landmark.element )
					: '',
				path: element ? elementSelector( element ) : '',
				viewport: options.viewport,
			};
			const details = issueDetails( result.id, node );
			if ( details ) {
				issue.details = details;
			}
			// Several axe rules can report one registry rule on the same element.
			const key = `${ issue.rule_id }|${ issue.selector }`;
			const existing = issues.get( key );
			if ( ! existing || existing.type === 'needs-review' ) {
				issues.set( key, issue );
			}
		}
	};

	results.violations.forEach( ( result ) => add( result, false ) );
	results.incomplete.forEach( ( result ) => add( result, true ) );

	// Fingerprints, with an occurrence index for identical issues, in document
	// order (axe reports nodes in document order), before sorting.
	const seen = new Map< string, number >();
	for ( const issue of issues.values() ) {
		const base = [
			issue.rule_id,
			issue.landmark,
			normalizeSelector( issue.selector ),
			issue.snippet_hash,
		].join( '|' );
		const occurrence = seen.get( base ) ?? 0;
		seen.set( base, occurrence + 1 );
		issue.fingerprint = issueFingerprint( issue, occurrence );
	}

	return [ ...issues.values() ].sort(
		( a, b ) =>
			a.severity - b.severity ||
			a.rule_id.localeCompare( b.rule_id ) ||
			a.selector.localeCompare( b.selector )
	);
}

/**
 * Registry rules that applied to the page: axe-core checked at least one
 * element for them (passed, failed, or could not decide). The passed-checks
 * score is computed from these (Scan\Score).
 *
 * @param results axe-core results.
 * @return Rule IDs, sorted.
 */
export function applicableRules(
	results: Pick< axe.AxeResults, 'violations' | 'incomplete' | 'passes' >
): string[] {
	const ids = new Set< string >();
	const add = ( result: axe.Result ) => {
		const rule = RULE_BY_AXE_ID.get( result.id );
		if ( rule ) {
			ids.add( rule.id );
		}
	};
	results.passes.forEach( add );
	results.violations.forEach( add );
	results.incomplete
		.filter( ( result ) => ! IGNORE_INCOMPLETE.has( result.id ) )
		.forEach( add );
	return [ ...ids ].sort();
}

/** A scanned page: its issues and the rules that applied to it. */
export interface PageScan {
	issues: NormalizedResult[];
	applicable: string[];
}

/**
 * Scan a document.
 *
 * @param doc     Document to scan; must belong to the window running the engine.
 * @param options Scan options.
 * @return Issues found and the rules that applied.
 */
export async function scanPage(
	doc: Document,
	options: ScanOptions
): Promise< PageScan > {
	if ( doc.defaultView !== window ) {
		throw new Error(
			'runScan() must run in the window that owns the document. Load the engine into the scan frame.'
		);
	}

	const context = {
		include: options.include?.length ? options.include : [ doc ],
		exclude: [ ...ENGINE_EXCLUDE, ...( options.exclude ?? [] ) ],
	} as unknown as axe.ElementContext;

	clearPageCache();
	const results = await axe.run(
		context,
		axeRunOptions( Boolean( options.reflow ) )
	);
	return {
		issues: normalize( results, options ),
		applicable: applicableRules( results ),
	};
}

/**
 * Scan a document.
 *
 * @param doc     Document to scan; must belong to the window running the engine.
 * @param options Scan options.
 * @return Issues found.
 */
export async function runScan(
	doc: Document,
	options: ScanOptions
): Promise< NormalizedResult[] > {
	return ( await scanPage( doc, options ) ).issues;
}

/**
 * Content fingerprint of the page, excluding the admin bar and plugin UI.
 *
 * @param doc Document.
 * @return SHA-256 hex.
 */
export function pageFingerprint( doc: Document ): string {
	return contentFingerprint( doc, ENGINE_EXCLUDE );
}

export const engine = {
	runScan,
	scanPage,
	pageFingerprint,
	rules: RULES,
	axeVersion: axe.version,
};

declare global {
	interface Window {
		accessusEngine?: typeof engine;
	}
}

window.accessusEngine = engine;
registerEntry( 'engine' );
