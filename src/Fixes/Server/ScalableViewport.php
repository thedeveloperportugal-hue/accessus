<?php
/**
 * Fix: let people zoom.
 *
 * @package Accessus
 */

namespace Accessus\Fixes\Server;

use Accessus\Fixes\Fix;
use Accessus\Fixes\FixLog;

/**
 * Removes user-scalable=no and low maximum-scale from the viewport tag. Themes
 * print that tag themselves, usually before wp_head, so it can't be filtered:
 * a line of JavaScript in the footer changes its content, which browsers apply
 * at once.
 */
final class ScalableViewport extends Fix {

	/**
	 * Unique ID.
	 *
	 * @return string
	 */
	public function id(): string {
		return 'scalable_viewport';
	}

	/**
	 * Name.
	 *
	 * @return string
	 */
	public function title(): string {
		return __( 'Let people zoom', 'accessus' );
	}

	/**
	 * What it changes.
	 *
	 * @return string
	 */
	public function description(): string {
		return __( 'Removes limits on zooming that a theme sets, so people with low vision can enlarge the page.', 'accessus' );
	}

	/**
	 * Rules.
	 *
	 * @return string[]
	 */
	public function rules(): array {
		return array( 'meta_viewport' );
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
			'wp_footer',
			function () use ( $log ): void {
				$log->hit( $this->id() );
				wp_print_inline_script_tag( self::script() );
			},
			1
		);
	}

	/**
	 * The script.
	 *
	 * @return string
	 */
	public static function script(): string {
		return "document.querySelectorAll('meta[name=viewport]').forEach(function(m){m.content=m.content.split(',').filter(function(p){return!/^\\s*(user-scalable|maximum-scale)\\s*=/i.test(p)}).join(',')});";
	}
}
