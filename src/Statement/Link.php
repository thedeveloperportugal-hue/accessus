<?php
/**
 * A link to the statement, for footers.
 *
 * @package Accessus
 */

namespace Accessus\Statement;

use Accessus\Assets;
use Accessus\Contracts\Registrable;

/**
 * The accessus/statement-link block and [accessus_statement_link] shortcode
 * (M3-06): a link to the published statement, for a footer or a widget area.
 *
 * - **Which statement:** the one in the language being shown (the site's,
 *   or the visitor's with a multilingual plugin), else English, else the
 *   first published.
 * - **The link's text** is the page's title, so it says where it goes.
 * - **Nothing loads on the front end:** it's rendered on the server, with
 *   the block's colours and font size as inline styles. With no statement
 *   published yet, it renders nothing.
 */
final class Link implements Registrable {

	/** Block name. */
	public const BLOCK = 'accessus/statement-link';

	/** Shortcode. */
	public const SHORTCODE = 'accessus_statement_link';

	/**
	 * Asset loader, for the editor script.
	 *
	 * @var Assets
	 */
	private $assets;

	/**
	 * Finds the pages.
	 *
	 * @var Publisher
	 */
	private $publisher;

	/**
	 * Constructor.
	 *
	 * @param Assets    $assets    Asset loader.
	 * @param Publisher $publisher Finds the pages.
	 */
	public function __construct( Assets $assets, Publisher $publisher ) {
		$this->assets    = $assets;
		$this->publisher = $publisher;
	}

	/**
	 * Hook the block and the shortcode.
	 *
	 * @return void
	 */
	public function register(): void {
		add_action( 'init', array( $this, 'register_block' ) );
	}

	/**
	 * On init: the shortcode, and the block, rendered on the server.
	 *
	 * @return void
	 */
	public function register_block(): void {
		add_shortcode( self::SHORTCODE, array( $this, 'shortcode' ) );
		$args = array(
			'title'           => __( 'Accessibility statement link', 'accessus' ),
			'description'     => __( 'A link to your accessibility statement, for the footer.', 'accessus' ),
			'category'        => 'widgets',
			'icon'            => 'universal-access-alt',
			'keywords'        => array( __( 'accessibility', 'accessus' ), __( 'statement', 'accessus' ), __( 'footer', 'accessus' ) ),
			'supports'        => array(
				'html'       => false,
				'color'      => array(
					'text'       => true,
					'background' => false,
					'link'       => true,
				),
				'typography' => array( 'fontSize' => true ),
				'spacing'    => array( 'margin' => true ),
			),
			'render_callback' => array( $this, 'render_block' ),
		);
		if ( is_admin() && $this->assets->register( 'statement-link-block' ) ) {
			$args['editor_script_handles'] = array( Assets::handle( 'statement-link-block' ) );
		}
		register_block_type( self::BLOCK, $args );
	}

	/**
	 * The page to link to, or 0.
	 *
	 * @return int
	 */
	public function page(): int {
		$pages   = $this->publisher->pages();
		$current = strtolower( substr( (string) determine_locale(), 0, 2 ) );
		if ( function_exists( 'pll_current_language' ) ) {
			$current = (string) pll_current_language( 'slug' );
		} else {
			$wpml = apply_filters( 'wpml_current_language', null ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- WPML API.
			if ( is_string( $wpml ) && '' !== $wpml ) {
				$current = $wpml;
			}
		}
		return (int) ( $pages[ $current ] ?? $pages[ Languages::DEFAULT ] ?? ( $pages ? reset( $pages ) : 0 ) );
	}

	/**
	 * The link, or '' with nothing to link to.
	 *
	 * @param string $wrapper The wrapper's attributes.
	 * @return string
	 */
	private function link( string $wrapper ): string {
		$page = $this->page();
		$url  = $page > 0 ? get_permalink( $page ) : false;
		if ( ! is_string( $url ) || 'publish' !== get_post_status( $page ) ) {
			return '';
		}
		return '<p ' . $wrapper . '><a href="' . esc_url( $url ) . '">' . esc_html( get_the_title( $page ) ) . '</a></p>';
	}

	/**
	 * The block's output.
	 *
	 * @return string
	 */
	public function render_block(): string {
		return $this->link( get_block_wrapper_attributes() );
	}

	/**
	 * The shortcode's output.
	 *
	 * @return string
	 */
	public function shortcode(): string {
		return $this->link( 'class="accessus-statement-link"' );
	}
}
