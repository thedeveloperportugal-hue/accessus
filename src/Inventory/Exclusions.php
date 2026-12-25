<?php
/**
 * Why a URL is left out of the inventory.
 *
 * @package Accessus
 */

namespace Accessus\Inventory;

/**
 * Exclusion reasons. Excluded URLs stay in the inventory, with their reason,
 * so the scan screen can show why they aren't scanned.
 *
 * - password: the post is password-protected (visitors see only the form)
 * - noindex: an SEO plugin marks it noindex (Yoast SEO, Rank Math, SEOPress,
 *   The SEO Framework)
 * - pattern: it matches an exclude pattern from the settings
 * - shop: WooCommerce's shop, cart, checkout or account page, which Accessus
 *   Pro scans (PRO-24); Pro clears the reason
 * - any reason returned by the accessus_inventory_exclude_reason filter
 */
final class Exclusions {

	public const PASSWORD = 'password';
	public const NOINDEX  = 'noindex';
	public const PATTERN  = 'pattern';
	public const SHOP     = 'shop';

	/** WooCommerce's own pages, by wc_get_page_id()'s names. */
	public const SHOP_PAGES = array( 'shop', 'cart', 'checkout', 'myaccount' );

	/**
	 * Exclude patterns, as anchored regular expressions.
	 *
	 * @var string[]
	 */
	private $patterns = array();

	/**
	 * Path of the home URL, without a trailing slash.
	 *
	 * @var string
	 */
	private $home_path;

	/**
	 * Constructor.
	 *
	 * @param string[] $patterns Exclude patterns: a path ("/cart/"), a URL, with * as a wildcard.
	 * @param string   $home_url Site home URL.
	 */
	public function __construct( array $patterns, string $home_url ) {
		$this->home_path = rtrim( (string) wp_parse_url( $home_url, PHP_URL_PATH ), '/' );
		foreach ( $patterns as $pattern ) {
			$this->patterns[] = '#^' . str_replace( '\*', '.*', preg_quote( self::relative( $pattern, $this->home_path ), '#' ) ) . '$#';
		}
	}

	/**
	 * Path and query of a URL or pattern, relative to the site's home path.
	 *
	 * @param string $url       URL, path or pattern.
	 * @param string $home_path Home path without a trailing slash.
	 * @return string E.g. "/shop/?orderby=price".
	 */
	private static function relative( string $url, string $home_path ): string {
		if ( false !== strpos( $url, '://' ) ) {
			$parts = wp_parse_url( $url );
			$url   = ( is_array( $parts ) ? ( $parts['path'] ?? '/' ) : '/' ) . ( isset( $parts['query'] ) ? '?' . $parts['query'] : '' );
			if ( '' !== $home_path && 0 === strpos( $url, $home_path ) ) {
				$url = substr( $url, strlen( $home_path ) );
			}
		}
		return '/' . ltrim( $url, '/' );
	}

	/**
	 * Whether a URL matches an exclude pattern.
	 *
	 * @param string $url URL.
	 * @return bool
	 */
	public function matches_pattern( string $url ): bool {
		$relative = self::relative( $url, $this->home_path );
		foreach ( $this->patterns as $regex ) {
			if ( preg_match( $regex, $relative ) ) {
				return true;
			}
		}
		return false;
	}

	/**
	 * Why a post is excluded, from the post itself.
	 *
	 * @param \WP_Post $post Post.
	 * @return string Reason, or '' when it isn't excluded.
	 */
	public static function post_reason( \WP_Post $post ): string {
		if ( '' !== (string) $post->post_password ) {
			return self::PASSWORD;
		}
		$id = (int) $post->ID;
		if ( self::is_shop_page( $id ) ) {
			return self::SHOP;
		}
		if (
			'1' === (string) get_post_meta( $id, '_yoast_wpseo_meta-robots-noindex', true )
			|| self::robots_has_noindex( get_post_meta( $id, 'rank_math_robots', true ) )
			|| 'yes' === (string) get_post_meta( $id, '_seopress_robots_index', true )
			|| '1' === (string) get_post_meta( $id, '_genesis_noindex', true )
		) {
			return self::NOINDEX;
		}
		return '';
	}

	/**
	 * Whether a post is one of WooCommerce's own pages.
	 *
	 * @param int $id Post ID.
	 * @return bool
	 */
	public static function is_shop_page( int $id ): bool {
		if ( $id <= 0 || ! function_exists( 'wc_get_page_id' ) ) {
			return false;
		}
		foreach ( self::SHOP_PAGES as $page ) {
			if ( (int) wc_get_page_id( $page ) === $id ) {
				return true;
			}
		}
		return false;
	}

	/**
	 * Why a term archive is excluded, from the term itself.
	 *
	 * @param \WP_Term $term Term.
	 * @return string Reason, or ''.
	 */
	public static function term_reason( \WP_Term $term ): string {
		$yoast = get_option( 'wpseo_taxonomy_meta', array() );
		if (
			( is_array( $yoast ) && 'noindex' === ( $yoast[ $term->taxonomy ][ $term->term_id ]['wpseo_noindex'] ?? '' ) )
			|| self::robots_has_noindex( get_term_meta( $term->term_id, 'rank_math_robots', true ) )
		) {
			return self::NOINDEX;
		}
		return '';
	}

	/**
	 * Whether a Rank Math robots value (array or string) includes noindex.
	 *
	 * @param mixed $robots Stored value.
	 * @return bool
	 */
	private static function robots_has_noindex( $robots ): bool {
		return is_array( $robots ) ? in_array( 'noindex', $robots, true ) : ( is_string( $robots ) && false !== strpos( $robots, 'noindex' ) );
	}

	/**
	 * The final reason for a candidate: its own (password, noindex), else an
	 * exclude pattern, then the filter.
	 *
	 * @param array<string, mixed> $candidate Candidate (url, source, object fields, exclude_reason).
	 * @return string Reason, or ''.
	 */
	public function reason( array $candidate ): string {
		$reason = (string) ( $candidate['exclude_reason'] ?? '' );
		// The owner's own pattern wins over `shop`, which Accessus Pro clears.
		if ( ( '' === $reason || self::SHOP === $reason ) && $this->matches_pattern( (string) $candidate['url'] ) ) {
			$reason = self::PATTERN;
		}

		/**
		 * Filters why a URL is left out of the scan inventory.
		 *
		 * @param string               $reason    Reason ('password', 'noindex', 'pattern', 'shop'), or '' to include it.
		 * @param array<string, mixed> $candidate URL, source ('post', 'term', 'home', …) and object fields.
		 */
		$filtered = apply_filters( 'accessus_inventory_exclude_reason', $reason, $candidate );
		// sanitize_key() turns anything that isn't a string into ''.
		return substr( sanitize_key( $filtered ), 0, 32 );
	}
}
