/**
 * Media rules (M1-01a): transcripts, video and sliders. These flag content a
 * person has to review; they scan hidden elements too, because a video in a
 * closed tab or a slider waiting for JavaScript is still content.
 * Fixtures: tests/js/rules/fixtures.ts.
 */

/**
 * Internal dependencies
 */
import { ENGINE_EXCLUDE } from '../constants';
import type { CustomRule } from './framework';
import { describedByText } from './names';
import { AUDIO_HOSTS, VIDEO_HOSTS, fileExtension, isHost } from './urls';

/** Video file types. .ogg is left out: it is usually audio. */
export const VIDEO_EXTENSIONS = [
	'3gp',
	'asf',
	'avi',
	'flv',
	'm4v',
	'mkv',
	'mov',
	'mp4',
	'mpeg',
	'mpg',
	'mpv',
	'ogv',
	'webm',
	'wmv',
];

/** Audio file types. */
export const AUDIO_EXTENSIONS = [
	'aac',
	'flac',
	'm4a',
	'mp3',
	'oga',
	'ogg',
	'opus',
	'wav',
	'wma',
];

/** Words that point to a transcript, in the most common EU languages. */
export const TRANSCRIPT_WORDS = [
	// English
	'transcript',
	'transcription',
	'text version',
	'written version',
	// German
	'transkript',
	'transkription',
	'abschrift',
	'textversion',
	// French ("transcription" above)
	'version texte',
	'version textuelle',
	// Spanish
	'transcripción',
	'transcripcion',
	'versión de texto',
	// Italian
	'trascrizione',
	'versione testuale',
	// Dutch
	'transcriptie',
	'tekstversie',
	// Polish
	'transkrypcja',
	'wersja tekstowa',
];

/** Class names of common slider and carousel scripts (compared in lower case). */
export const SLIDER_CLASSES = [
	'slider',
	'carousel',
	'owl-carousel',
	'soliloquy-container',
	'n2-section-smartslider',
	'n2-ss-slider',
	'metaslider',
	'master-slider',
	'rev_slider',
	'royalslider',
	'wonderpluginslider',
	'meteor-slides',
	'flexslider',
	'slick-slider',
	'uagb-slick-carousel',
	'swiper',
	'swiper-container',
	'splide',
	'glide',
	'glide--slider',
	'flickity-slider',
	'keen-slider',
	'bxslider',
	'bx-wrapper',
	'siema',
	'tns-slider',
	'spacegallery',
	'blueimp-gallery',
	'seq-active',
	'wp-block-jetpack-slideshow',
	'elementor-slides',
	'elementor-image-carousel',
];

/** Containers around embedded media in WordPress and common themes. */
const MEDIA_CONTAINER =
	'figure, .wp-block-embed, .wp-block-video, .wp-block-audio, .media-wrapper, .wp-video, .wp-audio-shortcode';

const isExcluded = ( el: Element ) =>
	ENGINE_EXCLUDE.some( ( selector ) => !! el.closest( selector ) );

const text = ( el: Element | null | undefined ) =>
	( el?.textContent ?? '' ).replace( /\s+/g, ' ' ).trim();

const mentionsTranscript = ( value: string ) => {
	const lower = value.toLowerCase();
	return TRANSCRIPT_WORDS.some( ( word ) => lower.includes( word ) );
};

/**
 * Whether audio or video is embedded or linked: <audio>, <video>, an iframe
 * from a media host, or a link to a media file.
 *
 * @param el Element.
 * @return True for media.
 */
const isMedia = ( el: Element ): boolean => {
	const doc = el.ownerDocument;
	switch ( el.localName ) {
		case 'audio':
		case 'video':
			return true;
		case 'iframe':
			return isHost( el.getAttribute( 'src' ), doc, [
				...VIDEO_HOSTS,
				...AUDIO_HOSTS,
			] );
		case 'a': {
			const ext = fileExtension( el.getAttribute( 'href' ), doc );
			return (
				VIDEO_EXTENSIONS.includes( ext ) ||
				AUDIO_EXTENSIONS.includes( ext )
			);
		}
		default:
			return false;
	}
};

/**
 * Whether a transcript is associated with the media or written next to it.
 *
 * @param el Media element or link.
 * @return True when a transcript was found.
 */
const hasTranscript = ( el: Element ): boolean => {
	const doc = el.ownerDocument;

	// Able Player transcripts.
	const transcriptId = el.getAttribute( 'data-transcript-div' );
	if ( transcriptId && text( doc.getElementById( transcriptId ) ) ) {
		return true;
	}
	if (
		el.id &&
		text( doc.getElementById( `ableplayer-transcript-${ el.id }` ) )
	) {
		return true;
	}
	const able = el.closest( '.able-wrapper' );
	if ( able && text( able.querySelector( '.able-transcript-container' ) ) ) {
		return true;
	}

	if ( mentionsTranscript( describedByText( el ) ) ) {
		return true;
	}

	// Nearby text: the element's and its parent's neighbors, the caption, and a
	// few elements after the media container.
	const pieces: string[] = [ text( el.localName === 'a' ? el : null ) ];
	const neighbors = ( node: Element | null ) => {
		pieces.push(
			text( node?.previousElementSibling ),
			text( node?.nextElementSibling )
		);
	};
	neighbors( el );
	if ( el.parentElement && el.parentElement.children.length === 1 ) {
		neighbors( el.parentElement );
	}
	const container = el.closest( MEDIA_CONTAINER );
	if ( container ) {
		pieces.push( text( container.querySelector( 'figcaption' ) ) );
		let next = container.nextElementSibling;
		for ( let i = 0; next && i < 3; i++, next = next.nextElementSibling ) {
			pieces.push( text( next ) );
		}
	}
	return mentionsTranscript( pieces.join( ' ' ) );
};

/**
 * Whether an element is a video: <video>, an embed from a video host or of a
 * video file, or a <source> of a video file outside <video>/<audio>.
 *
 * @param el Element.
 * @return True for video.
 */
const isVideo = ( el: Element ): boolean => {
	const doc = el.ownerDocument;
	const name = el.localName;
	if ( name === 'video' ) {
		return true;
	}
	if ( name === 'source' ) {
		const parent = el.parentElement?.localName;
		if ( parent === 'video' || parent === 'audio' ) {
			return false;
		}
	}
	const src = el.getAttribute( name === 'object' ? 'data' : 'src' );
	if ( name === 'iframe' || name === 'embed' || name === 'object' ) {
		if ( isHost( src, doc, VIDEO_HOSTS ) ) {
			return true;
		}
	}
	const type = ( el.getAttribute( 'type' ) ?? '' ).toLowerCase();
	return (
		type.startsWith( 'video/' ) ||
		VIDEO_EXTENSIONS.includes( fileExtension( src, doc ) )
	);
};

/**
 * Whether an element is a slider or carousel container.
 *
 * @param el Element.
 * @return True for sliders.
 */
const isSlider = ( el: Element ): boolean => {
	if (
		el.hasAttribute( 'data-jssor-slider' ) ||
		el.hasAttribute( 'data-layerslider-uid' )
	) {
		return true;
	}
	const roleDescription = ( el.getAttribute( 'aria-roledescription' ) ?? '' )
		.trim()
		.toLowerCase();
	if ( [ 'carousel', 'slider', 'slideshow' ].includes( roleDescription ) ) {
		return true;
	}
	const classes = ( el.getAttribute( 'class' ) ?? '' )
		.toLowerCase()
		.split( /\s+/ );
	return classes.some( ( name ) => SLIDER_CLASSES.includes( name ) );
};

/**
 * Whether an ancestor is a slider (then the ancestor is the one reported).
 *
 * @param el Element.
 * @return True when inside another slider.
 */
const hasSliderAncestor = ( el: Element ): boolean => {
	for ( let node = el.parentElement; node; node = node.parentElement ) {
		if ( isSlider( node ) ) {
			return true;
		}
	}
	return false;
};

export const MEDIA_RULES: readonly CustomRule[] = [
	{
		id: 'accessus-missing-transcript',
		description:
			'Audio and video need a transcript (WCAG 1.2.1 for audio-only and video-only content), linked or placed next to the media.',
		selector: 'audio, video, iframe, a[href]',
		excludeHidden: false,
		matches: ( el ) =>
			! isExcluded( el ) &&
			el.getAttribute( 'aria-hidden' ) !== 'true' &&
			! el.classList.contains( 'wp-block-cover__video-background' ) &&
			isMedia( el ),
		evaluate: hasTranscript,
	},
	{
		id: 'accessus-video-present',
		description:
			'A video is on the page: check captions, audio description and that it can be paused.',
		selector: 'video, iframe, embed, object, source',
		excludeHidden: false,
		matches: ( el ) => ! isExcluded( el ) && isVideo( el ),
		evaluate: () => false,
	},
	{
		id: 'accessus-blinking-scrolling',
		description:
			'Blinking or scrolling text (<blink>, <marquee>, text-decoration: blink) moves without a way to stop it.',
		selector: 'blink, marquee, [style]',
		// Visual rule: aria-hidden content is still seen (hidden-content policy, constants.ts).
		excludeHidden: false,
		matches: ( el ) =>
			! isExcluded( el ) &&
			( el.localName === 'blink' ||
				el.localName === 'marquee' ||
				/text-decoration[^;]*\bblink\b/i.test(
					el.getAttribute( 'style' ) ?? ''
				) ),
		evaluate: () => false,
	},
	{
		id: 'accessus-slider-present',
		description:
			'A slider or carousel is on the page: check keyboard use, pause controls and announcements.',
		selector:
			'[class], [data-jssor-slider], [data-layerslider-uid], [aria-roledescription]',
		excludeHidden: false,
		// Only the outermost slider is reported, not its inner wrappers.
		matches: ( el ) =>
			! isExcluded( el ) && isSlider( el ) && ! hasSliderAncestor( el ),
		evaluate: () => false,
	},
];
