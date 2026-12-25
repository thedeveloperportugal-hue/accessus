<?php
/**
 * Where inventory URLs come from.
 *
 * @package Accessus
 */

namespace Accessus\Inventory;

use Accessus\Scan\UrlResolver;

/**
 * Lists the site's scannable URLs as candidates:
 * array{url: string, source: string, object_type: string, object_subtype: string, object_id: int, lang: string, exclude_reason: string}.
 *
 * - fixed(): home (each language's, with WPML or Polylang), search (?s=test),
 *   a 404 probe, the archives of the post types in scope, and custom URLs
 * - posts_after(): published posts of the post types in scope, in ID order,
 *   for batches
 * - terms_after(): term archives of the taxonomies in scope, for batches
 *
 * **The scope (PRO-24):** Accessus scans posts and pages. WooCommerce's shop,
 * cart, checkout and account pages are pages, but left out with the reason
 * `shop`. Everything else (custom post types, products, their archives, term
 * archives, the shop pages) is Accessus Pro's: it adds them through the
 * accessus_inventory_post_types and accessus_inventory_taxonomies filters,
 * which are given every public candidate, and clears the `shop` reason.
 */
final class Sources implements SourceList {

	/** Path of the 404 probe; nothing should exist there. */
	public const PROBE_404 = 'accessus-404-probe/';

	/** Search query for the search results page. */
	public const SEARCH = 'test';

	/**
	 * Database.
	 *
	 * @var \wpdb
	 */
	private $wpdb;

	/**
	 * Languages.
	 *
	 * @var Multilingual
	 */
	private $languages;

	/**
	 * Constructor.
	 *
	 * @param \wpdb        $wpdb      Database.
	 * @param Multilingual $languages Languages.
	 */
	public function __construct( \wpdb $wpdb, Multilingual $languages ) {
		$this->wpdb      = $wpdb;
		$this->languages = $languages;
	}

	/**
	 * A candidate.
	 *
	 * @param string $url            URL.
	 * @param string $source         Source, e.g. 'post'.
	 * @param string $object_type    Object type.
	 * @param string $object_subtype Post type, taxonomy, ….
	 * @param int    $object_id      Object ID.
	 * @param string $lang           Language code.
	 * @param string $exclude_reason Reason from the object itself.
	 * @return array{url: string, source: string, object_type: string, object_subtype: string, object_id: int, lang: string, exclude_reason: string}
	 */
	public static function candidate( string $url, string $source, string $object_type, string $object_subtype = '', int $object_id = 0, string $lang = '', string $exclude_reason = '' ): array {
		return array(
			'url'            => $url,
			'source'         => $source,
			'object_type'    => $object_type,
			'object_subtype' => $object_subtype,
			'object_id'      => $object_id,
			'lang'           => $lang,
			'exclude_reason' => $exclude_reason,
		);
	}

	/**
	 * Public post types that aren't pages visitors see (M3-14): Elementor's
	 * templates and kits are public, but it sends logged-out visitors to the
	 * home page instead, so a scan of one could only fail.
	 */
	public const NOT_PAGES = array( 'attachment', 'elementor_library' );

	/** The post types Accessus itself scans. */
	public const SCOPE = array( 'post', 'page' );

	/**
	 * Post types whose posts are listed, scanned in the editor and checked in
	 * the background: posts and pages, and what an add-on adds.
	 *
	 * @return string[]
	 */
	public function post_types(): array {
		return self::scanned_post_types();
	}

	/**
	 * Every public post type that's a page visitors see: without attachments
	 * and page builders' templates.
	 *
	 * @return string[]
	 */
	public static function candidate_post_types(): array {
		return array_values( array_diff( get_post_types( array( 'public' => true ) ), self::NOT_PAGES ) );
	}

	/**
	 * The post types in scope, for code without an inventory (the editor's scan).
	 *
	 * @return string[]
	 */
	public static function scanned_post_types(): array {
		$all   = self::candidate_post_types();
		$types = array_values( array_intersect( self::SCOPE, $all ) );

		/**
		 * Filters the post types in scope: listed in the scan inventory, scanned
		 * in the editor. Accessus scans posts and pages; Accessus Pro returns
		 * $all (docs/dev/extending.md).
		 *
		 * @param string[] $types Posts and pages, if public.
		 * @param string[] $all   Every public post type that's a page visitors see: without attachments and page builders' templates.
		 */
		return array_values( array_filter( (array) apply_filters( 'accessus_inventory_post_types', $types, $all ), 'is_string' ) );
	}

	/**
	 * Taxonomies whose term archives are listed: public, publicly queryable.
	 *
	 * @return string[]
	 */
	public function taxonomies(): array {
		$all = array_values(
			get_taxonomies(
				array(
					'public'             => true,
					'publicly_queryable' => true,
				)
			)
		);

		/**
		 * Filters the taxonomies whose term archives are listed in the scan
		 * inventory. Accessus lists none; Accessus Pro returns $all
		 * (docs/dev/extending.md).
		 *
		 * @param string[] $taxonomies None.
		 * @param string[] $all        Every public, publicly queryable taxonomy.
		 */
		return array_values( array_filter( (array) apply_filters( 'accessus_inventory_taxonomies', array(), $all ), 'is_string' ) );
	}

	/**
	 * Pages that aren't one post or term.
	 *
	 * @param string[] $custom_urls Custom URLs from the settings.
	 * @return array<int, array<string, mixed>>
	 */
	public function fixed( array $custom_urls ): array {
		$candidates = array();

		$homes = $this->languages->homes();
		if ( empty( $homes ) ) {
			$homes = array( '' => home_url( '/' ) );
		}
		foreach ( $homes as $lang => $url ) {
			$candidates[] = self::candidate( $url, 'home', 'home', '', 0, (string) $lang );
		}
		$candidates[] = self::candidate( add_query_arg( 's', self::SEARCH, home_url( '/' ) ), 'search', 'search' );
		$candidates[] = self::candidate( home_url( '/' . self::PROBE_404 ), '404', '404' );

		foreach ( $this->post_types() as $type ) {
			$link = get_post_type_archive_link( $type );
			if ( is_string( $link ) && '' !== $link && 'post' !== $type ) {
				$candidates[] = self::candidate( $link, 'archive', 'archive', $type );
			}
		}

		$resolve = new UrlResolver();
		foreach ( $custom_urls as $url ) {
			$object       = $resolve( $url );
			$candidates[] = self::candidate( $url, 'custom', $object['object_type'], $object['object_subtype'], $object['object_id'] );
		}

		return $candidates;
	}

	/**
	 * Candidate for a post, or null when it isn't listed (not published, or not
	 * a listed post type).
	 *
	 * @param \WP_Post $post Post.
	 * @return array<string, mixed>|null
	 */
	public function post_candidate( \WP_Post $post ): ?array {
		if ( 'publish' !== $post->post_status || ! in_array( $post->post_type, $this->post_types(), true ) ) {
			return null;
		}
		$url = get_permalink( $post );
		if ( ! $url ) {
			return null;
		}
		$id = (int) $post->ID;
		return self::candidate( $url, 'post', 'post', $post->post_type, $id, $this->languages->post_language( $id ), Exclusions::post_reason( $post ) );
	}

	/**
	 * Candidate for a term archive, or null when it isn't listed (not a listed
	 * taxonomy, or no posts).
	 *
	 * @param \WP_Term $term Term.
	 * @return array<string, mixed>|null
	 */
	public function term_candidate( \WP_Term $term ): ?array {
		if ( $term->count < 1 || ! in_array( $term->taxonomy, $this->taxonomies(), true ) ) {
			return null;
		}
		$url = get_term_link( $term );
		if ( ! is_string( $url ) || '' === $url ) {
			return null;
		}
		return self::candidate( $url, 'term', 'term', $term->taxonomy, (int) $term->term_id, $this->languages->term_language( $term ), Exclusions::term_reason( $term ) );
	}

	/**
	 * The next published posts after an ID.
	 *
	 * @param int $after Last post ID done.
	 * @param int $limit Most posts.
	 * @return array{0: int, 1: array<int, array<string, mixed>>} Last ID read (0 when none left) and candidates.
	 */
	public function posts_after( int $after, int $limit ): array {
		$types = $this->post_types();
		if ( empty( $types ) ) {
			return array( 0, array() );
		}
		$sql  = "SELECT ID FROM %i WHERE post_status = 'publish' AND post_type IN (" . implode( ', ', array_fill( 0, count( $types ), '%s' ) ) . ') AND ID > %d ORDER BY ID ASC LIMIT %d';
		$args = array_merge( array( $this->wpdb->posts ), $types, array( $after, $limit ) );
		// phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared, WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, PluginCheck.Security.DirectDB.UnescapedDBParameter -- Keyset batch over core posts; $sql holds only placeholders.
		$ids = array_map( 'intval', (array) $this->wpdb->get_col( $this->wpdb->prepare( $sql, ...$args ) ) );
		if ( empty( $ids ) ) {
			return array( 0, array() );
		}
		_prime_post_caches( $ids );

		$candidates = array();
		foreach ( $ids as $id ) {
			$post      = get_post( $id );
			$candidate = $post instanceof \WP_Post ? $this->post_candidate( $post ) : null;
			if ( null !== $candidate ) {
				$candidates[] = $candidate;
			}
		}
		return array( (int) end( $ids ), $candidates );
	}

	/**
	 * The next term archives after a term_taxonomy_id.
	 *
	 * @param int $after Last term_taxonomy_id done.
	 * @param int $limit Most terms.
	 * @return array{0: int, 1: array<int, array<string, mixed>>} Last ID read (0 when none left) and candidates.
	 */
	public function terms_after( int $after, int $limit ): array {
		$taxonomies = $this->taxonomies();
		if ( empty( $taxonomies ) ) {
			return array( 0, array() );
		}
		$sql  = 'SELECT term_taxonomy_id, term_id, taxonomy FROM %i WHERE count > 0 AND taxonomy IN (' . implode( ', ', array_fill( 0, count( $taxonomies ), '%s' ) ) . ') AND term_taxonomy_id > %d ORDER BY term_taxonomy_id ASC LIMIT %d';
		$args = array_merge( array( $this->wpdb->term_taxonomy ), $taxonomies, array( $after, $limit ) );
		// phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared, WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, PluginCheck.Security.DirectDB.UnescapedDBParameter -- Keyset batch over core terms; $sql holds only placeholders.
		$rows = (array) $this->wpdb->get_results( $this->wpdb->prepare( $sql, ...$args ), ARRAY_A );
		if ( empty( $rows ) ) {
			return array( 0, array() );
		}

		$candidates = array();
		$last       = 0;
		foreach ( $rows as $row ) {
			$last      = (int) $row['term_taxonomy_id'];
			$term      = get_term( (int) $row['term_id'], (string) $row['taxonomy'] );
			$candidate = $term instanceof \WP_Term ? $this->term_candidate( $term ) : null;
			if ( null !== $candidate ) {
				$candidates[] = $candidate;
			}
		}
		return array( $last, $candidates );
	}
}
