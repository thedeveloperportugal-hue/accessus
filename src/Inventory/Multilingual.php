<?php
/**
 * Basic WPML and Polylang support for the inventory.
 *
 * @package Accessus
 */

namespace Accessus\Inventory;

/**
 * Languages from WPML or Polylang, when either is active. Translations are
 * separate posts and terms, so the inventory lists them anyway; this adds the
 * home page of each language and records each URL's language.
 */
final class Multilingual {

	/**
	 * Home URL per language code, or none without a multilingual plugin.
	 *
	 * @return array<string, string>
	 */
	public function homes(): array {
		if ( function_exists( 'pll_languages_list' ) && function_exists( 'pll_home_url' ) ) {
			$homes = array();
			foreach ( (array) pll_languages_list( array( 'fields' => 'slug' ) ) as $slug ) {
				$homes[ (string) $slug ] = (string) pll_home_url( (string) $slug );
			}
			return array_filter( $homes );
		}

		$languages = apply_filters( 'wpml_active_languages', null, array( 'skip_missing' => 0 ) ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- WPML API.
		if ( is_array( $languages ) ) {
			$homes = array();
			foreach ( $languages as $code => $language ) {
				if ( is_array( $language ) && ! empty( $language['url'] ) ) {
					$homes[ (string) ( $language['code'] ?? $code ) ] = (string) $language['url'];
				}
			}
			return $homes;
		}

		return array();
	}

	/**
	 * Language of a post, or ''.
	 *
	 * @param int $post_id Post ID.
	 * @return string
	 */
	public function post_language( int $post_id ): string {
		if ( function_exists( 'pll_get_post_language' ) ) {
			return (string) pll_get_post_language( $post_id, 'slug' );
		}
		$details = apply_filters( 'wpml_post_language_details', null, $post_id ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- WPML API.
		return is_array( $details ) ? (string) ( $details['language_code'] ?? '' ) : '';
	}

	/**
	 * Language of a term, or ''.
	 *
	 * @param \WP_Term $term Term.
	 * @return string
	 */
	public function term_language( \WP_Term $term ): string {
		if ( function_exists( 'pll_get_term_language' ) ) {
			return (string) pll_get_term_language( $term->term_id, 'slug' );
		}
		$code = apply_filters(
			'wpml_element_language_code', // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- WPML API.
			null,
			array(
				'element_id'   => $term->term_taxonomy_id,
				'element_type' => 'tax_' . $term->taxonomy,
			)
		);
		return is_string( $code ) ? $code : '';
	}
}
