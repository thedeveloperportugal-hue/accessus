/**
 * Accessus > Issues: the alpha issues list (M1-18).
 */

/**
 * Internal dependencies
 */
import { createRestClient } from '../scanner/rest';
import registerEntry from '../shared/register-entry';
import { restListApi } from './api';
import { FILTERS, initIssues } from './screen';
import type { Filter } from './screen';
import './screen.scss';

/** Printed by PHP as window.accessusIssues (Admin\IssuesScreen::config()). */
export interface IssuesConfig {
	restUrl: string;
	nonce: string;
	postTypes: Array< { name: string; label: string } >;
	wcag: string[];
	fixesUrl: string;
}

/**
 * Start the screen when its config and markup are on the page.
 *
 * @param win Window.
 * @return Whether it started.
 */
export function bootIssues( win: Window ): boolean {
	const config = ( win as Window & { accessusIssues?: IssuesConfig } )
		.accessusIssues;
	if ( ! config ) {
		return false;
	}
	return (
		null !==
		initIssues( win.document, {
			api: restListApi(
				createRestClient( config.restUrl, config.nonce )
			),
			postTypes: config.postTypes,
			wcag: config.wcag,
			fixesUrl: config.fixesUrl,
			initial: initialFilters( win.location.search ),
		} )
	);
}

/**
 * Filters given in the page's URL, e.g. ?page=accessus-issues&rule_id=img_alt_missing.
 *
 * @param search Query string.
 * @return Filters.
 */
export function initialFilters(
	search: string
): Partial< Record< Filter, string > > {
	const params = new URLSearchParams( search );
	const filters: Partial< Record< Filter, string > > = {};
	for ( const name of FILTERS ) {
		const value = params.get( name );
		if ( null !== value ) {
			filters[ name ] = value;
		}
	}
	return filters;
}

registerEntry( 'issues' );
bootIssues( window );
