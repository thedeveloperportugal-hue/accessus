<?php
/**
 * Fix: a visible focus outline.
 *
 * @package Accessus
 */

namespace Accessus\Fixes\Client;

use Accessus\Fixes\Fix;
use Accessus\Fixes\FixLog;

/**
 * An outline on :focus-visible, in the chosen color. Styles only: no script.
 */
final class FocusOutline extends Fix {

	/**
	 * Unique ID.
	 *
	 * @return string
	 */
	public function id(): string {
		return 'focus_outline';
	}

	/**
	 * Name.
	 *
	 * @return string
	 */
	public function title(): string {
		return __( 'Show keyboard focus', 'accessus' );
	}

	/**
	 * What it changes.
	 *
	 * @return string
	 */
	public function description(): string {
		return __( 'Draws an outline around whatever has keyboard focus, for themes that hide it, so keyboard users can see where they are.', 'accessus' );
	}

	/**
	 * Options.
	 *
	 * @return array<string, array{type: string, label: string, help?: string, default: mixed}>
	 */
	public function options(): array {
		return array(
			'color' => array(
				'type'    => 'color',
				'label'   => __( 'Outline color', 'accessus' ),
				'help'    => __( 'Pick one with at least 3:1 contrast against your page’s background.', 'accessus' ),
				'default' => '#1d4f91',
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
				wp_register_style( 'accessus-fix-focus', false, array(), ACCESSUS_VERSION );
				wp_enqueue_style( 'accessus-fix-focus' );
				wp_add_inline_style( 'accessus-fix-focus', self::css( (string) $options['color'] ) );
			}
		);
		$log->hit( $this->id() );
	}

	/**
	 * The styles.
	 *
	 * @param string $color A color: Settings keeps it to #rrggbb.
	 * @return string
	 */
	public static function css( string $color ): string {
		$color = preg_match( '/^#[0-9a-f]{6}$/i', $color ) ? $color : '#1d4f91';
		return ":focus-visible{outline:2px solid {$color}!important;outline-offset:2px!important}";
	}
}
