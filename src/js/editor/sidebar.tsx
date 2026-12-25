/**
 * Editor sidebar (PluginSidebar) bound to the scan controller.
 */

/**
 * WordPress dependencies
 */
import { PanelBody } from '@wordpress/components';
import { PluginSidebar, PluginSidebarMoreMenuItem } from '@wordpress/editor';
import { useSyncExternalStore } from '@wordpress/element';
import { __ } from '@wordpress/i18n';

/**
 * Internal dependencies
 */
import type { ScanController } from './controller';
import { ScanPanel } from './panel';

export const SIDEBAR_NAME = 'accessus-sidebar';

/**
 * The plugin sidebar, bound to the scan controller.
 *
 * @param props            Props.
 * @param props.controller Scan controller.
 * @return Element.
 */
export function Sidebar( { controller }: { controller: ScanController } ) {
	const state = useSyncExternalStore(
		controller.subscribe,
		controller.getState
	);
	const title = __( 'Accessibility', 'accessus' );
	return (
		<>
			<PluginSidebarMoreMenuItem
				target={ SIDEBAR_NAME }
				icon="universal-access-alt"
			>
				{ title }
			</PluginSidebarMoreMenuItem>
			<PluginSidebar
				name={ SIDEBAR_NAME }
				title={ title }
				icon="universal-access-alt"
			>
				<PanelBody>
					<ScanPanel state={ state } onScan={ controller.scan } />
				</PanelBody>
			</PluginSidebar>
		</>
	);
}
