<?php
/**
 * Links the statement's pages as translations.
 *
 * @package Accessus
 */

namespace Accessus\Statement;

/**
 * With Polylang or WPML (M3-06), each language's statement page is given
 * its language and linked to the others as its translations, so language
 * switchers go from one to the other. Languages the plugin isn't set up for
 * are left alone. Without either plugin, nothing happens.
 *
 * Both are matched by language code (en, de…), as they name languages by
 * default; a site that renamed them gets no link.
 */
class Translations {

	/**
	 * Link pages, by language.
	 *
	 * @param array<string, int> $pages Page IDs by language.
	 * @return string What linked them: 'polylang', 'wpml' or ''.
	 */
	public function link( array $pages ): string {
		if ( $this->has_polylang() && function_exists( 'pll_languages_list' ) && function_exists( 'pll_set_post_language' ) && function_exists( 'pll_save_post_translations' ) ) {
			$known = array_intersect_key( $pages, array_flip( array_map( 'strval', (array) pll_languages_list( array( 'fields' => 'slug' ) ) ) ) );
			if ( ! $known ) {
				return '';
			}
			foreach ( $known as $lang => $page ) {
				pll_set_post_language( $page, $lang );
			}
			pll_save_post_translations( $known );
			return 'polylang';
		}

		$active = apply_filters( 'wpml_active_languages', null, array( 'skip_missing' => 0 ) ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- WPML API.
		if ( ! is_array( $active ) || ! $active ) {
			return '';
		}
		$known = array_intersect_key( $pages, $active );
		if ( ! $known ) {
			return '';
		}
		$first  = (string) array_key_first( $known );
		$source = Languages::DEFAULT === $first || ! isset( $known[ Languages::DEFAULT ] ) ? $first : Languages::DEFAULT;
		$trid   = apply_filters( 'wpml_element_trid', null, $known[ $source ], 'post_page' ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- WPML API.
		foreach ( $known as $lang => $page ) {
			do_action(
				'wpml_set_element_language_details', // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- WPML API.
				array(
					'element_id'           => $page,
					'element_type'         => 'post_page',
					'trid'                 => $trid ? $trid : false,
					'language_code'        => $lang,
					'source_language_code' => $lang === $source ? null : $source,
				)
			);
			if ( ! $trid ) {
				$trid = apply_filters( 'wpml_element_trid', null, $page, 'post_page' ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- WPML API.
			}
		}
		return 'wpml';
	}

	/**
	 * Whether Polylang's functions are there.
	 *
	 * @return bool
	 */
	protected function has_polylang(): bool {
		return function_exists( 'pll_languages_list' ) && function_exists( 'pll_set_post_language' ) && function_exists( 'pll_save_post_translations' );
	}
}
