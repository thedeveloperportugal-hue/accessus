/**
 * What to improve, from what the browser measured (collect.ts): pure, so
 * tests feed it snapshots.
 */

/**
 * Internal dependencies
 */
import { MAX_ITEMS } from './constants';
import type { Audit, AuditItem, AuditStatus, Metrics } from './constants';
import { speedScore } from './score';

export type ResourceType = 'script' | 'stylesheet' | 'image' | 'font' | 'other';

/** A file the page loaded (Resource Timing). */
export interface ResourceInfo {
	url: string;
	type: ResourceType;
	/** Bytes over the network for a first visit: 0 when the browser can't tell. */
	bytes: number;
	/** Bytes once uncompressed. */
	decoded: number;
	/** Bytes this load fetched: 0 from the browser's cache. */
	transfer: number;
	sameOrigin: boolean;
	/** Whether the page waited for it before showing anything. */
	blocking: boolean;
	/** The HTTP status, when the browser says; else 0. */
	status: number;
}

/** An image on the page. */
export interface ImageInfo {
	url: string;
	/** Its file's size, in pixels. */
	naturalWidth: number;
	naturalHeight: number;
	/** The size it's shown at, in CSS pixels. */
	width: number;
	height: number;
	/** Its top edge, from the top of the page. */
	top: number;
	/** The loading attribute, lowercase. */
	loading: string;
	/** Whether layout knows its size before it loads (width and height, or aspect-ratio). */
	sized: boolean;
}

/** Cache-Control of one of the site's files (cache.ts). */
export interface CacheInfo {
	url: string;
	/** Seconds the browser may keep it; 0 for no-store or no-cache; null when the header doesn't say. */
	maxAge: number | null;
}

/** What one load of the page measured. */
export interface Snapshot {
	url: string;
	viewport: { width: number; height: number };
	/** The page's own response. */
	document: {
		ttfb: number | null;
		load: number | null;
		bytes: number;
		decoded: number;
	};
	fcp: number | null;
	lcp: number | null;
	/** The largest paint's element, when it's an image. */
	lcpImage: { url: string; loading: string } | null;
	cls: number | null;
	tbt: number | null;
	resources: ResourceInfo[];
	images: ImageInfo[];
	dom: number;
	/** Origins whose scripts the scan blocked. */
	blocked: string[];
	cache: CacheInfo[];
}

/** Bytes a text file must have before compressing it is worth it. */
const COMPRESS_MIN = 1400;

/** Smallest saving an image audit lists. */
const IMAGE_MIN_SAVING = 4096;

/** A week, in seconds: shorter caching is flagged. */
const CACHE_MIN = 7 * 24 * 3600;

/** What a modern image format saves, roughly, by old format. */
const FORMAT_SAVINGS: Record< string, number > = {
	jpg: 0.25,
	png: 0.35,
	gif: 0.5,
};

/**
 * A file's extension, lowercase.
 *
 * @param url URL.
 * @return Extension, or ''.
 */
export function extension( url: string ): string {
	try {
		const match = /\.([a-z0-9]+)$/i.exec( new URL( url ).pathname );
		const ext = match ? match[ 1 ].toLowerCase() : '';
		return ext === 'jpeg' ? 'jpg' : ext;
	} catch {
		return '';
	}
}

/**
 * The size of each file, by URL.
 *
 * @param resources Files.
 * @return Bytes by URL.
 */
function sizes( resources: ResourceInfo[] ): Map< string, number > {
	const map = new Map< string, number >();
	for ( const resource of resources ) {
		map.set(
			resource.url,
			Math.max( resource.bytes, map.get( resource.url ) ?? 0 )
		);
	}
	return map;
}

/**
 * An audit.
 *
 * @param id     Audit.
 * @param status Outcome.
 * @param rest   Value, savings and items.
 * @return Audit.
 */
function audit(
	id: Audit[ 'id' ],
	status: AuditStatus,
	rest: Partial< Omit< Audit, 'id' | 'status' > > = {}
): Audit {
	return {
		id,
		status,
		value: rest.value ?? null,
		savings_bytes: Math.round( rest.savings_bytes ?? 0 ),
		savings_ms: Math.round( rest.savings_ms ?? 0 ),
		items: ( rest.items ?? [] ).slice( 0, MAX_ITEMS ),
	};
}

/**
 * An item for a file.
 *
 * @param url    URL.
 * @param bytes  Bytes.
 * @param detail What's wrong with it.
 * @return Item.
 */
function item( url: string, bytes = 0, detail = '' ): AuditItem {
	return { url, label: '', detail, bytes: Math.round( bytes ) };
}

/**
 * Items largest first.
 *
 * @param items Items.
 * @return Sorted copy.
 */
function largest( items: AuditItem[] ): AuditItem[] {
	return [ ...items ].sort( ( a, b ) => b.bytes - a.bytes );
}

/**
 * Status from a value and two limits.
 *
 * @param value Value.
 * @param warn  Above this, warn.
 * @param fail  Above this, fail.
 * @return Status.
 */
function level( value: number, warn: number, fail: number ): AuditStatus {
	if ( value > fail ) {
		return 'fail';
	}
	return value > warn ? 'warn' : 'pass';
}

/**
 * The page's total size: its own response and every file.
 *
 * @param snapshot Snapshot.
 * @return Bytes.
 */
export function pageBytes( snapshot: Snapshot ): number {
	return (
		snapshot.document.bytes +
		snapshot.resources.reduce( ( sum, r ) => sum + r.bytes, 0 )
	);
}

/**
 * Every audit.
 *
 * @param snap Snapshot.
 * @return Audits, in constants.ts's order.
 */
export function audits( snap: Snapshot ): Audit[] {
	// Files that weren't found aren't the page's images or scripts.
	const missing = snap.resources.filter( ( r ) => r.status >= 400 );
	const s: Snapshot = {
		...snap,
		resources: snap.resources.filter( ( r ) => r.status < 400 ),
	};
	const bytesOf = sizes( s.resources );
	const list: Audit[] = [];

	// The server's answer (logged out, no page cache: scan mode).
	list.push(
		s.document.ttfb === null
			? audit( 'server-response', 'info' )
			: audit( 'server-response', level( s.document.ttfb, 600, 1800 ), {
					value: s.document.ttfb,
					savings_ms: Math.max( 0, s.document.ttfb - 600 ),
				} )
	);

	// Files the page waits for before it shows anything.
	const blocking = s.resources.filter(
		( r ) =>
			r.blocking && ( r.type === 'script' || r.type === 'stylesheet' )
	);
	const blockingScripts = blocking.filter( ( r ) => r.type === 'script' );
	const blockingCss = blocking
		.filter( ( r ) => r.type === 'stylesheet' )
		.reduce( ( sum, r ) => sum + r.bytes, 0 );
	list.push(
		audit(
			'render-blocking',
			blockingScripts.length > 0 ||
				blocking.length > 4 ||
				blockingCss > 60000
				? 'warn'
				: 'pass',
			{
				value: blocking.length,
				items: largest(
					blocking.map( ( r ) => item( r.url, r.bytes, r.type ) )
				),
			}
		)
	);

	// Text sent uncompressed.
	const texts = [
		{ url: s.url, bytes: s.document.bytes, decoded: s.document.decoded },
		...s.resources.filter(
			( r ) =>
				r.sameOrigin &&
				( r.type === 'script' ||
					r.type === 'stylesheet' ||
					[ 'svg', 'json', 'xml', 'txt', 'html' ].includes(
						extension( r.url )
					) )
		),
	];
	const uncompressed = texts.filter(
		( t ) =>
			t.decoded >= COMPRESS_MIN &&
			t.bytes > 0 &&
			t.bytes >= t.decoded * 0.95
	);
	const compressSavings = uncompressed.reduce(
		( sum, t ) => sum + t.decoded * 0.7,
		0
	);
	list.push(
		audit( 'text-compression', uncompressed.length > 0 ? 'warn' : 'pass', {
			value: uncompressed.length,
			savings_bytes: compressSavings,
			items: largest(
				uncompressed.map( ( t ) => item( t.url, t.decoded * 0.7 ) )
			),
		} )
	);

	// The site's own files the browser may keep only briefly.
	const shortCache = s.cache.filter(
		( c ) => c.maxAge === null || c.maxAge < CACHE_MIN
	);
	list.push(
		s.cache.length === 0
			? audit( 'cache-headers', 'info' )
			: audit( 'cache-headers', shortCache.length > 0 ? 'warn' : 'pass', {
					value: shortCache.length,
					items: largest(
						shortCache.map( ( c ) =>
							item(
								c.url,
								bytesOf.get( c.url ) ?? 0,
								c.maxAge === null ? 'none' : String( c.maxAge )
							)
						)
					),
				} )
	);

	// Images larger than they're shown (allowing for screens with twice the pixels).
	const oversized: AuditItem[] = [];
	for ( const image of s.images ) {
		const bytes = bytesOf.get( image.url ) ?? 0;
		const natural = image.naturalWidth * image.naturalHeight;
		const allowed = image.width * 2 * ( image.height * 2 );
		if (
			extension( image.url ) === 'svg' ||
			natural <= 0 ||
			allowed <= 0 ||
			natural <= allowed
		) {
			continue;
		}
		const saving = bytes * ( 1 - allowed / natural );
		if ( saving >= IMAGE_MIN_SAVING ) {
			oversized.push(
				item(
					image.url,
					saving,
					`${ image.naturalWidth }×${ image.naturalHeight } → ${ Math.round( image.width ) }×${ Math.round( image.height ) }`
				)
			);
		}
	}
	const oversizedSavings = oversized.reduce( ( sum, i ) => sum + i.bytes, 0 );
	list.push(
		audit( 'image-size', oversized.length > 0 ? 'warn' : 'pass', {
			value: oversized.length,
			savings_bytes: oversizedSavings,
			items: largest( oversized ),
		} )
	);

	// Images in older formats.
	const seen = new Set< string >();
	const old: AuditItem[] = [];
	for ( const resource of s.resources ) {
		const share = FORMAT_SAVINGS[ extension( resource.url ) ];
		if (
			resource.type !== 'image' ||
			! share ||
			seen.has( resource.url )
		) {
			continue;
		}
		seen.add( resource.url );
		const saving = resource.bytes * share;
		if ( saving >= IMAGE_MIN_SAVING ) {
			old.push( item( resource.url, saving, extension( resource.url ) ) );
		}
	}
	list.push(
		audit( 'image-format', old.length > 0 ? 'warn' : 'pass', {
			value: old.length,
			savings_bytes: old.reduce( ( sum, i ) => sum + i.bytes, 0 ),
			items: largest( old ),
		} )
	);

	// Images out of sight that load with the page anyway.
	const eager = s.images.filter(
		( image ) =>
			image.top >= s.viewport.height &&
			image.loading !== 'lazy' &&
			image.width > 0 &&
			( bytesOf.get( image.url ) ?? 0 ) > 0
	);
	list.push(
		audit( 'image-lazy', eager.length > 0 ? 'warn' : 'pass', {
			value: eager.length,
			savings_bytes: eager.reduce(
				( sum, image ) => sum + ( bytesOf.get( image.url ) ?? 0 ),
				0
			),
			items: largest(
				eager.map( ( image ) =>
					item( image.url, bytesOf.get( image.url ) ?? 0 )
				)
			),
		} )
	);

	// Images whose space isn't kept while they load, so the page jumps.
	const unsized = s.images.filter(
		( image ) => ! image.sized && image.width > 0
	);
	list.push(
		audit( 'image-dimensions', unsized.length > 0 ? 'warn' : 'pass', {
			value: unsized.length,
			items: unsized.map( ( image ) =>
				item(
					image.url,
					bytesOf.get( image.url ) ?? 0,
					`${ Math.round( image.width ) }×${ Math.round( image.height ) }`
				)
			),
		} )
	);

	// The largest paint's image, loaded late on purpose.
	list.push(
		s.lcpImage === null
			? audit( 'lcp-lazy', 'info' )
			: audit(
					'lcp-lazy',
					s.lcpImage.loading === 'lazy' ? 'fail' : 'pass',
					{
						items: [
							item(
								s.lcpImage.url,
								bytesOf.get( s.lcpImage.url ) ?? 0
							),
						],
					}
				)
	);

	// The whole page's size.
	const total = pageBytes( snap );
	list.push(
		audit( 'page-weight', level( total, 2000000, 4000000 ), {
			value: total,
			items: largest(
				s.resources
					.filter( ( r ) => r.bytes >= 50000 )
					.map( ( r ) => item( r.url, r.bytes, r.type ) )
			),
		} )
	);

	// How many files.
	const requests = snap.resources.length + 1;
	list.push(
		audit( 'requests', level( requests, 80, 150 ), { value: requests } )
	);

	// Files the page asks for that the server doesn't have.
	list.push(
		audit( 'missing-files', missing.length > 0 ? 'warn' : 'pass', {
			value: missing.length,
			items: missing.map( ( r ) => item( r.url, 0, String( r.status ) ) ),
		} )
	);

	// Elements on the page.
	list.push(
		audit( 'dom-size', level( s.dom, 800, 1400 ), { value: s.dom } )
	);

	// Other sites' files, and the scripts the check didn't run.
	const others = new Map< string, number >();
	for ( const resource of s.resources ) {
		if ( resource.sameOrigin ) {
			continue;
		}
		try {
			const origin = new URL( resource.url ).origin;
			others.set(
				origin,
				( others.get( origin ) ?? 0 ) + resource.bytes
			);
		} catch {
			// Not a URL.
		}
	}
	const thirdParty: AuditItem[] = [
		...[ ...others ].map( ( [ origin, bytes ] ) =>
			item( origin, bytes, 'loaded' )
		),
		...s.blocked
			.filter( ( origin ) => ! others.has( origin ) )
			.map( ( origin ) => item( origin, 0, 'blocked' ) ),
	];
	list.push(
		audit( 'third-party', thirdParty.length > 0 ? 'info' : 'pass', {
			value:
				others.size +
				s.blocked.filter( ( o ) => ! others.has( o ) ).length,
			items: largest( thirdParty ),
		} )
	);

	return list;
}

/**
 * The metrics stored with a check.
 *
 * @param s Snapshot.
 * @return Metrics; the score is 0 when nothing could be scored.
 */
export function metrics( s: Snapshot ): Metrics {
	const round = ( value: number | null ) =>
		value === null || ! Number.isFinite( value )
			? null
			: Math.round( value );
	return {
		score:
			speedScore( { fcp: s.fcp, lcp: s.lcp, tbt: s.tbt, cls: s.cls } ) ??
			0,
		ttfb: round( s.document.ttfb ),
		fcp: round( s.fcp ),
		lcp: round( s.lcp ),
		tbt: round( s.tbt ),
		cls: s.cls === null ? null : Math.round( s.cls * 10000 ) / 10000,
		load: round( s.document.load ),
		bytes: pageBytes( s ),
		requests: s.resources.length + 1,
		dom: s.dom,
		cached: s.resources.filter(
			( r ) => r.sameOrigin && r.transfer === 0 && r.decoded > 0
		).length,
		unsized: s.resources.filter( ( r ) => ! r.sameOrigin && r.bytes === 0 )
			.length,
		blocked: s.blocked.length,
	};
}
