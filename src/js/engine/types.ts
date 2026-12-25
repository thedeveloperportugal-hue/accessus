/**
 * Types shared by the scan engine and its rule registry.
 */

export type Viewport = 'desktop' | 'mobile';
export type RuleType = 'violation' | 'needs-review';
export type Confidence = 'definite' | 'likely' | 'manual';

/** One entry of the rule registry (rules/*.json). */
export interface RuleMeta {
	id: string;
	/** axe-core rule IDs that report this rule. */
	axe: readonly string[];
	wcag: readonly string[];
	en301549: readonly string[];
	level: 'A' | 'AA' | 'AAA' | 'best-practice';
	type: RuleType;
	/** 1 critical, 2 high, 3 medium, 4 low. */
	severity: 1 | 2 | 3 | 4;
	confidence: Confidence;
	disabilities: readonly string[];
}

export interface ScanOptions {
	viewport: Viewport;
	/** CSS selectors to limit the scan to. Defaults to the whole document. */
	include?: string[];
	/** Extra CSS selectors to skip, in addition to ENGINE_EXCLUDE. */
	exclude?: string[];
	/**
	 * Run only the reflow rules, on a page already at 320 px wide with the
	 * spacing applied (M2-02). They don't run otherwise.
	 */
	reflow?: boolean;
}

/** One issue found on the page, in the shape stored by the server. */
export interface NormalizedResult {
	rule_id: string;
	type: RuleType;
	severity: number;
	confidence: Confidence;
	/** CSS selector for the element; shadow DOM hops joined with " >>> ". */
	selector: string;
	ancestry: string;
	xpath: string;
	/** Outer HTML of the element, at most SNIPPET_MAX characters. */
	snippet: string;
	/** sha256 of the normalized snippet (docs/dev/fingerprinting.md §2). */
	snippet_hash: string;
	/** Stable identity of this issue on this page across scans (§4). */
	fingerprint: string;
	/** Role of the nearest landmark, e.g. "main", or "" when outside any landmark. */
	landmark: string;
	landmark_selector: string;
	/**
	 * The element's path (elementSelector()): its unique #id, or tag:nth-of-type
	 * steps from the nearest unique id. The watchdog computes the same path
	 * from the page's HTML, to match its issues to these (M2-10).
	 */
	path: string;
	viewport: Viewport;
	/** Measured values, e.g. contrast ratio and colors. Omitted when there are none. */
	details?: IssueDetails;
}

/** Small set of measured values for one issue (at most 10, scalar). */
export type IssueDetails = Record< string, string | number >;
