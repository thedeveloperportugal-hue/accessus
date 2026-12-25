/**
 * The REST routes the EAA Center uses.
 */

/**
 * Internal dependencies
 */
import type { RestClient } from '../scanner/rest';

export interface Answer {
	id: string;
	text: string;
}

export interface Question {
	id: string;
	text: string;
	help: string;
	multiple: boolean;
	answers: Answer[];
}

/** Answer IDs by question: one, or a list for a question with several. */
export type Answers = Record< string, string | string[] >;

export interface Outcome {
	result: 'likely_applies' | 'likely_not' | 'not_sure';
	title: string;
	text: string;
	reasons: string[];
	updated_at: string | null;
}

/** GET /scoping (Rest\ScopingController). */
export interface Scoping {
	questions: Question[];
	answers: Answers | null;
	outcome: Outcome | null;
	disclaimer: string;
}

export interface Option {
	id: string;
	label: string;
}

export interface ItemField {
	id: string;
	type: 'text' | 'textarea' | 'choice' | 'date';
	required: boolean;
	label: string;
	options: Option[];
}

export interface Field {
	id: string;
	type:
		'text' | 'textarea' | 'choice' | 'date' | 'url' | 'items' | 'authority';
	required: boolean;
	label: string;
	help: string;
	source: string[];
	options: Option[];
	item_fields: ItemField[];
}

/** GET /statements/form. */
export interface StatementForm {
	sections: Array< { id: string; label: string; fields: Field[] } >;
	states: Option[];
	/** Each language, and whether it has a reviewed translation (M3-08). */
	languages: Array< { code: string; available: boolean } >;
}

export type Item = Record< string, string > & { key: string };

export type StatementValues = Record< string, string | Item[] >;

export interface StatementPage {
	id: number;
	url: string;
	/** Edited by hand since it was published. */
	edited: boolean;
}

/** POST /statements/publish. */
export interface Published {
	version: number;
	published_at: string | null;
	page: StatementPage | null;
}

/** GET and POST /statements/draft. */
export interface Draft {
	lang: string;
	data: StatementValues;
	revision: number;
	updated_at: string | null;
	errors: Record< string, string >;
	published: number;
	/** The page it's published on (M3-06). */
	page: StatementPage | null;
	/** Only from GET: null when it isn't published. */
	added?: string[];
	removed?: string[];
	filled?: string[];
}

/** GET /statements/suggestions. */
export interface Suggestions {
	non_accessible: Item[];
	compliance: {
		suggested: string;
		reason: string;
		critical: number;
		high: number;
		scanned: number;
	};
	full_confirmation: string;
}

export interface EaaApi {
	scoping: () => Promise< Scoping >;
	saveScoping: ( answers: Answers ) => Promise< Scoping >;
	form: () => Promise< StatementForm >;
	draft: ( lang: string ) => Promise< Draft >;
	saveDraft: (
		lang: string,
		data: StatementValues,
		revision: number
	) => Promise< Draft >;
	prefill: ( lang: string, revision: number ) => Promise< Draft >;
	suggestions: () => Promise< Suggestions >;
	preview: ( lang: string ) => Promise< { title: string; html: string } >;
	publish: ( lang: string, replace: boolean ) => Promise< Published >;
}

/**
 * The API over the REST client.
 *
 * @param rest REST client.
 * @return API.
 */
export function restEaaApi( rest: RestClient ): EaaApi {
	return {
		scoping: async () => ( await rest.get< Scoping >( 'scoping' ) ).data,
		saveScoping: async ( answers ) =>
			( await rest.post< Scoping >( 'scoping', { answers } ) ).data,
		form: async () =>
			( await rest.get< StatementForm >( 'statements/form' ) ).data,
		draft: async ( lang ) =>
			( await rest.get< Draft >( 'statements/draft', { lang } ) ).data,
		saveDraft: async ( lang, data, revision ) =>
			(
				await rest.post< Draft >( 'statements/draft', {
					lang,
					data,
					revision,
				} )
			).data,
		prefill: async ( lang, revision ) =>
			(
				await rest.post< Draft >( 'statements/draft/prefill', {
					lang,
					revision,
				} )
			).data,
		suggestions: async () =>
			( await rest.get< Suggestions >( 'statements/suggestions' ) ).data,
		publish: async ( lang, replace ) =>
			(
				await rest.post< Published >( 'statements/publish', {
					lang,
					replace_edited_page: replace,
				} )
			).data,
		preview: async ( lang ) =>
			(
				await rest.get< { title: string; html: string } >(
					'statements/preview',
					{ lang }
				)
			).data,
	};
}
