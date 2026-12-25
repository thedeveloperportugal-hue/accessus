/**
 * Constants shared with PHP. Tests check each against its PHP counterpart.
 */

/** Scan-mode query parameters (Scan\ScanMode::PARAM, ::ISOLATION_PARAM). */
export const SCAN_PARAMS = [ 'a11y_scan', 'a11y_isolation' ] as const;

/**
 * How the scanning page is cross-origin isolated (Scan\Isolation). The scan
 * frame gets matching headers, or the scanner can't read it.
 */
export const ISOLATION_MODES = [ 'none', 'dip', 'coep', 'both' ] as const;

export type Isolation = ( typeof ISOLATION_MODES )[ number ];

/**
 * Issue fields accepted by POST /scan/results (Rest\ScanResultsController).
 * The schema rejects any other field. Listed in tests/fixtures/scan-results-issue-keys.json.
 */
export const ISSUE_KEYS = [
	'rule_id',
	'fingerprint',
	'snippet_hash',
	'type',
	'severity',
	'confidence',
	'selector',
	'ancestry',
	'xpath',
	'snippet',
	'landmark',
	'landmark_selector',
	'path',
	'viewport',
	'details',
] as const;
