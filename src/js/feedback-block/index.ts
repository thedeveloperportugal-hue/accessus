/**
 * The feedback form block in the editor (Feedback\Form). The form itself
 * is rendered on the server; the editor shows what it is and where its
 * requests go.
 */

/**
 * WordPress dependencies
 */
import { registerBlockType } from '@wordpress/blocks';
import { useBlockProps } from '@wordpress/block-editor';
import { Placeholder } from '@wordpress/components';
import { createElement } from '@wordpress/element';
import { __ } from '@wordpress/i18n';

/**
 * Internal dependencies
 */
import registerEntry from '../shared/register-entry';

export const BLOCK = 'accessus/feedback-form';

/**
 * The block in the editor.
 *
 * @return Element.
 */
export function Edit() {
	return createElement(
		'div',
		useBlockProps(),
		createElement( Placeholder, {
			icon: 'universal-access-alt',
			label: __( 'Accessibility feedback form', 'accessus' ),
			instructions: __(
				'Visitors use this form to report accessibility problems and ask for content in another format. Their requests arrive in Accessus > Feedback. The form shows on the published page.',
				'accessus'
			),
		} )
	);
}

registerEntry( 'feedback-block' );
registerBlockType( BLOCK, {
	apiVersion: 3,
	title: __( 'Accessibility feedback form', 'accessus' ),
	category: 'widgets',
	icon: 'universal-access-alt',
	attributes: {},
	edit: Edit,
	save: () => null,
} );
