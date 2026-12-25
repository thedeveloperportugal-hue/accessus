<?php
/**
 * Fix: links that open a new window.
 *
 * @package Accessus
 */

namespace Accessus\Fixes\Client;

use Accessus\Fixes\Fix;
use Accessus\Fixes\FixLog;
use Accessus\Assets;
use Accessus\Plugin;

/**
 * A small script marks links with target=_blank, or takes the target off, and
 * does it again for links that load later.
 */
final class NewWindow extends Fix {

	/**
	 * Unique ID.
	 *
	 * @return string
	 */
	public function id(): string {
		return 'new_window';
	}

	/**
	 * Name.
	 *
	 * @return string
	 */
	public function title(): string {
		return __( 'Warn about links that open a new tab', 'accessus' );
	}

	/**
	 * What it changes.
	 *
	 * @return string
	 */
	public function description(): string {
		return __( 'Adds an icon and a note for screen readers to links that open a new tab, or removes the new tab, so nobody is taken by surprise.', 'accessus' );
	}

	/**
	 * Rules.
	 *
	 * @return string[]
	 */
	public function rules(): array {
		return array( 'link_blank' );
	}

	/**
	 * Options.
	 *
	 * @return array<string, array{type: string, label: string, help?: string, default: mixed, choices?: array<string, string>}>
	 */
	public function options(): array {
		return array(
			'mode' => array(
				'type'    => 'select',
				'label'   => __( 'What to do', 'accessus' ),
				'default' => 'warn',
				'choices' => array(
					'warn'   => __( 'Warn that the link opens a new tab', 'accessus' ),
					'remove' => __( 'Open the link in the same tab', 'accessus' ),
				),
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
				if ( ! Plugin::instance()->assets()->enqueue( 'fix-new-window' ) ) {
					return;
				}
				$config = array(
					'mode' => (string) $options['mode'],
					'text' => __( '(opens in a new tab)', 'accessus' ),
				);
				wp_add_inline_script( Assets::handle( 'fix-new-window' ), 'window.accessusNewWindow = ' . wp_json_encode( $config, JSON_HEX_TAG | JSON_HEX_AMP ) . ';', 'before' );
			}
		);
		$log->hit( $this->id() );
	}
}
