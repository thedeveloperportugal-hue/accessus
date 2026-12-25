/**
 * Link texts that say nothing about the destination (WCAG 2.4.4), in the most
 * common EU languages. Compared after normalizeLinkText(), so lower case and
 * without punctuation. Matches the whole link text only, never part of it.
 */
export const AMBIGUOUS_PHRASES = new Set( [
	// English
	'click',
	'click here',
	'click this',
	'here',
	'more',
	'read more',
	'learn more',
	'more info',
	'more information',
	'more details',
	'details',
	'continue',
	'continue reading',
	'go',
	'link',
	'this',
	'this link',
	'start',
	'view',
	'view more',
	'see more',
	'find out more',
	'download',
	// German
	'hier',
	'hier klicken',
	'mehr',
	'weiter',
	'weiterlesen',
	'mehr erfahren',
	'mehr lesen',
	// French
	'ici',
	'cliquez ici',
	'plus',
	'en savoir plus',
	'lire la suite',
	'suite',
	'voir plus',
	// Spanish
	'aquí',
	'haga clic aquí',
	'haz clic aquí',
	'más',
	'leer más',
	'ver más',
	'seguir leyendo',
	// Italian
	'qui',
	'clicca qui',
	'di più',
	'leggi di più',
	'scopri di più',
	'continua',
	'continua a leggere',
	// Dutch
	'klik hier',
	'meer',
	'lees meer',
	'verder lezen',
	// Polish
	'tutaj',
	'kliknij tutaj',
	'więcej',
	'czytaj więcej',
] );

/**
 * Behaviour suffixes added to link text by themes and fixes, removed before
 * comparison so "Read more (opens in a new tab)" is still recognized.
 */
const SUFFIXES = [
	/\(?\s*opens? in (?:a )?new (?:tab|window)\s*\)?/giu,
	/\(?\s*external link\s*\)?/giu,
	/\(?\s*öffnet in (?:einem )?neuen (?:tab|fenster)\s*\)?/giu,
	/\(?\s*s['’]ouvre dans (?:un )?nouvel (?:onglet|fenêtre)\s*\)?/giu,
	/\(?\s*se abre en (?:una )?nueva (?:pestaña|ventana)\s*\)?/giu,
];

/**
 * Normalize link text for comparison: behaviour suffixes removed, punctuation
 * and symbols removed, whitespace collapsed, lower case. Unicode-aware.
 *
 * @param text Accessible name of the link.
 * @return Normalized text.
 */
export function normalizeLinkText( text: string ): string {
	let normalized = text.normalize( 'NFC' );
	for ( const suffix of SUFFIXES ) {
		normalized = normalized.replace( suffix, ' ' );
	}
	return normalized
		.replace( /[\p{P}\p{S}]+/gu, ' ' )
		.replace( /\s+/gu, ' ' )
		.trim()
		.toLocaleLowerCase();
}
