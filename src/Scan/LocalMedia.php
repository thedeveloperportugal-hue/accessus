<?php
/**
 * Maps image URLs to files in the uploads folder.
 *
 * @package Accessus
 */

namespace Accessus\Scan;

/**
 * Finds the local file behind a media URL, for checks that read the file
 * instead of downloading it. Only files inside the uploads folder are
 * returned; anything else (other hosts, paths outside it, missing or very
 * large files) gives null.
 */
final class LocalMedia {

	/** Largest file read, in bytes. */
	public const MAX_BYTES = 16777216;

	/**
	 * Uploads URL, without a trailing slash.
	 *
	 * @var string
	 */
	private $base_url;

	/**
	 * Real path of the uploads folder, without a trailing separator.
	 *
	 * @var string
	 */
	private $base_dir;

	/**
	 * Largest file returned, in bytes.
	 *
	 * @var int
	 */
	private $max_bytes;

	/**
	 * Constructor.
	 *
	 * @param string $base_url  Uploads URL.
	 * @param string $base_dir  Uploads folder.
	 * @param int    $max_bytes Largest file returned.
	 */
	public function __construct( string $base_url, string $base_dir, int $max_bytes = self::MAX_BYTES ) {
		$real            = '' !== $base_dir ? realpath( $base_dir ) : false;
		$this->base_url  = rtrim( $base_url, '/' );
		$this->base_dir  = false === $real ? '' : rtrim( $real, '/\\' );
		$this->max_bytes = $max_bytes;
	}

	/**
	 * The site's uploads folder.
	 *
	 * @return self
	 */
	public static function uploads(): self {
		$uploads = wp_upload_dir( null, false );
		if ( ! empty( $uploads['error'] ) ) {
			return new self( '', '' );
		}
		return new self( (string) $uploads['baseurl'], (string) $uploads['basedir'] );
	}

	/**
	 * Local file for a URL as written in a page.
	 *
	 * @param string $src      URL from the page (absolute, root-relative, relative or protocol-relative).
	 * @param string $page_url URL of the page it appeared on.
	 * @return string|null Real path, or null when it isn't a readable file in the uploads folder.
	 */
	public function path( string $src, string $page_url ): ?string {
		if ( '' === $this->base_dir || '' === $this->base_url ) {
			return null;
		}

		$url = self::absolute( trim( $src ), $page_url );
		if ( null === $url ) {
			return null;
		}

		$prefix = self::without_scheme( $this->base_url ) . '/';
		$target = self::without_scheme( $url );
		if ( 0 !== strpos( strtolower( $target ), strtolower( $prefix ) ) ) {
			return null;
		}

		$relative = rawurldecode( substr( $target, strlen( $prefix ) ) );
		$real     = realpath( $this->base_dir . '/' . $relative );
		if (
			false === $real
			|| 0 !== strpos( $real, $this->base_dir . DIRECTORY_SEPARATOR )
			|| ! is_file( $real )
			|| filesize( $real ) > $this->max_bytes
		) {
			return null;
		}
		return $real;
	}

	/**
	 * Absolute http(s) URL without query or fragment.
	 *
	 * @param string $src      URL from the page.
	 * @param string $page_url Page URL.
	 * @return string|null
	 */
	private static function absolute( string $src, string $page_url ): ?string {
		$src = (string) preg_replace( '/[?#].*$/s', '', $src );
		if ( '' === $src ) {
			return null;
		}
		$page = wp_parse_url( $page_url );
		if ( ! is_array( $page ) || empty( $page['host'] ) ) {
			return null;
		}
		$origin = ( $page['scheme'] ?? 'https' ) . '://' . $page['host'] . ( isset( $page['port'] ) ? ':' . $page['port'] : '' );

		if ( 0 === strpos( $src, '//' ) ) {
			$src = ( $page['scheme'] ?? 'https' ) . ':' . $src;
		}
		if ( preg_match( '#^(https?://[^/]+)(/.*)?$#i', $src, $match ) ) {
			return $match[1] . self::remove_dot_segments( $match[2] ?? '/' );
		}
		if ( preg_match( '#^[a-z][a-z0-9+.-]*:#i', $src ) ) {
			// Other schemes (data, blob, javascript) never map to a file.
			return null;
		}
		if ( 0 === strpos( $src, '/' ) ) {
			return $origin . self::remove_dot_segments( $src );
		}
		$dir = (string) preg_replace( '#/[^/]*$#', '/', $page['path'] ?? '/' );
		return $origin . self::remove_dot_segments( ( '' === $dir ? '/' : $dir ) . $src );
	}

	/**
	 * Resolve "." and ".." segments of a URL path, as browsers do.
	 *
	 * @param string $path Path starting with "/".
	 * @return string
	 */
	private static function remove_dot_segments( string $path ): string {
		$out = array();
		foreach ( explode( '/', $path ) as $segment ) {
			if ( '..' === $segment ) {
				if ( count( $out ) > 1 ) {
					array_pop( $out );
				}
			} elseif ( '.' !== $segment ) {
				$out[] = $segment;
			}
		}
		$result = implode( '/', $out );
		return ( '' === $result || '/' !== $result[0] ? '/' : '' ) . $result;
	}

	/**
	 * URL without its scheme, for http/https-insensitive comparison.
	 *
	 * @param string $url URL.
	 * @return string
	 */
	private static function without_scheme( string $url ): string {
		return (string) preg_replace( '#^https?:#i', '', $url );
	}
}
