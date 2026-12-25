<?php
/**
 * Fix: a skip link.
 *
 * @package Accessus
 */

namespace Accessus\Fixes\Client;

use Accessus\Fixes\Fix;
use Accessus\Fixes\FixLog;
use Accessus\Assets;
use Accessus\Plugin;

/**
 * A skip link to the first of a list of targets found on the page. The script
 * adds it, so it works in themes without wp_body_open, and steps aside when the
 * page already has one. Hidden until focused, so nothing moves.
 */
final class SkipLink extends Fix {

	/**
	 * Unique ID.
	 *
	 * @return string
	 */
	public function id(): string {
		return 'skip_link';
	}

	/**
	 * Name.
	 *
	 * @return string
	 */
	public function title(): string {
		return __( 'Add a skip link', 'accessus' );
	}

	/**
	 * What it changes.
	 *
	 * @return string
	 */
	public function description(): string {
		return __( 'Adds a “Skip to content” link as the first thing keyboard users reach, unless the theme has one, so they don’t have to tab through the menu on every page.', 'accessus' );
	}

	/**
	 * Options.
	 *
	 * @return array<string, array{type: string, label: string, help?: string, default: mixed}>
	 */
	public function options(): array {
		return array(
			'targets' => array(
				'type'    => 'text',
				'label'   => __( 'Where to skip to', 'accessus' ),
				'help'    => __( 'CSS selectors, one per line. The first one found on the page is used.', 'accessus' ),
				'default' => "main\n#main\n#content\n#primary\n[role=\"main\"]",
			),
		);
	}

	/**
	 * Register the fix's hooks.
	 *
	 * @param array<string, mixed> $options Options.
	 * @param FixLog               $log     Log.
	 * @return void
	 */
	public function apply( array $options, FixLog $log ): void {
		add_action(
			'wp_enqueue_scripts',
			static function () use ( $options ): void {
				if ( ! Plugin::instance()->assets()->enqueue( 'fix-skip-link' ) ) {
					return;
				}
				$config = array(
					'targets' => array_values( array_filter( array_map( 'trim', explode( "\n", (string) $options['targets'] ) ) ) ),
					'text'    => __( 'Skip to content', 'accessus' ),
				);
				wp_add_inline_script( Assets::handle( 'fix-skip-link' ), 'window.accessusSkipLink = ' . wp_json_encode( $config, JSON_HEX_TAG | JSON_HEX_AMP ) . ';', 'before' );
				wp_register_style( 'accessus-fix-skip-link', false, array(), ACCESSUS_VERSION );
				wp_enqueue_style( 'accessus-fix-skip-link' );
				wp_add_inline_style( 'accessus-fix-skip-link', self::css() );
			}
		);
		$log->hit( $this->id() );
	}

	/**
	 * Hidden until it has focus, then at the top of the page.
	 *
	 * @return string
	 */
	public static function css(): string {
		return '.accessus-skip-link{position:absolute;inset-block-start:-100px;inset-inline-start:0;z-index:100001;padding:.75em 1em;background:#fff;color:#1d4f91;font:600 1em/1.4 sans-serif;text-decoration:underline}.accessus-skip-link:focus{inset-block-start:0;outline:2px solid #1d4f91;outline-offset:-4px}';
	}
}
