/**
 * The accessibility statement link block in the editor (Statement\Link).
 * The link is rendered on the server, from the published statement.
 */

/**
 * WordPress dependencies
 */
import { registerBlockType } from '@wordpress/blocks';
import { useBlockProps } from '@wordpress/block-editor';
import { createElement } from '@wordpress/element';
import { __ } from '@wordpress/i18n';

/**
 * Internal dependencies
 */
import registerEntry from '../shared/register-entry';

export const BLOCK = 'accessus/statement-link';

/**
 * The block in the editor: the link as it will read, not followed.
 *
 * @return Element.
 */
export function Edit() {
	return createElement(
		'p',
		useBlockProps(),
		createElement(
			'span',
			{ className: 'accessus-statement-link-preview' },
			__( 'Accessibility statement', 'accessus' )
		)
	);
}

registerEntry( 'statement-link-block' );
registerBlockType( BLOCK, {
	apiVersion: 3,
	title: __( 'Accessibility statement link', 'accessus' ),
	category: 'widgets',
	icon: 'universal-access-alt',
	attributes: {},
	edit: Edit,
	save: () => null,
} );
