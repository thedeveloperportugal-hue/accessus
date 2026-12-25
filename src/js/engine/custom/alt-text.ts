/**
 * Low-quality alternative text (WCAG 1.1.1) for img_alt_invalid, in the most
 * common EU languages. Deliberately conservative: a generic word only counts
 * when it is the whole alt text ("logo", not "Acme logo"), so real descriptions
 * that happen to contain one are not reported.
 */

/**
 * Internal dependencies
 */
import { normalizeText } from './names';

/** Whole alt texts that describe nothing. Compared after normalizeText(). */
export const GENERIC_ALT = new Set( [
	// English
	'image',
	'an image',
	'picture',
	'pic',
	'photo',
	'photograph',
	'graphic',
	'drawing',
	'painting',
	'artwork',
	'illustration',
	'logo',
	'icon',
	'button',
	'arrow',
	'bullet',
	'more',
	'spacer',
	'blank',
	'placeholder',
	'untitled',
	'chart',
	'table',
	'diagram',
	'graph',
	'banner',
	'thumbnail',
	// German
	'bild',
	'foto',
	'grafik',
	'abbildung',
	'symbol',
	'platzhalter',
	// French
	'photo',
	'graphique',
	'icône',
	'icone',
	'image d illustration',
	// Spanish
	'imagen',
	'gráfico',
	'grafico',
	'logotipo',
	'icono',
	// Italian
	'immagine',
	'grafica',
	'icona',
	// Dutch
	'afbeelding',
	'grafiek',
	'pictogram',
	// Polish
	'obraz',
	'obrazek',
	'zdjęcie',
	'grafika',
	'ikona',
] );

/** Prefixes that add nothing; screen readers already say "image". */
export const REDUNDANT_PREFIXES = [
	// English
	'image of ',
	'picture of ',
	'photo of ',
	'graphic of ',
	'an image of ',
	'a picture of ',
	'a photo of ',
	// German
	'bild von ',
	'foto von ',
	'grafik von ',
	// French
	'image de ',
	'image d ',
	'photo de ',
	// Spanish
	'imagen de ',
	'foto de ',
	// Italian
	'immagine di ',
	'foto di ',
	// Dutch
	'afbeelding van ',
	'foto van ',
];

/** English suffixes that add nothing ("Hero image"). Not used for compound languages. */
export const REDUNDANT_SUFFIXES = [ ' image', ' graphic', ' picture' ];

const IMAGE_EXTENSION =
	/\.(apng|avif|bmp|gif|ico|jpe?g|jfif|pjpe?g|pjp|png|svg|tiff?|webp|heic)\b/i;

/** Default names cameras, phones and screenshot tools give files. */
const CAMERA_NAME =
	/^(img|dsc|dscn|dscf|pxl|mvimg|photo|image|screenshot|screen shot|bildschirmfoto|capture d écran)[\s_-]*\d/i;

/**
 * Why an alt text is low quality, or null when it is fine.
 *
 * @param alt      The alt attribute (non-empty).
 * @param fileName File name of the image without extension, lower case.
 * @return Reason code, or null.
 */
export function altTextProblem(
	alt: string,
	fileName: string
): 'filename' | 'generic' | 'redundant-word' | 'numeric' | null {
	const raw = alt.trim().replace( /\s+/g, ' ' );
	if ( IMAGE_EXTENSION.test( raw ) || CAMERA_NAME.test( raw ) ) {
		return 'filename';
	}
	// "hero_banner_v2": no spaces, underscores, so a file name or an ID.
	if ( /^[\w.-]+$/u.test( raw ) && raw.includes( '_' ) ) {
		return 'filename';
	}

	const text = normalizeText( raw );
	if ( text === '' ) {
		return 'generic';
	}
	if (
		fileName &&
		normalizeText( fileName ) === text &&
		/[-_]/.test( fileName )
	) {
		return 'filename';
	}
	if ( /^\d+$/.test( text.replace( /\s/g, '' ) ) ) {
		return 'numeric';
	}
	if ( GENERIC_ALT.has( text ) ) {
		return 'generic';
	}
	if (
		REDUNDANT_PREFIXES.some( ( prefix ) =>
			`${ text } `.startsWith( prefix )
		) ||
		REDUNDANT_SUFFIXES.some( ( suffix ) => ` ${ text }`.endsWith( suffix ) )
	) {
		return 'redundant-word';
	}
	return null;
}
