#!/usr/bin/env node
/**
 * Builds the rule registry from rules/*.json, the single source of truth.
 *
 * Writes:
 *   src/js/engine/rules.generated.ts  (engine)
 *   src/Rules/rules.generated.php     (PHP, with each rule's title and summary)
 *   src/js/rules/copy.generated.ts    (UI copy, translatable through `@wordpress/i18n`)
 *   --langs=FILE                          (axe-core's valid language codes, for
 *                                         Accessus Pro's background lang check,
 *                                         M2-09: only when asked for)
 *
 * Usage:
 *   node tools/build-rules.mjs          write both files
 *   node tools/build-rules.mjs --check  fail if either file is out of date (CI)
 *
 * Rule file fields:
 *   id           lower_snake_case, equal to the file name
 *   axe          axe-core rule IDs that report this rule (each maps to one rule only)
 *   wcag         WCAG success criteria, e.g. ["1.1.1"]; [] for best practices
 *   en301549     EN 301 549 clauses, e.g. ["9.1.1.1"]
 *   level        "A", "AA", "AAA" or "best-practice"
 *   type         "violation" or "needs-review"
 *   severity     1 critical, 2 high, 3 medium, 4 low
 *   confidence   "definite", "likely" or "manual"
 *   disabilities affected groups (see DISABILITIES)
 *   copy         plain-language text for people (M1-06), all required:
 *                  status         "draft" until the specialist and writer sign it off, then "reviewed"
 *                  title          short name of the problem
 *                  summary        { one, other }: "%d image has…" / "%d images have…"
 *                                 (both contain %d: some languages use the singular
 *                                 form for other numbers too)
 *                  why            why it matters, and to whom
 *                  fix            how to fix it, in general
 *                  fix_wordpress  how to fix it in WordPress and the block editor
 *                WCAG "Understanding" links are added from wcag (see WCAG).
 */

import { readFileSync, readdirSync, writeFileSync, existsSync } from 'node:fs';
import { createRequire } from 'node:module';
import { join, dirname, basename } from 'node:path';
import { fileURLToPath } from 'node:url';

const root = join( dirname( fileURLToPath( import.meta.url ) ), '..' );
// Paths can be overridden (--rules=DIR --ts=FILE --php=FILE), e.g. by tests.
const arg = ( name, fallback ) => {
	const found = process.argv.find( ( a ) => a.startsWith( `--${ name }=` ) );
	return found ? found.slice( name.length + 3 ) : join( root, fallback );
};
const rulesDir = arg( 'rules', 'rules' );
const tsOut = arg( 'ts', 'src/js/engine/rules.generated.ts' );
const phpOut = arg( 'php', 'src/Rules/rules.generated.php' );
const copyOut = arg( 'copy', 'src/js/rules/copy.generated.ts' );
const langsOut = process.argv.some( ( a ) => a.startsWith( '--langs=' ) )
	? arg( 'langs', '' )
	: null;

const LEVELS = [ 'A', 'AA', 'AAA', 'best-practice' ];
const TYPES = [ 'violation', 'needs-review' ];
const CONFIDENCE = [ 'definite', 'likely', 'manual' ];
const DISABILITIES = [
	'blind',
	'low-vision',
	'deafblind',
	'deaf',
	'hard-of-hearing',
	'colorblind',
	'mobility',
	'cognitive',
	'seizure',
	'vestibular',
	'dyslexia',
	'language-learners',
];
/**
 * WCAG 2.2 success criteria used by rules: number => [Understanding slug, name].
 * A rule may only cite criteria listed here.
 */
const WCAG = {
	'1.1.1': [ 'non-text-content', 'Non-text Content' ],
	'1.2.1': [
		'audio-only-and-video-only-prerecorded',
		'Audio-only and Video-only (Prerecorded)',
	],
	'1.2.2': [ 'captions-prerecorded', 'Captions (Prerecorded)' ],
	'1.2.3': [
		'audio-description-or-media-alternative-prerecorded',
		'Audio Description or Media Alternative (Prerecorded)',
	],
	'1.2.5': [
		'audio-description-prerecorded',
		'Audio Description (Prerecorded)',
	],
	'1.3.1': [ 'info-and-relationships', 'Info and Relationships' ],
	'1.3.5': [ 'identify-input-purpose', 'Identify Input Purpose' ],
	'1.4.3': [ 'contrast-minimum', 'Contrast (Minimum)' ],
	'1.4.4': [ 'resize-text', 'Resize Text' ],
	'1.4.8': [ 'visual-presentation', 'Visual Presentation' ],
	'1.4.10': [ 'reflow', 'Reflow' ],
	'1.4.11': [ 'non-text-contrast', 'Non-text Contrast' ],
	'1.4.12': [ 'text-spacing', 'Text Spacing' ],
	'2.2.2': [ 'pause-stop-hide', 'Pause, Stop, Hide' ],
	'2.4.1': [ 'bypass-blocks', 'Bypass Blocks' ],
	'2.4.2': [ 'page-titled', 'Page Titled' ],
	'2.4.3': [ 'focus-order', 'Focus Order' ],
	'2.4.4': [ 'link-purpose-in-context', 'Link Purpose (In Context)' ],
	'2.4.11': [ 'focus-not-obscured-minimum', 'Focus Not Obscured (Minimum)' ],
	'2.5.3': [ 'label-in-name', 'Label in Name' ],
	'2.5.8': [ 'target-size-minimum', 'Target Size (Minimum)' ],
	'3.1.1': [ 'language-of-page', 'Language of Page' ],
	'3.1.2': [ 'language-of-parts', 'Language of Parts' ],
	'3.2.5': [ 'change-on-request', 'Change on Request' ],
	'3.3.2': [ 'labels-or-instructions', 'Labels or Instructions' ],
	'4.1.2': [ 'name-role-value', 'Name, Role, Value' ],
};
const WCAG_URL = 'https://www.w3.org/WAI/WCAG22/Understanding/';
const COPY_STATUSES = [ 'draft', 'reviewed' ];
const COPY_TEXT = [ 'title', 'why', 'fix', 'fix_wordpress' ];

/**
 * Problems with a rule's copy.
 *
 * @param {Object} copy Rule copy.
 * @return {string[]} Errors.
 */
function copyErrors( copy ) {
	if ( ! copy || typeof copy !== 'object' ) {
		return [ 'copy is required' ];
	}
	const errors = [];
	const expected = [ 'status', 'summary', ...COPY_TEXT ];
	const unknown = Object.keys( copy ).filter(
		( k ) => ! expected.includes( k )
	);
	if ( unknown.length ) {
		errors.push( `copy: unknown field(s) ${ unknown.join( ', ' ) }` );
	}
	if ( ! COPY_STATUSES.includes( copy.status ) ) {
		errors.push(
			`copy.status must be one of ${ COPY_STATUSES.join( ', ' ) }`
		);
	}
	for ( const field of COPY_TEXT ) {
		if ( typeof copy[ field ] !== 'string' || ! copy[ field ].trim() ) {
			errors.push( `copy.${ field } must be non-empty text` );
		}
	}
	if ( typeof copy.title === 'string' && copy.title.length > 80 ) {
		errors.push( 'copy.title must be at most 80 characters' );
	}
	const summary = copy.summary ?? {};
	if (
		typeof summary.one !== 'string' ||
		! summary.one.includes( '%d' ) ||
		typeof summary.other !== 'string' ||
		! summary.other.includes( '%d' ) ||
		Object.keys( summary ).some(
			( k ) => ! [ 'one', 'other' ].includes( k )
		)
	) {
		errors.push(
			'copy.summary must be { one, other }, both containing %d'
		);
	}
	return errors;
}

const FIELDS = [
	'id',
	'axe',
	'wcag',
	'en301549',
	'level',
	'type',
	'severity',
	'confidence',
	'disabilities',
];

const isStringArray = ( value, pattern ) =>
	Array.isArray( value ) &&
	value.every( ( item ) => typeof item === 'string' && pattern.test( item ) );

/**
 * Read and validate every rule file.
 *
 * @return {Object[]} Rules sorted by id.
 */
function loadRules() {
	const errors = [];
	const rules = [];
	const axeOwners = new Map();

	for ( const file of readdirSync( rulesDir )
		.filter( ( name ) => name.endsWith( '.json' ) )
		.sort() ) {
		const where = `rules/${ file }`;
		let rule;
		try {
			rule = JSON.parse( readFileSync( join( rulesDir, file ), 'utf8' ) );
		} catch ( error ) {
			errors.push( `${ where }: invalid JSON (${ error.message })` );
			continue;
		}

		const unknown = Object.keys( rule ).filter(
			( key ) => ! FIELDS.includes( key ) && key !== 'copy'
		);
		if ( unknown.length ) {
			errors.push(
				`${ where }: unknown field(s) ${ unknown.join( ', ' ) }`
			);
		}
		if ( ! /^[a-z0-9_]{1,64}$/.test( rule.id ?? '' ) ) {
			errors.push( `${ where }: id must be lower_snake_case` );
		} else if ( basename( file, '.json' ) !== rule.id ) {
			errors.push( `${ where }: file name must equal id "${ rule.id }"` );
		}
		if (
			! isStringArray( rule.axe, /^[a-z0-9_-]+$/ ) ||
			! rule.axe.length
		) {
			errors.push( `${ where }: axe must list at least one axe rule ID` );
		} else {
			for ( const axeId of rule.axe ) {
				if ( axeOwners.has( axeId ) ) {
					errors.push(
						`${ where }: axe rule "${ axeId }" is already used by ${ axeOwners.get(
							axeId
						) }`
					);
				}
				axeOwners.set( axeId, rule.id );
			}
		}
		if ( ! isStringArray( rule.wcag, /^\d\.\d{1,2}\.\d{1,2}$/ ) ) {
			errors.push( `${ where }: wcag must be like ["1.1.1"]` );
		}
		if ( ! isStringArray( rule.en301549, /^\d+(\.\d+)+$/ ) ) {
			errors.push( `${ where }: en301549 must be like ["9.1.1.1"]` );
		}
		if ( ! LEVELS.includes( rule.level ) ) {
			errors.push(
				`${ where }: level must be one of ${ LEVELS.join( ', ' ) }`
			);
		}
		if ( ! TYPES.includes( rule.type ) ) {
			errors.push(
				`${ where }: type must be one of ${ TYPES.join( ', ' ) }`
			);
		}
		if ( ! [ 1, 2, 3, 4 ].includes( rule.severity ) ) {
			errors.push( `${ where }: severity must be 1-4` );
		}
		if ( ! CONFIDENCE.includes( rule.confidence ) ) {
			errors.push(
				`${ where }: confidence must be one of ${ CONFIDENCE.join( ', ' ) }`
			);
		}
		for ( const sc of Array.isArray( rule.wcag ) ? rule.wcag : [] ) {
			if ( ! WCAG[ sc ] ) {
				errors.push(
					`${ where }: WCAG ${ sc } is missing from WCAG in tools/build-rules.mjs`
				);
			}
		}
		for ( const error of copyErrors( rule.copy ) ) {
			errors.push( `${ where }: ${ error }` );
		}
		if (
			! Array.isArray( rule.disabilities ) ||
			! rule.disabilities.every( ( d ) => DISABILITIES.includes( d ) )
		) {
			errors.push(
				`${ where }: disabilities must come from ${ DISABILITIES.join(
					', '
				) }`
			);
		}

		rules.push( {
			...Object.fromEntries( FIELDS.map( ( f ) => [ f, rule[ f ] ] ) ),
			copy: rule.copy,
		} );
	}

	if ( errors.length ) {
		throw new Error( `Invalid rule files:\n  ${ errors.join( '\n  ' ) }` );
	}
	return rules;
}

const HEADER =
	'Generated by tools/build-rules.mjs from rules/*.json. Do not edit.';

/**
 * TypeScript module source.
 *
 * @param {Object[]} rules Rules.
 * @return {string} Source.
 */
function toTs( rules ) {
	return `// ${ HEADER }\n\nimport type { RuleMeta } from './types';\n\nexport const RULES: readonly RuleMeta[] = ${ JSON.stringify(
		rules.map( ( { copy, ...meta } ) => meta ),
		null,
		'\t'
	) };\n`;
}

/**
 * TypeScript module with each rule's copy wrapped in `@wordpress/i18n` calls, so
 * `wp i18n make-pot` extracts it from the build and it's translated at runtime.
 *
 * @param {Object[]} rules Rules.
 * @return {string} Source.
 */
function toCopyTs( rules ) {
	const s = ( text ) => JSON.stringify( text );
	const tr = ( text ) => `__( ${ s( text ) }, 'accessus' )`;
	const entries = rules.map( ( { id, wcag, copy } ) => {
		const references = wcag
			.map(
				( sc ) =>
					`\t\t\t{ label: ${ s( `${ sc } ${ WCAG[ sc ][ 1 ] }` ) }, url: ${ s(
						WCAG_URL + WCAG[ sc ][ 0 ] + '.html'
					) } },`
			)
			.join( '\n' );
		return [
			`\t${ id }: () => ( {`,
			`\t\ttitle: ${ tr( copy.title ) },`,
			'\t\tsummary: ( count: number ) =>',
			'\t\t\tsprintf(',
			'\t\t\t\t/* translators: %d: number of issues. */',
			`\t\t\t\t_n( ${ s( copy.summary.one ) }, ${ s( copy.summary.other ) }, count, 'accessus' ),`,
			'\t\t\t\tcount',
			'\t\t\t),',
			`\t\twhy: ${ tr( copy.why ) },`,
			`\t\tfix: ${ tr( copy.fix ) },`,
			`\t\tfixWordPress: ${ tr( copy.fix_wordpress ) },`,
			references
				? `\t\treferences: [\n${ references }\n\t\t],`
				: '\t\treferences: [],',
			`\t\tdraft: ${ copy.status === 'draft' },`,
			'\t} ),',
		].join( '\n' );
	} );
	return `// ${ HEADER }

import { __, _n, sprintf } from '@wordpress/i18n';

export interface RuleCopy {
	title: string;
	/** "1 image has…" / "3 images have…". */
	summary: ( count: number ) => string;
	why: string;
	fix: string;
	fixWordPress: string;
	/** WCAG "Understanding" pages for the rule's success criteria. */
	references: Array< { label: string; url: string } >;
	/** Not yet reviewed by the accessibility specialist and writer (M1-06). */
	draft: boolean;
}

/** Copy by rule ID. Functions, so translations load before the strings are read. */
export const RULE_COPY: Record< string, () => RuleCopy > = {
${ entries.join( '\n' ) }
};
`;
}

/**
 * PHP literal for a JSON-compatible value.
 *
 * @param {unknown} value  Value.
 * @param {string}  indent Current indentation.
 * @return {string} PHP source.
 */
function phpValue( value, indent ) {
	if ( Array.isArray( value ) ) {
		return value.length
			? `array( ${ value.map( ( v ) => phpValue( v, indent ) ).join( ', ' ) } )`
			: 'array()';
	}
	if ( value && typeof value === 'object' ) {
		const inner = indent + '\t';
		const lines = Object.entries( value ).map(
			( [ k, v ] ) => `${ inner }'${ k }' => ${ phpValue( v, inner ) },`
		);
		return `array(\n${ lines.join( '\n' ) }\n${ indent })`;
	}
	if ( typeof value === 'number' ) {
		return String( value );
	}
	return `'${ String( value ).replace( /\\/g, '\\\\' ).replace( /'/g, "\\'" ) }'`;
}

/**
 * PHP file source.
 *
 * @param {Object[]} rules Rules.
 * @return {string} Source.
 */
function toPhp( rules ) {
	const keyed = Object.fromEntries( rules.map( ( r ) => [ r.id, r ] ) );
	return `<?php\n/**\n * ${ HEADER }\n *\n * @package Accessus\n */\n\nreturn ${ phpValue(
		keyed,
		''
	) };\n`;
}

/**
 * axe-core's valid language codes (html-lang-valid), for the background
 * checks' PHP port of the check (Accessus Pro's src/Monitoring/Languages.php).
 *
 * @return {string} Source.
 */
function toLanguagesPhp() {
	const axe = createRequire( import.meta.url )( 'axe-core' );
	const codes = axe.utils.validLangs().slice().sort();
	return `<?php\n/**\n * Generated by tools/build-rules.mjs from axe-core ${ axe.version }'s valid language codes. Do not edit.\n *\n * @package AccessusPro\n */\n\nreturn '${ codes.join(
		' '
	) }';\n`;
}

const outputs = ( () => {
	const rules = loadRules();
	return [
		[ tsOut, toTs( rules ) ],
		[
			phpOut,
			toPhp(
				// The summary is for the accessibility statement (M3-04).
				rules.map( ( { copy, ...meta } ) => ( {
					...meta,
					title: copy.title,
					summary: copy.summary,
				} ) )
			),
		],
		[ copyOut, toCopyTs( rules ) ],
		...( langsOut ? [ [ langsOut, toLanguagesPhp() ] ] : [] ),
	];
} )();

if ( process.argv.includes( '--check' ) ) {
	const stale = outputs.filter(
		( [ file, content ] ) =>
			! existsSync( file ) || readFileSync( file, 'utf8' ) !== content
	);
	if ( stale.length ) {
		// eslint-disable-next-line no-console
		console.error(
			`Rule registry out of date. Run "npm run rules:build":\n  ${ stale
				.map( ( [ file ] ) => file.replace( root + '/', '' ) )
				.join( '\n  ' ) }`
		);
		process.exit( 1 );
	}
	// eslint-disable-next-line no-console
	console.log(
		'rules:check passed: generated registries match rules/*.json.'
	);
} else {
	for ( const [ file, content ] of outputs ) {
		writeFileSync( file, content );
	}
	// eslint-disable-next-line no-console
	console.log( `rules:build wrote ${ outputs.length } files.` );
}
