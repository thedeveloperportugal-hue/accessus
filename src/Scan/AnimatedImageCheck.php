<?php
/**
 * Confirms img_animated_gif issues against the image file.
 *
 * @package Accessus
 */

namespace Accessus\Scan;

/**
 * The engine flags images that may be animated from their URL only (it never
 * downloads anything). For images stored in the uploads folder, this reads the
 * file: static images are dropped, animated ones get confidence "definite".
 * Other images (remote, missing, too large, unknown format) are kept as they are.
 */
final class AnimatedImageCheck {

	public const RULE_ID = 'img_animated_gif';

	/**
	 * Local media lookup, created on first use.
	 *
	 * @var LocalMedia|null
	 */
	private $media;

	/**
	 * Results per file path.
	 *
	 * @var array<string, bool|null>
	 */
	private $cache = array();

	/**
	 * Constructor.
	 *
	 * @param LocalMedia|null $media Local media lookup; defaults to the uploads folder.
	 */
	public function __construct( ?LocalMedia $media = null ) {
		$this->media = $media;
	}

	/**
	 * Check one issue row.
	 *
	 * @param array<string, mixed> $row      Issue row.
	 * @param string               $page_url URL of the scanned page.
	 * @return array<string, mixed>|null The row (maybe updated), or null to drop it.
	 */
	public function __invoke( array $row, string $page_url ): ?array {
		if ( self::RULE_ID !== ( $row['rule_id'] ?? '' ) ) {
			return $row;
		}

		$src = self::image_src( (string) ( $row['snippet'] ?? '' ) );
		if ( null === $src ) {
			return $row;
		}

		$this->media = $this->media ?? LocalMedia::uploads();
		$path        = $this->media->path( $src, $page_url );
		if ( null === $path ) {
			return $row;
		}

		if ( ! array_key_exists( $path, $this->cache ) ) {
			$bytes                = file_get_contents( $path ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- Local upload, size-limited by LocalMedia.
			$this->cache[ $path ] = false === $bytes ? null : AnimatedImage::detect( $bytes );
		}

		$animated = $this->cache[ $path ];
		if ( false === $animated ) {
			return null;
		}
		if ( true === $animated ) {
			$row['confidence'] = 'definite';
		}
		return $row;
	}

	/**
	 * The src of the <img> in a snippet.
	 *
	 * @param string $snippet HTML snippet.
	 * @return string|null
	 */
	public static function image_src( string $snippet ): ?string {
		if ( ! preg_match( '/^\s*<img\b[^>]*?\ssrc\s*=\s*(?:"([^"]*)"|\'([^\']*)\'|([^\s>]+))/i', $snippet, $match ) ) {
			return null;
		}
		$value = $match[1] . ( $match[2] ?? '' ) . ( $match[3] ?? '' );
		return html_entity_decode( $value, ENT_QUOTES | ENT_HTML5, 'UTF-8' );
	}
}
