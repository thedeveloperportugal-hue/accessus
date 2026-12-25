#!/usr/bin/env node
/**
 * The statement's languages (M3-08): its text in each language, checked and
 * reviewed, and compiled for the plugin.
 *
 * - **Strings:** everything the published statement says, from the legal
 *   content (statement/fields.json, authorities.json, phrases.json) and the
 *   wording of the rules that can be listed in it (rules/*.json). The
 *   statement's own text domain, accessus-statement, so it's apart from
 *   the admin's.
 * - **Translations:** languages/statement/<locale>.po, one per language,
 *   from the POT (`pot`). Each is checked: every string translated and not
 *   fuzzy, the same placeholders, and as many plural forms as its
 *   Plural-Forms says.
 * - **Review:** like the legal content, a translation is legal text, so a
 *   reviewer for that country approves it (`--approve de_DE --by "Name"`).
 *   The review's hash covers the English and the translation, so a change to
 *   either makes it unreviewed again.
 * - **Build:** only a translation that's complete, without mistakes, and
 *   reviewed as it is now is compiled, to languages/statement/<locale>.json.
 *   That file is what makes a language available in the plugin
 *   (Statement\Languages::available()). Others are removed.
 *
 * Usage:
 *   node tools/statement-i18n.mjs pot                       write languages/statement/accessus-statement.pot
 *   node tools/statement-i18n.mjs build                     check, then compile the reviewed languages
 *   node tools/statement-i18n.mjs check                     check only; fail on mistakes
 *   node tools/statement-i18n.mjs --approve de_DE --by "Name"
 *                                                           record a review of that translation, as it is now
 */

import { createHash } from 'node:crypto';
import {
	existsSync,
	mkdirSync,
	readdirSync,
	readFileSync,
	rmSync,
	writeFileSync,
} from 'node:fs';
import { dirname, join, resolve } from 'node:path';
import { fileURLToPath } from 'node:url';

const root = resolve( dirname( fileURLToPath( import.meta.url ) ), '..' );

/** The statement's text domain. */
export const DOMAIN = 'accessus-statement';

/** Each language's locale, as Statement\Languages::LOCALES. */
export const LOCALES = {
	de: 'de_DE',
	fr: 'fr_FR',
	es: 'es_ES',
	it: 'it_IT',
	nl: 'nl_NL',
	pl: 'pl_PL',
};

/** Where the translations are. */
export const DIR = join( root, 'languages', 'statement' );

/** The reviews, by locale. */
const REVIEWS = 'reviews.json';

const REVIEW = [ 'reviewed_by', 'reviewed_at', 'reviewed_hash' ];
const ONLY_PLACEHOLDERS = /^(\{[a-z0-9_]+\}\s*)+$/;

/**
 * Read a JSON file.
 *
 * @param {string} path Path.
 * @return {Object} Data.
 */
const json = ( path ) => JSON.parse( readFileSync( path, 'utf8' ) );

/**
 * Everything the published statement says, in English, in the order the
 * statement uses it. Each has a msgid, a msgid_plural for text with a
 * number, the translators' comment, and where it's from.
 *
 * @param {string} base The plugin's folder.
 * @return {Array<{msgid: string, plural?: string, comment: string, refs: string[]}>} Strings.
 */
export function strings( base = root ) {
	const found = new Map();
	const add = ( msgid, ref, comment = '', plural = undefined ) => {
		if ( typeof msgid !== 'string' || msgid.trim() === '' ) {
			return;
		}
		if ( ONLY_PLACEHOLDERS.test( msgid ) ) {
			return;
		}
		const known = found.get( msgid );
		if ( known ) {
			known.refs.push( ref );
			if ( comment && ! known.comment.includes( comment ) ) {
				known.comment = [ known.comment, comment ]
					.filter( Boolean )
					.join( ' ' );
			}
			if ( known.plural !== plural ) {
				known.conflict = true;
			}
			return;
		}
		found.set( msgid, {
			msgid,
			...( plural ? { plural } : {} ),
			comment,
			refs: [ ref ],
		} );
	};
	const placeholders =
		'Keep {placeholders} as they are: the site owner’s answers go there.';

	const fields = json( join( base, 'statement', 'fields.json' ) );
	for ( const field of fields.entries ) {
		const where = `statement/fields.json:${ field.id }`;
		add( field.heading, `${ where }.heading`, 'A heading.' );
		add(
			field.text,
			`${ where }.text`,
			field.text?.includes( '{' ) ? placeholders : ''
		);
		add( field.link_text, `${ where }.link_text`, 'A link’s text.' );
		add( field.empty_text, `${ where }.empty_text` );
		for ( const option of field.options ?? [] ) {
			add(
				option.text,
				`${ where }.${ option.id }`,
				option.text?.includes( '{' ) ? placeholders : ''
			);
		}
		for ( const item of field.item_fields ?? [] ) {
			for ( const option of item.options ?? [] ) {
				add( option.text, `${ where }.${ item.id }.${ option.id }` );
			}
		}
	}

	const authorities = json( join( base, 'statement', 'authorities.json' ) );
	for ( const state of authorities.entries ) {
		const where = `statement/authorities.json:${ state.id }`;
		add(
			state.in_text ?? state.name,
			where,
			'A member state, as it reads in a sentence.'
		);
	}

	const phrases = json( join( base, 'statement', 'phrases.json' ) );
	for ( const phrase of phrases.entries ) {
		const where = `statement/phrases.json:${ phrase.id }`;
		if ( phrase.text !== undefined ) {
			add( phrase.text, where, phrase.comment );
		} else {
			add( phrase.one, where, phrase.comment, phrase.other );
		}
	}

	const rulesDir = join( base, 'rules' );
	for ( const file of readdirSync( rulesDir )
		.filter( ( name ) => name.endsWith( '.json' ) )
		.sort() ) {
		const rule = json( join( rulesDir, file ) );
		if ( rule.type !== 'violation' ) {
			continue;
		}
		const where = `rules/${ file }`;
		add(
			`${ rule.copy.title }.`,
			`${ where }:title`,
			'A type of accessibility issue, listed in the statement.'
		);
		add(
			rule.copy.summary.one,
			`${ where }:summary`,
			'%d: a number of issues. Listed in the statement.',
			rule.copy.summary.other
		);
	}
	return [ ...found.values() ];
}

/**
 * A string as a PO line's quoted text.
 *
 * @param {string} value Text.
 * @return {string} Quoted.
 */
function quote( value ) {
	return `"${ value
		.replace( /\\/g, '\\\\' )
		.replace( /"/g, '\\"' )
		.replace( /\n/g, '\\n' )
		.replace( /\t/g, '\\t' ) }"`;
}

/**
 * The POT.
 *
 * @param {ReturnType<typeof strings>} list Strings.
 * @return {string} POT.
 */
export function pot( list ) {
	const out = [
		'# The accessibility statement’s text (accessus, M3-08).',
		'# Translations are legal text: see docs/dev/legal-content.md.',
		'msgid ""',
		'msgstr ""',
		'"Content-Type: text/plain; charset=UTF-8\\n"',
		`"X-Domain: ${ DOMAIN }\\n"`,
		'',
	];
	for ( const entry of list ) {
		if ( entry.comment ) {
			out.push( `#. ${ entry.comment }` );
		}
		out.push( ...entry.refs.map( ( ref ) => `#: ${ ref }` ) );
		if ( /%(\d\$)?[sd]/.test( entry.msgid + ( entry.plural ?? '' ) ) ) {
			out.push( '#, php-format' );
		}
		out.push( `msgid ${ quote( entry.msgid ) }` );
		if ( entry.plural !== undefined ) {
			out.push( `msgid_plural ${ quote( entry.plural ) }` );
			out.push( 'msgstr[0] ""', 'msgstr[1] ""' );
		} else {
			out.push( 'msgstr ""' );
		}
		out.push( '' );
	}
	return out.join( '\n' );
}

/**
 * A PO line's quoted text, read.
 *
 * @param {string} quoted `"…"`.
 * @return {string} Text.
 */
function unquote( quoted ) {
	return JSON.parse(
		quoted.replace( /\\t/g, '\\t' ).replace( /[\u0000-\u001f]/g, ' ' )
	);
}

/**
 * Read a PO file.
 *
 * @param {string} text PO.
 * @return {{headers: Record<string, string>, entries: Array<{msgid: string, plural?: string, msgstr: string[], fuzzy: boolean}>}} Its headers and entries.
 */
export function parsePo( text ) {
	const entries = [];
	let entry = null;
	let field = null;
	const finish = () => {
		if ( entry && entry.msgid !== undefined ) {
			entries.push( entry );
		}
		entry = null;
		field = null;
	};
	for ( const raw of text.split( /\r?\n/ ) ) {
		const line = raw.trim();
		if ( line === '' ) {
			finish();
			continue;
		}
		if ( line.startsWith( '#' ) ) {
			if ( entry?.msgid !== undefined ) {
				finish();
			}
			entry ??= { msgstr: [], fuzzy: false };
			if ( line.startsWith( '#,' ) && line.includes( 'fuzzy' ) ) {
				entry.fuzzy = true;
			}
			continue;
		}
		const match = line.match(
			/^(msgctxt|msgid_plural|msgid|msgstr(?:\[(\d+)\])?)\s+(".*")$/
		);
		if ( match ) {
			const [ , key, index, value ] = match;
			if ( key === 'msgid' && entry?.msgid !== undefined ) {
				finish();
			}
			entry ??= { msgstr: [], fuzzy: false };
			if ( key === 'msgid' ) {
				entry.msgid = unquote( value );
				field = [ 'msgid' ];
			} else if ( key === 'msgid_plural' ) {
				entry.plural = unquote( value );
				field = [ 'plural' ];
			} else if ( key === 'msgctxt' ) {
				entry.context = unquote( value );
				field = [ 'context' ];
			} else {
				const at = Number( index ?? 0 );
				entry.msgstr[ at ] = unquote( value );
				field = [ 'msgstr', at ];
			}
			continue;
		}
		if ( line.startsWith( '"' ) && entry && field ) {
			const more = unquote( line );
			if ( field[ 0 ] === 'msgstr' ) {
				entry.msgstr[ field[ 1 ] ] += more;
			} else {
				entry[ field[ 0 ] ] += more;
			}
		}
	}
	finish();
	const head = entries.find( ( item ) => item.msgid === '' );
	const headers = {};
	for ( const line of ( head?.msgstr[ 0 ] ?? '' ).split( '\n' ) ) {
		const at = line.indexOf( ':' );
		if ( at > 0 ) {
			headers[ line.slice( 0, at ).trim() ] = line.slice( at + 1 ).trim();
		}
	}
	return {
		headers,
		entries: entries.filter( ( item ) => item.msgid !== '' ),
	};
}

/**
 * The placeholders in a text, sorted: {field}, %s, %d, %1$s.
 *
 * @param {string} value Text.
 * @return {string} A key.
 */
function placeholdersOf( value ) {
	return ( value.match( /\{[a-z0-9_]+\}|%(?:\d\$)?[sd]/g ) ?? [] )
		.map( ( p ) => p.replace( /^%(\d\$)?d$/, '%$1s' ) )
		.sort()
		.join( ' ' );
}

/**
 * Check one translation against the strings.
 *
 * @param {ReturnType<typeof parsePo>} po   The translation.
 * @param {ReturnType<typeof strings>} list Strings.
 * @return {{problems: string[], missing: number, nplurals: number, plural: string}} Mistakes (always fail), strings not translated yet, and its plural rule.
 */
export function checkPo( po, list ) {
	const problems = [];
	const rule = /nplurals\s*=\s*(\d+)\s*;\s*plural\s*=\s*([^;]+);?/.exec(
		po.headers[ 'Plural-Forms' ] ?? ''
	);
	if ( ! rule ) {
		problems.push( 'no Plural-Forms header' );
	}
	const nplurals = rule ? Number( rule[ 1 ] ) : 2;
	const plural = rule ? rule[ 2 ].trim() : 'n != 1';
	const byId = new Map(
		po.entries.map( ( entry ) => [ entry.msgid, entry ] )
	);
	let missing = 0;
	for ( const string of list ) {
		const entry = byId.get( string.msgid );
		const forms = string.plural === undefined ? 1 : nplurals;
		const msgstr = entry?.msgstr ?? [];
		if (
			! entry ||
			entry.fuzzy ||
			msgstr.length < forms ||
			msgstr.slice( 0, forms ).some( ( s ) => ! s || ! s.trim() )
		) {
			missing++;
			continue;
		}
		if ( string.plural !== undefined && msgstr.length > nplurals ) {
			problems.push(
				`"${ string.msgid }": ${ msgstr.length } plural forms, but Plural-Forms says ${ nplurals }`
			);
		}
		const expected = placeholdersOf( string.plural ?? string.msgid );
		for ( const form of msgstr.slice( 0, forms ) ) {
			// A singular form for exactly one may leave out the number.
			const found = placeholdersOf( form );
			if (
				found !== expected &&
				! (
					string.plural !== undefined &&
					found ===
						placeholdersOf(
							string.plural.replace( /%(\d\$)?[sd]/, '' )
						)
				)
			) {
				problems.push(
					`"${ string.msgid }": the translation “${ form }” has ${
						found || 'no placeholders'
					}, not ${ expected }`
				);
			}
		}
		if (
			string.refs.includes( 'statement/phrases.json:date_format' ) &&
			! /^[djmnFY\s.,/\-–]+$/u.test( msgstr[ 0 ] )
		) {
			problems.push(
				`date_format: “${ msgstr[ 0 ] }” may use only d, j, m, n, F, Y, spaces and punctuation`
			);
		}
	}
	return { problems, missing, nplurals, plural };
}

/**
 * The hash of a translation as reviewed: each string in English and its
 * translation, in order.
 *
 * @param {ReturnType<typeof parsePo>} po   The translation.
 * @param {ReturnType<typeof strings>} list Strings.
 * @return {string} SHA-256, hex.
 */
export function reviewHash( po, list ) {
	const byId = new Map(
		po.entries.map( ( entry ) => [ entry.msgid, entry ] )
	);
	const pairs = list.map( ( string ) => [
		string.msgid,
		string.plural ?? null,
		byId.get( string.msgid )?.msgstr ?? [],
	] );
	return createHash( 'sha256' )
		.update(
			JSON.stringify( [ po.headers[ 'Plural-Forms' ] ?? '', pairs ] )
		)
		.digest( 'hex' );
}

/**
 * What the plugin loads for a translation.
 *
 * @param {string}                     locale Locale.
 * @param {ReturnType<typeof parsePo>} po     The translation.
 * @param {ReturnType<typeof strings>} list   Strings.
 * @param {string}                     plural Its plural rule.
 * @return {Object} The compiled translation.
 */
export function compile( locale, po, list, plural ) {
	const byId = new Map(
		po.entries.map( ( entry ) => [ entry.msgid, entry ] )
	);
	const messages = {};
	for ( const string of list ) {
		const msgstr = byId.get( string.msgid ).msgstr;
		messages[ string.msgid ] =
			string.plural === undefined ? msgstr[ 0 ] : msgstr;
	}
	return { domain: DOMAIN, locale, plural, messages };
}

/**
 * Each translation's state.
 *
 * @param {string}                     dir  The translations' folder.
 * @param {ReturnType<typeof strings>} list Strings.
 * @return {Array<{locale: string, file: string, problems: string[], missing: number, review: Object|null, current: boolean, plural: string, po: Object}>} One per .po file.
 */
export function translations( dir, list ) {
	if ( ! existsSync( dir ) ) {
		return [];
	}
	const reviews = existsSync( join( dir, REVIEWS ) )
		? json( join( dir, REVIEWS ) )
		: {};
	const known = Object.values( LOCALES );
	return readdirSync( dir )
		.filter( ( name ) => name.endsWith( '.po' ) )
		.sort()
		.map( ( file ) => {
			const locale = file.slice( 0, -3 );
			const po = parsePo( readFileSync( join( dir, file ), 'utf8' ) );
			const checked = checkPo( po, list );
			if ( ! known.includes( locale ) ) {
				checked.problems.unshift(
					`not one of the statement’s languages (${ known.join( ', ' ) })`
				);
			}
			const review = reviews[ locale ] ?? null;
			const reviewed = review && REVIEW.every( ( key ) => review[ key ] );
			return {
				locale,
				file,
				po,
				problems: checked.problems,
				missing: checked.missing,
				plural: checked.plural,
				review: reviewed ? review : null,
				current:
					Boolean( reviewed ) &&
					review.reviewed_hash === reviewHash( po, list ),
			};
		} );
}

/**
 * Record a review of a translation, as it is now.
 *
 * @param {string}                     dir    The translations' folder.
 * @param {ReturnType<typeof strings>} list   Strings.
 * @param {string}                     locale Locale.
 * @param {string}                     by     Who reviewed it.
 * @param {string}                     date   When, YYYY-MM-DD.
 * @return {void}
 */
export function approve( dir, list, locale, by, date ) {
	if ( typeof by !== 'string' || by.trim() === '' ) {
		throw new Error( 'Say who reviewed it: --by "Name".' );
	}
	const found = translations( dir, list ).find(
		( item ) => item.locale === locale
	);
	if ( ! found ) {
		throw new Error( `No translation ${ locale }.po in ${ dir }.` );
	}
	if ( found.problems.length || found.missing ) {
		throw new Error(
			`${ locale } can’t be approved: ${ found.missing } strings not translated, ${ found.problems.length } mistakes.`
		);
	}
	const path = join( dir, REVIEWS );
	const reviews = existsSync( path ) ? json( path ) : {};
	reviews[ locale ] = {
		reviewed_by: by.trim(),
		reviewed_at: date,
		reviewed_hash: reviewHash( found.po, list ),
	};
	writeFileSync( path, JSON.stringify( reviews, null, '\t' ) + '\n' );
}

/**
 * Compile the translations that are ready, and remove the rest's.
 *
 * @param {string}                     dir  The translations' folder.
 * @param {ReturnType<typeof strings>} list Strings.
 * @return {string[]} The locales compiled.
 */
export function build( dir, list ) {
	mkdirSync( dir, { recursive: true } );
	const ready = [];
	const all = translations( dir, list );
	for ( const item of all ) {
		const out = join( dir, `${ item.locale }.json` );
		if ( ! item.problems.length && ! item.missing && item.current ) {
			writeFileSync(
				out,
				JSON.stringify(
					compile( item.locale, item.po, list, item.plural )
				) + '\n'
			);
			ready.push( item.locale );
		}
	}
	for ( const name of readdirSync( dir ) ) {
		const locale = name.replace( /\.json$/, '' );
		if (
			name.endsWith( '.json' ) &&
			name !== REVIEWS &&
			! ready.includes( locale )
		) {
			rmSync( join( dir, name ) );
		}
	}
	return ready;
}

/**
 * The command.
 *
 * @param {string[]} argv Arguments.
 * @param {string}   base The plugin's folder.
 * @return {number} Exit code.
 */
export function main( argv, base = root ) {
	/* eslint-disable no-console */
	const list = strings( base );
	const conflicts = list.filter( ( item ) => item.conflict );
	if ( conflicts.length ) {
		console.error(
			`The same English text is used with and without a number: ${ conflicts
				.map( ( item ) => `"${ item.msgid }"` )
				.join( ', ' ) }`
		);
		return 1;
	}
	const dir = join( base, 'languages', 'statement' );
	if ( argv[ 0 ] === 'pot' ) {
		mkdirSync( dir, { recursive: true } );
		writeFileSync( join( dir, `${ DOMAIN }.pot` ), pot( list ) );
		console.log(
			`Wrote languages/statement/${ DOMAIN }.pot: ${ list.length } strings.`
		);
		return 0;
	}
	const at = argv.indexOf( '--approve' );
	if ( at >= 0 ) {
		const by = argv.includes( '--by' )
			? ( argv[ argv.indexOf( '--by' ) + 1 ] ?? '' )
			: '';
		approve(
			dir,
			list,
			argv[ at + 1 ] ?? '',
			by,
			new Date().toISOString().slice( 0, 10 )
		);
		console.log( `Recorded the review of ${ argv[ at + 1 ] }.` );
	}
	const all = translations( dir, list );
	const broken = all.filter( ( item ) => item.problems.length );
	for ( const item of broken ) {
		console.error( `${ item.file }:\n  ${ item.problems.join( '\n  ' ) }` );
	}
	if ( broken.length ) {
		return 1;
	}
	const ready =
		argv[ 0 ] === 'build'
			? build( dir, list )
			: all
					.filter( ( item ) => ! item.missing && item.current )
					.map( ( item ) => item.locale );
	const waiting = all
		.filter( ( item ) => ! ready.includes( item.locale ) )
		.map( ( item ) => {
			if ( item.missing ) {
				return `${ item.locale } (${ item.missing } of ${ list.length } strings not translated)`;
			}
			return item.review
				? `${ item.locale } (changed since ${ item.review.reviewed_by } reviewed it on ${ item.review.reviewed_at })`
				: `${ item.locale } (not reviewed)`;
		} );
	console.log(
		`Statement languages: English${
			ready.length ? `, ${ ready.join( ', ' ) }` : ''
		}.${ waiting.length ? ` Not yet: ${ waiting.join( ', ' ) }.` : '' }`
	);
	return 0;
	/* eslint-enable no-console */
}

if ( process.argv[ 1 ] === fileURLToPath( import.meta.url ) ) {
	process.exit( main( process.argv.slice( 2 ) ) );
}
