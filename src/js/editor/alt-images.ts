/**
 * Which images have no alternative text, for the pre-publish warning.
 */

export interface ImageBlock {
	name: string;
	attributes: { url?: string; alt?: string };
	innerBlocks?: ImageBlock[];
}

/**
 * Image blocks without alt text, in nested blocks too.
 *
 * @param blocks Blocks.
 * @return Their image addresses.
 */
export function imagesWithoutAlt( blocks: ImageBlock[] ): string[] {
	return blocks.flatMap( ( block ) => [
		...( 'core/image' === block.name &&
		block.attributes.url &&
		! block.attributes.alt?.trim()
			? [ block.attributes.url ]
			: [] ),
		...imagesWithoutAlt( block.innerBlocks ?? [] ),
	] );
}
