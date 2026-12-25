/**
 * The fixes API (Rest\FixesController).
 */

/**
 * Internal dependencies
 */
import type { RestClient } from '../scanner/rest';

export interface FixOption {
	name: string;
	/** text, color, boolean or select. */
	type: string;
	label: string;
	help: string;
	value: string | boolean;
	/** A select's values and labels. */
	choices?: Record< string, string >;
}

export interface FixItem {
	id: string;
	title: string;
	description: string;
	rules: string[];
	enabled: boolean;
	options: FixOption[];
	/** Pages it ran on in the last 30 days. */
	pages: number;
}

/** GET /fixes. */
export interface FixesData {
	fixes: FixItem[];
	conflicts: string[];
}

export interface FixChange {
	enabled?: boolean;
	options?: Record< string, string | boolean >;
}

export interface FixesApi {
	list: () => Promise< FixesData >;
	save: ( id: string, change: FixChange ) => Promise< FixesData >;
}

/**
 * The API over the REST client.
 *
 * @param rest REST client.
 * @return API.
 */
export function restFixesApi( rest: RestClient ): FixesApi {
	return {
		list: async () => ( await rest.get< FixesData >( 'fixes' ) ).data,
		save: async ( id, change ) =>
			( await rest.post< FixesData >( `fixes/${ id }`, change ) ).data,
	};
}
