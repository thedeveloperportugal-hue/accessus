/**
 * Measures a page loaded in a scan frame: the browser's own timings
 * (Navigation, Paint, Largest Contentful Paint, Layout Instability, Long
 * Tasks and Resource Timing) and what's on the page.
 *
 * The browser times paints only of frames it draws, so the frame must be on
 * screen while it loads (run.ts shows it in a small preview).
 */

/**
 * Internal dependencies
 */
import { blockedScripts } from '../scanner/frame';
import type { ImageInfo, ResourceInfo, ResourceType, Snapshot } from './audits';
import { extension } from './audits';

/** Entry types observed while the page settles. */
const OBSERVED = [
	'largest-contentful-paint',
	'layout-shift',
	'longtask',
] as const;

/** Entries collected per type. */
export type Observed = Record<
	( typeof OBSERVED )[ number ],
	PerformanceEntry[]
>;

interface LcpEntry extends PerformanceEntry {
	element?: Element | null;
	url?: string;
	renderTime?: number;
	loadTime?: number;
}

interface ShiftEntry extends PerformanceEntry {
	value: number;
	hadRecentInput: boolean;
}

interface ResourceEntry extends PerformanceResourceTiming {
	renderBlockingStatus?: string;
}

/**
 * Watch a frame's timings from now on, with what it recorded so far.
 *
 * @param win Window of the loaded page.
 * @return The entries so far (kept filling), and a function to stop.
 */
export function observe( win: Window ): {
	entries: Observed;
	stop: () => void;
} {
	const entries: Observed = {
		'largest-contentful-paint': [],
		'layout-shift': [],
		longtask: [],
	};
	const observers: PerformanceObserver[] = [];
	const Observer = ( win as Window & typeof globalThis ).PerformanceObserver;
	const supported: readonly string[] = Observer?.supportedEntryTypes ?? [];
	for ( const type of OBSERVED ) {
		if ( ! supported.includes( type ) ) {
			continue;
		}
		try {
			const observer = new Observer( ( list ) => {
				entries[ type ].push( ...list.getEntries() );
			} );
			observer.observe( { type, buffered: true } );
			observers.push( observer );
		} catch {
			// Not observable here.
		}
	}
	return {
		entries,
		stop: () => {
			for ( const observer of observers ) {
				for ( const entry of observer.takeRecords() ) {
					const type = entry.entryType as keyof Observed;
					if ( entries[ type ] ) {
						entries[ type ].push( entry );
					}
				}
				observer.disconnect();
			}
		},
	};
}

/**
 * Wait until the page is quiet: nothing new painted, shifted, blocked or
 * fetched for a while.
 *
 * @param win           Window of the loaded page.
 * @param entries       Entries being observed.
 * @param options       How long to wait at least and at most, and how long quiet.
 * @param options.min
 * @param options.max
 * @param options.quiet
 * @param signal        Cancels waiting.
 * @return Resolves when quiet or at the most.
 */
export function settle(
	win: Window,
	entries: Observed,
	{ min = 2000, max = 10000, quiet = 1500 } = {},
	signal?: AbortSignal
): Promise< void > {
	const count = () =>
		entries[ 'largest-contentful-paint' ].length +
		entries[ 'layout-shift' ].length +
		entries.longtask.length +
		win.performance.getEntriesByType( 'resource' ).length;
	const start = Date.now();
	let last = count();
	let changed = start;
	return new Promise( ( resolve, reject ) => {
		const timer = window.setInterval( () => {
			if ( signal?.aborted ) {
				window.clearInterval( timer );
				reject(
					signal.reason ??
						new DOMException( 'Cancelled', 'AbortError' )
				);
				return;
			}
			const now = Date.now();
			const current = count();
			if ( current !== last ) {
				last = current;
				changed = now;
			}
			if (
				now - start >= max ||
				( now - start >= min && now - changed >= quiet )
			) {
				window.clearInterval( timer );
				resolve();
			}
		}, 250 );
	} );
}

/**
 * Cumulative Layout Shift: the largest burst of shifts not caused by input
 * (gaps under a second, at most five seconds long).
 *
 * @param shifts Layout shift entries.
 * @return CLS.
 */
export function cumulativeShift(
	shifts: Array< {
		startTime: number;
		value: number;
		hadRecentInput?: boolean;
	} >
): number {
	let worst = 0;
	let current = 0;
	let first = 0;
	let previous = 0;
	for ( const shift of [ ...shifts ].sort(
		( a, b ) => a.startTime - b.startTime
	) ) {
		if ( shift.hadRecentInput ) {
			continue;
		}
		if (
			current > 0 &&
			shift.startTime - previous < 1000 &&
			shift.startTime - first < 5000
		) {
			current += shift.value;
		} else {
			current = shift.value;
			first = shift.startTime;
		}
		previous = shift.startTime;
		worst = Math.max( worst, current );
	}
	return worst;
}

/**
 * Total Blocking Time: how long, after the first paint, tasks kept the page
 * from answering (each long task's time past 50 ms). Tasks of the admin
 * screen around the frame aren't the page's.
 *
 * @param tasks Long task entries.
 * @param from  First contentful paint, or 0.
 * @return TBT in ms.
 */
export function blockingTime(
	tasks: Array< { name: string; startTime: number; duration: number } >,
	from: number
): number {
	return tasks
		.filter( ( task ) => ! task.name.includes( 'ancestor' ) )
		.reduce( ( sum, task ) => {
			const end = task.startTime + task.duration;
			if ( end <= from ) {
				return sum;
			}
			const counted = end - Math.max( task.startTime, from );
			return sum + Math.max( 0, Math.min( counted, task.duration ) - 50 );
		}, 0 );
}

/**
 * A file's type, from its address and what asked for it.
 *
 * @param url       URL.
 * @param initiator Resource Timing's initiatorType.
 * @return Type.
 */
export function resourceType( url: string, initiator: string ): ResourceType {
	const ext = extension( url );
	if ( ext === 'css' ) {
		return 'stylesheet';
	}
	if ( ext === 'js' || ext === 'mjs' ) {
		return 'script';
	}
	if (
		[ 'png', 'jpg', 'gif', 'webp', 'avif', 'svg', 'ico', 'bmp' ].includes(
			ext
		)
	) {
		return 'image';
	}
	if ( [ 'woff', 'woff2', 'ttf', 'otf', 'eot' ].includes( ext ) ) {
		return 'font';
	}
	if ( initiator === 'img' || initiator === 'image' ) {
		return 'image';
	}
	if ( initiator === 'script' ) {
		return 'script';
	}
	return 'other';
}

/**
 * The page's files from Resource Timing.
 *
 * @param win Window of the page.
 * @return Files.
 */
function resources( win: Window ): ResourceInfo[] {
	const origin = win.location.origin;
	const doc = win.document;
	// Where renderBlockingStatus isn't known: scripts and stylesheets in the
	// head that make the page wait.
	const waitedFor = new Set< string >();
	for ( const element of Array.from(
		doc.head?.querySelectorAll(
			'script[src]:not([async]):not([defer]):not([type="module"]), link[rel~="stylesheet"][href]:not([disabled])'
		) ?? []
	) ) {
		const media = element.getAttribute( 'media' );
		const isLink = element.tagName === 'LINK';
		if (
			isLink &&
			media &&
			media !== 'all' &&
			! win.matchMedia( media ).matches
		) {
			continue;
		}
		const href = element.getAttribute( isLink ? 'href' : 'src' ) ?? '';
		try {
			waitedFor.add( new URL( href, doc.baseURI ).href );
		} catch {
			// Not a URL.
		}
	}
	return ( win.performance.getEntriesByType( 'resource' ) as ResourceEntry[] )
		.filter( ( entry ) => /^https?:/i.test( entry.name ) )
		.map( ( entry ) => {
			let sameOrigin = false;
			try {
				sameOrigin = new URL( entry.name ).origin === origin;
			} catch {
				sameOrigin = false;
			}
			const type = resourceType( entry.name, entry.initiatorType );
			return {
				url: entry.name,
				type,
				bytes: entry.encodedBodySize || entry.transferSize || 0,
				decoded: entry.decodedBodySize || 0,
				transfer: entry.transferSize || 0,
				sameOrigin,
				status:
					( entry as { responseStatus?: number } ).responseStatus ??
					0,
				blocking:
					entry.renderBlockingStatus !== undefined
						? entry.renderBlockingStatus === 'blocking'
						: waitedFor.has( entry.name ),
			};
		} );
}

/**
 * The page's images that are shown.
 *
 * @param win Window of the page.
 * @return Images.
 */
function images( win: Window ): ImageInfo[] {
	const list: ImageInfo[] = [];
	for ( const image of Array.from( win.document.images ) ) {
		if ( image.closest( '[data-accessus-ui]' ) ) {
			continue;
		}
		const url = image.currentSrc || image.src;
		if ( ! /^https?:/i.test( url ) ) {
			continue;
		}
		const rect = image.getBoundingClientRect();
		const style = win.getComputedStyle( image );
		list.push( {
			url,
			naturalWidth: image.naturalWidth,
			naturalHeight: image.naturalHeight,
			width: rect.width,
			height: rect.height,
			top: rect.top + win.scrollY,
			loading: ( image.getAttribute( 'loading' ) ?? '' ).toLowerCase(),
			sized:
				( image.hasAttribute( 'width' ) &&
					image.hasAttribute( 'height' ) ) ||
				( style.aspectRatio !== '' && style.aspectRatio !== 'auto' ),
		} );
	}
	return list;
}

/**
 * Everything measured on a loaded page, but the cache headers (cache.ts).
 *
 * @param win     Window of the page.
 * @param url     The page, without scan parameters.
 * @param entries Entries observed while it settled.
 * @return Snapshot.
 */
export function snapshot(
	win: Window,
	url: string,
	entries: Observed
): Snapshot {
	const perf = win.performance;
	const nav = perf.getEntriesByType( 'navigation' )[ 0 ] as
		PerformanceNavigationTiming | undefined;
	const fcpEntry = perf
		.getEntriesByType( 'paint' )
		.find( ( entry ) => entry.name === 'first-contentful-paint' );
	const fcp = fcpEntry ? fcpEntry.startTime : null;

	const lcpEntries = entries[ 'largest-contentful-paint' ] as LcpEntry[];
	const lastLcp = lcpEntries.length
		? lcpEntries[ lcpEntries.length - 1 ]
		: null;
	let lcpImage: Snapshot[ 'lcpImage' ] = null;
	if (
		lastLcp?.url &&
		lastLcp.element &&
		lastLcp.element.tagName === 'IMG'
	) {
		lcpImage = {
			url: lastLcp.url,
			loading: (
				lastLcp.element.getAttribute( 'loading' ) ?? ''
			).toLowerCase(),
		};
	}

	const supported: readonly string[] =
		( win as Window & typeof globalThis ).PerformanceObserver
			?.supportedEntryTypes ?? [];

	return {
		url,
		viewport: { width: win.innerWidth, height: win.innerHeight },
		document: {
			ttfb:
				nav && nav.responseStart > 0
					? nav.responseStart - nav.requestStart
					: null,
			load: nav && nav.loadEventEnd > 0 ? nav.loadEventEnd : null,
			bytes: nav ? nav.encodedBodySize || nav.transferSize || 0 : 0,
			decoded: nav ? nav.decodedBodySize || 0 : 0,
		},
		fcp,
		lcp: lastLcp ? lastLcp.startTime : null,
		lcpImage,
		cls: supported.includes( 'layout-shift' )
			? cumulativeShift( entries[ 'layout-shift' ] as ShiftEntry[] )
			: null,
		tbt: supported.includes( 'longtask' )
			? blockingTime( entries.longtask, fcp ?? 0 )
			: null,
		resources: resources( win ),
		images: images( win ),
		dom: win.document.getElementsByTagName( '*' ).length,
		blocked: blockedScripts( win ),
		cache: [],
	};
}
