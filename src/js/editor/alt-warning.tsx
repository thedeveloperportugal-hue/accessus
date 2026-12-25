/**
 * The "Warn about missing alt text" fix (M2-19): before publishing, the
 * pre-publish panel lists images without alternative text. It doesn't stop
 * anyone publishing.
 */

/**
 * WordPress dependencies
 */
import { useSelect } from '@wordpress/data';
import { PluginPrePublishPanel } from '@wordpress/editor';
import { __, _n, sprintf } from '@wordpress/i18n';

/**
 * Internal dependencies
 */
import { imagesWithoutAlt } from './alt-images';
import type { ImageBlock } from './alt-images';

/**
 * The file name of an address.
 *
 * @param url Address.
 * @return File name.
 */
function fileName( url: string ): string {
	return url.split( /[?#]/ )[ 0 ].split( '/' ).pop() || url;
}

/**
 * The panel, shown when there's something to say.
 *
 * @return Element.
 */
export function AltTextWarning() {
	const images = useSelect(
		( select ) =>
			imagesWithoutAlt(
				(
					select( 'core/block-editor' ) as {
						getBlocks: () => ImageBlock[];
					}
				 ).getBlocks()
			),
		[]
	);
	if ( ! images.length ) {
		return null;
	}
	return (
		<PluginPrePublishPanel
			title={ __( 'Images without alternative text', 'accessus' ) }
			initialOpen
		>
			<p>
				{ sprintf(
					/* translators: %d: number of images. */
					_n(
						'%d image has no alternative text. People who can’t see it won’t know what it shows. If it’s only decoration, you can leave it empty.',
						'%d images have no alternative text. People who can’t see them won’t know what they show. If they’re only decoration, you can leave them empty.',
						images.length,
						'accessus'
					),
					images.length
				) }
			</p>
			<ul>
				{ images.map( ( url ) => (
					<li key={ url }>{ fileName( url ) }</li>
				) ) }
			</ul>
		</PluginPrePublishPanel>
	);
}
