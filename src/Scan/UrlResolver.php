<?php
/**
 * Maps URLs to WordPress objects.
 *
 * @package Accessus
 */

namespace Accessus\Scan;

use Accessus\Repository\UrlRepository;

/**
 * Works out which WordPress object a URL shows. Used for URLs first seen in a
 * scan result; the URL inventory (M1-11) records objects for everything else.
 */
final class UrlResolver {

	/**
	 * Object fields for a URL.
	 *
	 * @param string $url URL.
	 * @return array{object_type: string, object_subtype: string, object_id: int, is_preview?: int}
	 */
	public function __invoke( string $url ): array {
		// A draft preview: url_to_postid() would also find it, but it's flagged.
		$preview = PreviewAccess::post_id( $url );
		if ( $preview > 0 && get_post( $preview ) ) {
			return array(
				'object_type'    => 'post',
				'object_subtype' => (string) get_post_type( $preview ),
				'object_id'      => $preview,
				'is_preview'     => 1,
			);
		}

		$post_id = url_to_postid( $url );
		if ( $post_id > 0 ) {
			return array(
				'object_type'    => 'post',
				'object_subtype' => (string) get_post_type( $post_id ),
				'object_id'      => $post_id,
			);
		}

		if ( UrlRepository::normalize( $url ) === UrlRepository::normalize( home_url( '/' ) ) ) {
			return array(
				'object_type'    => 'home',
				'object_subtype' => '',
				'object_id'      => 0,
			);
		}

		return array(
			'object_type'    => 'url',
			'object_subtype' => '',
			'object_id'      => 0,
		);
	}
}
