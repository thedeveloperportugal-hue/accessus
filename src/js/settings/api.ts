/**
 * The REST routes the Settings screen uses.
 */

/**
 * Internal dependencies
 */
import type { RestClient } from '../scanner/rest';

/** GET /settings (Settings\GeneralSettings). */
export interface General {
	scan_speed: string;
	reflow_checks: boolean;
	rescan_after_days: number;
	feedback_retention_months: number;
	feedback_acknowledge: boolean;
	feedback_notify: boolean;
	pro_mentions: boolean;
	delete_data_on_uninstall: boolean;
}

/** GET /inventory/settings. */
export interface Inventory {
	custom_urls: string[];
	exclude_patterns: string[];
}

export interface BlockedHost {
	origin: string;
	pages: number;
	last_url: string;
	last_seen: string;
}

/** GET /scan/settings. */
export interface Scripts {
	trusted_script_hosts: string[];
	blocked_script_hosts: BlockedHost[];
}

export interface SettingsApi {
	general: () => Promise< General >;
	saveGeneral: ( changes: Partial< General > ) => Promise< General >;
	inventory: () => Promise< Inventory >;
	saveInventory: ( settings: Inventory ) => Promise< Inventory >;
	scripts: () => Promise< Scripts >;
	saveHosts: ( hosts: string[] ) => Promise< Scripts >;
}

/**
 * The API over the REST client.
 *
 * @param rest REST client.
 * @return API.
 */
export function restSettingsApi( rest: RestClient ): SettingsApi {
	const read = async < T >( path: string ) =>
		( await rest.get< T >( path ) ).data;
	const write = async < T >( path: string, body: unknown ) =>
		( await rest.post< T >( path, body ) ).data;
	return {
		general: () => read( 'settings' ),
		saveGeneral: ( changes ) => write( 'settings', changes ),
		inventory: () => read( 'inventory/settings' ),
		saveInventory: ( settings ) => write( 'inventory/settings', settings ),
		scripts: () => read( 'scan/settings' ),
		saveHosts: ( hosts ) =>
			write( 'scan/settings', { trusted_script_hosts: hosts } ),
	};
}
