<?php
/**
 * A link from Elementor's editor to the highlighter.
 *
 * @package Accessus
 */

namespace Accessus\Editor;

use Accessus\Capabilities;
use Accessus\Contracts\Registrable;
use Accessus\Frontend\Highlighter;

/**
 * "Scan this page" in Elementor's editor (M2-05): opens the page in a new tab
 * with the front-end highlighter open. Elementor's editor has no public place
 * for a link, so it's a small link of our own, in a corner. If the page is out
 * of date, the passive scan scans it and the panel refreshes.
 */
final class ElementorLink implements Registrable {

	/**
	 * Hook into Elementor's editor.
	 *
	 * @return void
	 */
	public function register(): void {
		add_action( 'elementor/editor/after_enqueue_scripts', array( $this, 'add' ) );
	}

	/**
	 * Add the link's script.
	 *
	 * @return void
	 */
	public function add(): void {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only: which post Elementor has open.
		$post_id = isset( $_GET['post'] ) ? absint( wp_unslash( $_GET['post'] ) ) : 0;
		if ( $post_id < 1 || ! Capabilities::can( Capabilities::VIEW_REPORTS ) ) {
			return;
		}
		$url = add_query_arg( Highlighter::PARAM, Highlighter::OPEN, (string) get_preview_post_link( $post_id ) );
		wp_add_inline_script( 'elementor-editor', self::script( esc_url_raw( $url ), __( 'Scan this page', 'accessus' ) ) );
	}

	/**
	 * The script that adds the link.
	 *
	 * @param string $url  Where it goes.
	 * @param string $text Its text.
	 * @return string
	 */
	public static function script( string $url, string $text ): string {
		$config = wp_json_encode(
			array(
				'url'  => $url,
				'text' => $text,
			),
			JSON_HEX_TAG | JSON_HEX_AMP
		);
		return '(function(c){var a=document.createElement("a");a.href=c.url;a.target="_blank";a.rel="noopener";a.textContent=c.text;a.id="accessus-elementor-link";a.style.cssText="position:fixed;inset-block-end:48px;inset-inline-start:8px;z-index:9999;padding:.5em .75em;background:#fff;color:#1d4f91;font:600 13px/1.4 sans-serif;text-decoration:underline;box-shadow:0 1px 4px rgba(0,0,0,.3)";document.body.appendChild(a)})(' . $config . ');';
	}
}
