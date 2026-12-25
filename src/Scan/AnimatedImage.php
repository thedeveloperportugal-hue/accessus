<?php
/**
 * Detects animated GIF, WebP and APNG images from their bytes.
 *
 * @package Accessus
 */

namespace Accessus\Scan;

/**
 * Reads only the container structure (frame count, animation flag, animation
 * chunk); never decodes pixels.
 */
final class AnimatedImage {

	/**
	 * Whether the image is animated.
	 *
	 * @param string $bytes File contents.
	 * @return bool|null True when animated, false when static, null for other or broken files.
	 */
	public static function detect( string $bytes ): ?bool {
		$head = substr( $bytes, 0, 6 );
		if ( 'GIF87a' === $head || 'GIF89a' === $head ) {
			return self::gif( $bytes );
		}
		if ( 'RIFF' === substr( $bytes, 0, 4 ) && 'WEBP' === substr( $bytes, 8, 4 ) ) {
			return self::webp( $bytes );
		}
		if ( "\x89PNG\r\n\x1a\n" === substr( $bytes, 0, 8 ) ) {
			return self::png( $bytes );
		}
		return null;
	}

	/**
	 * GIF: animated when it has more than one image.
	 *
	 * @param string $bytes File contents.
	 * @return bool|null
	 */
	private static function gif( string $bytes ): ?bool {
		$length = strlen( $bytes );
		if ( $length < 13 ) {
			return null;
		}
		$packed = ord( $bytes[10] );
		$pos    = 13 + ( ( $packed & 0x80 ) ? 3 * ( 2 << ( $packed & 7 ) ) : 0 );
		$frames = 0;

		while ( $pos < $length ) {
			$block = ord( $bytes[ $pos ] );
			if ( 0x2C === $block ) {
				++$frames;
				if ( $frames > 1 ) {
					return true;
				}
				if ( $pos + 10 > $length ) {
					return null;
				}
				$local = ord( $bytes[ $pos + 9 ] );
				$pos  += 10 + ( ( $local & 0x80 ) ? 3 * ( 2 << ( $local & 7 ) ) : 0 );
				++$pos; // LZW minimum code size.
				$pos = self::skip_sub_blocks( $bytes, $pos );
			} elseif ( 0x21 === $block ) {
				$pos = self::skip_sub_blocks( $bytes, $pos + 2 );
			} elseif ( 0x3B === $block ) {
				return 1 === $frames ? false : null;
			} else {
				return null;
			}
			if ( $pos < 0 ) {
				return null;
			}
		}
		return null;
	}

	/**
	 * Position after a chain of GIF data sub-blocks.
	 *
	 * @param string $bytes File contents.
	 * @param int    $pos   Start of the first sub-block.
	 * @return int Position after the terminator, or -1 when the file ends first.
	 */
	private static function skip_sub_blocks( string $bytes, int $pos ): int {
		$length = strlen( $bytes );
		while ( $pos < $length ) {
			$size = ord( $bytes[ $pos ] );
			++$pos;
			if ( 0 === $size ) {
				return $pos;
			}
			$pos += $size;
		}
		return -1;
	}

	/**
	 * WebP: animated when the extended header sets the animation flag.
	 *
	 * @param string $bytes File contents.
	 * @return bool|null
	 */
	private static function webp( string $bytes ): ?bool {
		$chunk = substr( $bytes, 12, 4 );
		if ( 'VP8X' === $chunk ) {
			return strlen( $bytes ) > 20 ? 0 !== ( ord( $bytes[20] ) & 0x02 ) : null;
		}
		if ( 'VP8 ' === $chunk || 'VP8L' === $chunk ) {
			return false;
		}
		return null;
	}

	/**
	 * PNG: animated (APNG) when an acTL chunk comes before the image data.
	 *
	 * @param string $bytes File contents.
	 * @return bool|null
	 */
	private static function png( string $bytes ): ?bool {
		$pos    = 8;
		$length = strlen( $bytes );
		while ( $pos + 8 <= $length ) {
			$size = unpack( 'N', substr( $bytes, $pos, 4 ) );
			$type = substr( $bytes, $pos + 4, 4 );
			if ( 'acTL' === $type ) {
				return true;
			}
			if ( 'IDAT' === $type ) {
				return false;
			}
			$pos += 12 + (int) ( $size ? $size[1] : 0 );
		}
		return null;
	}
}
