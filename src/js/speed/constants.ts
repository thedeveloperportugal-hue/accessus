/**
 * Constants shared with PHP (Speed\Result). Tests check each against its
 * PHP counterpart.
 */

/** Timings in milliseconds (Result::TIMINGS). */
export const TIMINGS = [ 'ttfb', 'fcp', 'lcp', 'tbt', 'load' ] as const;

/** Counts and sizes (Result::COUNTS). */
export const COUNTS = [
	'bytes',
	'requests',
	'dom',
	'cached',
	'unsized',
	'blocked',
] as const;

/** What the check looks at, in the order it shows them (Result::AUDITS). */
export const AUDITS = [
	'server-response',
	'render-blocking',
	'text-compression',
	'cache-headers',
	'image-size',
	'image-format',
	'image-lazy',
	'image-dimensions',
	'lcp-lazy',
	'page-weight',
	'requests',
	'missing-files',
	'dom-size',
	'third-party',
] as const;

/** An audit's outcomes (Result::STATUSES). */
export const STATUSES = [ 'pass', 'warn', 'fail', 'info' ] as const;

/** Most items listed per audit (Result::MAX_ITEMS). */
export const MAX_ITEMS = 10;

export type Timing = ( typeof TIMINGS )[ number ];
export type Count = ( typeof COUNTS )[ number ];
export type AuditId = ( typeof AUDITS )[ number ];
export type AuditStatus = ( typeof STATUSES )[ number ];

/** A check's metrics: null where the browser couldn't measure. */
export type Metrics = { score: number; cls: number | null } & Record<
	Timing | Count,
	number | null
>;

export interface AuditItem {
	url: string;
	label: string;
	detail: string;
	bytes: number;
}

export interface Audit {
	id: AuditId;
	status: AuditStatus;
	/** The figure the audit is about, e.g. the page's size in bytes. */
	value: number | null;
	savings_bytes: number;
	savings_ms: number;
	items: AuditItem[];
}

/** A stored check (GET /speed, Rest\SpeedController::item()). */
export interface Check {
	id: number;
	url: string;
	score: number;
	metrics: Metrics;
	audits: Audit[];
	/** RFC 3339. */
	measured_at: string | null;
}
