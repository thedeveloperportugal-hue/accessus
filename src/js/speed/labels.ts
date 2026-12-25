/**
 * The page speed screen's wording and number formats.
 */

/**
 * WordPress dependencies
 */
import { __, _n, sprintf } from '@wordpress/i18n';

/**
 * Internal dependencies
 */
import type { Audit, AuditId, Metrics } from './constants';
import type { Rating } from './score';

/**
 * A whole number in the user's language.
 *
 * @param value Number.
 * @return Text.
 */
export function number( value: number ): string {
	return new Intl.NumberFormat().format( Math.round( value ) );
}

/**
 * A time: milliseconds under a second, else seconds.
 *
 * @param ms Milliseconds.
 * @return Text, e.g. "350 ms" or "1.2 s".
 */
export function duration( ms: number ): string {
	if ( ms < 1000 ) {
		/* translators: %s: number of milliseconds. */
		return sprintf( __( '%s ms', 'accessus' ), number( ms ) );
	}
	return sprintf(
		/* translators: %s: number of seconds, e.g. 1.2. */
		__( '%s s', 'accessus' ),
		new Intl.NumberFormat( undefined, {
			maximumFractionDigits: 1,
			minimumFractionDigits: 1,
		} ).format( ms / 1000 )
	);
}

/**
 * A size in bytes.
 *
 * @param bytes Bytes.
 * @return Text, e.g. "540 KB" or "2.1 MB".
 */
export function size( bytes: number ): string {
	if ( bytes < 1000 ) {
		/* translators: %s: number of bytes. */
		return sprintf( __( '%s B', 'accessus' ), number( bytes ) );
	}
	if ( bytes < 1000000 ) {
		/* translators: %s: number of kilobytes. */
		return sprintf( __( '%s KB', 'accessus' ), number( bytes / 1000 ) );
	}
	return sprintf(
		/* translators: %s: number of megabytes, e.g. 2.1. */
		__( '%s MB', 'accessus' ),
		new Intl.NumberFormat( undefined, { maximumFractionDigits: 1 } ).format(
			bytes / 1000000
		)
	);
}

/**
 * A layout shift score.
 *
 * @param cls CLS.
 * @return Text, e.g. "0.05".
 */
export function shift( cls: number ): string {
	return new Intl.NumberFormat( undefined, {
		maximumFractionDigits: 3,
		minimumFractionDigits: 2,
	} ).format( cls );
}

/**
 * How long ago a date was, or the date.
 *
 * @param iso RFC 3339.
 * @return Text.
 */
export function when( iso: string | null ): string {
	if ( ! iso ) {
		return '';
	}
	const date = new Date( iso );
	return Number.isNaN( date.getTime() )
		? ''
		: new Intl.DateTimeFormat( undefined, {
				dateStyle: 'medium',
				timeStyle: 'short',
			} ).format( date );
}

/**
 * What a rating means, in words: the colors only repeat it.
 *
 * @param value Rating.
 * @return Text.
 */
export function ratingText( value: Rating ): string {
	return {
		good: __( 'Good', 'accessus' ),
		average: __( 'Needs work', 'accessus' ),
		poor: __( 'Poor', 'accessus' ),
	}[ value ];
}

/**
 * The score's verdict.
 *
 * @param value Rating of the score.
 * @return Text.
 */
export function verdict( value: Rating ): string {
	return {
		good: __( 'Fast', 'accessus' ),
		average: __( 'Could be faster', 'accessus' ),
		poor: __( 'Slow', 'accessus' ),
	}[ value ];
}

/** The metrics shown, in order, with their names and what they mean. */
export const METRICS: Array< {
	key: keyof Metrics;
	label: () => string;
	help: () => string;
	format: ( value: number ) => string;
} > = [
	{
		key: 'lcp',
		label: () => __( 'Largest paint', 'accessus' ),
		help: () =>
			__(
				'When the main content, the largest image or text block, appears.',
				'accessus'
			),
		format: duration,
	},
	{
		key: 'fcp',
		label: () => __( 'First paint', 'accessus' ),
		help: () => __( 'When the first text or image appears.', 'accessus' ),
		format: duration,
	},
	{
		key: 'tbt',
		label: () => __( 'Blocking time', 'accessus' ),
		help: () =>
			__(
				'How long scripts kept the page from answering clicks and keys.',
				'accessus'
			),
		format: duration,
	},
	{
		key: 'cls',
		label: () => __( 'Layout shift', 'accessus' ),
		help: () =>
			__(
				'How much the content jumped while loading. Jumps make people lose their place and press the wrong thing.',
				'accessus'
			),
		format: shift,
	},
	{
		key: 'ttfb',
		label: () => __( 'Server response', 'accessus' ),
		help: () =>
			__(
				'How long the server took to start sending the page, without a page cache.',
				'accessus'
			),
		format: duration,
	},
	{
		key: 'load',
		label: () => __( 'Fully loaded', 'accessus' ),
		help: () =>
			__( 'When the page and all its files had loaded.', 'accessus' ),
		format: duration,
	},
	{
		key: 'bytes',
		label: () => __( 'Page size', 'accessus' ),
		help: () =>
			__( 'Everything a first-time visitor downloads.', 'accessus' ),
		format: size,
	},
	{
		key: 'requests',
		label: () => __( 'Requests', 'accessus' ),
		help: () => __( 'How many files the page loads.', 'accessus' ),
		format: number,
	},
];

/** Each audit's title, and what to do. */
const COPY: Record< AuditId, { title: () => string; fix: () => string } > = {
	'server-response': {
		title: () => __( 'Server response time', 'accessus' ),
		fix: () =>
			__(
				'Use a page cache plugin or your host’s cache, keep plugins to the ones you need, and choose hosting with a recent PHP version. The check measures the page without a cache, so cached pages may already be faster.',
				'accessus'
			),
	},
	'render-blocking': {
		title: () => __( 'Files that hold up the first paint', 'accessus' ),
		fix: () =>
			__(
				'Load scripts with “defer” or “async”, and combine or trim stylesheets. Many caching and optimization plugins can do this.',
				'accessus'
			),
	},
	'text-compression': {
		title: () => __( 'Text sent uncompressed', 'accessus' ),
		fix: () =>
			__(
				'Turn on gzip or Brotli compression on the server, or ask your host to. It usually makes these files several times smaller.',
				'accessus'
			),
	},
	'cache-headers': {
		title: () =>
			__( 'Files the browser may keep only briefly', 'accessus' ),
		fix: () =>
			__(
				'Let browsers keep images, scripts, stylesheets and fonts for weeks or months (a Cache-Control max-age), so returning visitors don’t download them again. A caching plugin or your host can set this.',
				'accessus'
			),
	},
	'image-size': {
		title: () => __( 'Images larger than they’re shown', 'accessus' ),
		fix: () =>
			__(
				'Upload images no larger than needed, or choose a smaller image size in the editor. WordPress serves smaller copies when the theme asks for them.',
				'accessus'
			),
	},
	'image-format': {
		title: () => __( 'Images in older formats', 'accessus' ),
		fix: () =>
			__(
				'Serve JPEG, PNG and GIF images as WebP or AVIF, which are much smaller at the same quality. WordPress can convert uploads, and image optimization plugins can convert existing ones. Use a video instead of a large animated GIF.',
				'accessus'
			),
	},
	'image-lazy': {
		title: () =>
			__( 'Images out of sight that load straight away', 'accessus' ),
		fix: () =>
			__(
				'Give images further down the page loading="lazy", so they load only when someone scrolls to them. WordPress does this for images in posts; check images your theme or page builder adds.',
				'accessus'
			),
	},
	'image-dimensions': {
		title: () => __( 'Images without a width and height', 'accessus' ),
		fix: () =>
			__(
				'Give each image its width and height (or a CSS aspect-ratio), so the page keeps its space while it loads and nothing jumps.',
				'accessus'
			),
	},
	'lcp-lazy': {
		title: () => __( 'Main image loaded late', 'accessus' ),
		fix: () =>
			__(
				'The largest image at the top of the page is set to load lazily, so the browser waits before fetching it. Remove loading="lazy" from it; fetchpriority="high" helps too.',
				'accessus'
			),
	},
	'page-weight': {
		title: () => __( 'Page size', 'accessus' ),
		fix: () =>
			__(
				'Big pages are slow on mobile data and cost visitors money. Start with the largest files listed here: images, videos, fonts and scripts.',
				'accessus'
			),
	},
	requests: {
		title: () => __( 'Number of requests', 'accessus' ),
		fix: () =>
			__(
				'Each file is one more request. Remove plugins and features the page doesn’t use, and combine small files.',
				'accessus'
			),
	},
	'missing-files': {
		title: () => __( 'Files not found', 'accessus' ),
		fix: () =>
			__(
				'The page asks for files the server doesn’t have, which costs a request each and can leave images missing for everyone. Update or remove the links to them.',
				'accessus'
			),
	},
	'dom-size': {
		title: () => __( 'Elements on the page', 'accessus' ),
		fix: () =>
			__(
				'Very large pages take longer to lay out and are harder to use with a screen reader. Page builders often nest many containers; simplify sections, and split very long pages.',
				'accessus'
			),
	},
	'third-party': {
		title: () => __( 'Files from other sites', 'accessus' ),
		fix: () =>
			__(
				'Fonts, analytics, chat, video and ads from other sites add requests and time. During the check, scripts from other sites don’t run (for your safety, as in the scans), so visitors may wait longer than measured here.',
				'accessus'
			),
	},
};

/** What each audit says when there's nothing to improve. */
const GOOD: Record< AuditId, () => string > = {
	'server-response': () => __( 'The server answers quickly.', 'accessus' ),
	'render-blocking': () =>
		__( 'Few files hold up the first paint.', 'accessus' ),
	'text-compression': () => __( 'Text files are compressed.', 'accessus' ),
	'cache-headers': () =>
		__(
			'Browsers may keep the site’s files for a week or more.',
			'accessus'
		),
	'image-size': () =>
		__( 'Images are no larger than they’re shown.', 'accessus' ),
	'image-format': () =>
		__( 'Images use modern formats, or are small.', 'accessus' ),
	'image-lazy': () =>
		__( 'Images out of sight wait until they’re needed.', 'accessus' ),
	'image-dimensions': () =>
		__( 'Images keep their space while they load.', 'accessus' ),
	'lcp-lazy': () => __( 'The main image loads straight away.', 'accessus' ),
	'page-weight': () => __( 'The page is a reasonable size.', 'accessus' ),
	requests: () =>
		__( 'The page loads a reasonable number of files.', 'accessus' ),
	'missing-files': () =>
		__( 'Every file the page asks for was found.', 'accessus' ),
	'dom-size': () =>
		__( 'The page has a reasonable number of elements.', 'accessus' ),
	'third-party': () =>
		__( 'The page loads nothing from other sites.', 'accessus' ),
};

/**
 * What an audit with nothing to improve says.
 *
 * @param id Audit.
 * @return Text.
 */
export function auditGood( id: AuditId ): string {
	return GOOD[ id ]?.() ?? auditTitle( id );
}

/**
 * An audit's title.
 *
 * @param id Audit.
 * @return Title.
 */
export function auditTitle( id: AuditId ): string {
	return COPY[ id ]?.title() ?? id;
}

/**
 * What to do about an audit.
 *
 * @param id Audit.
 * @return Text.
 */
export function auditFix( id: AuditId ): string {
	return COPY[ id ]?.fix() ?? '';
}

/**
 * What an audit found, in a sentence.
 *
 * @param a Audit.
 * @return Text, or '' when there's nothing to add.
 */
export function auditSummary( a: Audit ): string {
	const n = a.value ?? 0;
	switch ( a.id ) {
		case 'server-response':
			return a.value === null
				? __(
						'This browser didn’t say how long the server took.',
						'accessus'
					)
				: sprintf(
						/* translators: %s: a time, e.g. 350 ms. */
						__(
							'The server took %s to start sending the page.',
							'accessus'
						),
						duration( n )
					);
		case 'render-blocking':
			return sprintf(
				/* translators: %s: number of files. */
				_n(
					'%s file holds up the first paint.',
					'%s files hold up the first paint.',
					n,
					'accessus'
				),
				number( n )
			);
		case 'text-compression':
		case 'image-size':
		case 'image-format':
		case 'image-lazy':
		case 'image-dimensions':
		case 'missing-files':
		case 'cache-headers':
			if ( n === 0 ) {
				return a.id === 'cache-headers' && a.status === 'info'
					? __(
							'The site’s own files didn’t say how long browsers may keep them.',
							'accessus'
						)
					: '';
			}
			return a.savings_bytes > 0
				? sprintf(
						/* translators: 1: number of files, 2: a size, e.g. 540 KB. */
						_n(
							'%1$s file; about %2$s could be saved.',
							'%1$s files; about %2$s could be saved.',
							n,
							'accessus'
						),
						number( n ),
						size( a.savings_bytes )
					)
				: sprintf(
						/* translators: %s: number of files. */
						_n( '%s file.', '%s files.', n, 'accessus' ),
						number( n )
					);
		case 'lcp-lazy':
			return a.status === 'info'
				? __(
						'The largest element at the top of the page isn’t an image.',
						'accessus'
					)
				: '';
		case 'page-weight':
			return sprintf(
				/* translators: %s: a size, e.g. 2.1 MB. */
				__( 'A first-time visitor downloads %s.', 'accessus' ),
				size( n )
			);
		case 'requests':
			return sprintf(
				/* translators: %s: number of files. */
				_n(
					'The page loads %s file.',
					'The page loads %s files.',
					n,
					'accessus'
				),
				number( n )
			);
		case 'dom-size':
			return sprintf(
				/* translators: %s: number of elements. */
				_n(
					'The page has %s element.',
					'The page has %s elements.',
					n,
					'accessus'
				),
				number( n )
			);
		case 'third-party':
			return n === 0
				? __( 'The page loads nothing from other sites.', 'accessus' )
				: sprintf(
						/* translators: %s: number of sites. */
						_n(
							'The page uses %s other site.',
							'The page uses %s other sites.',
							n,
							'accessus'
						),
						number( n )
					);
	}
	return '';
}

/**
 * An item's detail, in words.
 *
 * @param id     Audit.
 * @param detail The item's detail as stored.
 * @return Text.
 */
export function itemDetail( id: AuditId, detail: string ): string {
	if ( id === 'cache-headers' ) {
		if ( detail === 'none' ) {
			return __( 'No caching set', 'accessus' );
		}
		const seconds = Number( detail );
		if ( seconds <= 0 ) {
			return __( 'Not kept', 'accessus' );
		}
		if ( seconds < 3600 ) {
			const minutes = Math.round( seconds / 60 );
			return sprintf(
				/* translators: %s: number of minutes. */
				_n( 'Kept %s minute', 'Kept %s minutes', minutes, 'accessus' ),
				number( minutes )
			);
		}
		if ( seconds < 86400 ) {
			const hours = Math.round( seconds / 3600 );
			return sprintf(
				/* translators: %s: number of hours. */
				_n( 'Kept %s hour', 'Kept %s hours', hours, 'accessus' ),
				number( hours )
			);
		}
		const days = Math.round( seconds / 86400 );
		return sprintf(
			/* translators: %s: number of days. */
			_n( 'Kept %s day', 'Kept %s days', days, 'accessus' ),
			number( days )
		);
	}
	if ( id === 'missing-files' ) {
		return sprintf(
			/* translators: %s: HTTP status code, e.g. 404. */
			__( 'Error %s', 'accessus' ),
			detail
		);
	}
	if ( id === 'third-party' ) {
		return detail === 'blocked'
			? __( 'Scripts not run during the check', 'accessus' )
			: '';
	}
	const words: Record< string, string > = {
		script: __( 'Script', 'accessus' ),
		stylesheet: __( 'Stylesheet', 'accessus' ),
		image: __( 'Image', 'accessus' ),
		font: __( 'Font', 'accessus' ),
		other: __( 'Other', 'accessus' ),
		jpg: 'JPEG',
		png: 'PNG',
		gif: 'GIF',
	};
	return words[ detail ] ?? detail;
}
