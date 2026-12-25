<?php
/**
 * Fix: lang and dir on the html element.
 *
 * @package Accessus
 */

namespace Accessus\Fixes\Server;

use Accessus\Fixes\Fix;
use Accessus\Fixes\FixLog;

/**
 * Adds `lang`, and `dir` in right-to-left languages, when a theme or plugin
 * leaves them out. It works through language_attributes(), which themes print
 * on the html element.
 */
final class HtmlLang extends Fix {

	/**
	 * Unique ID.
	 *
	 * @return string
	 */
	public function id(): string {
		return 'html_lang';
	}

	/**
	 * Name.
	 *
	 * @return string
	 */
	public function title(): string {
		return __( 'Language on the page', 'accessus' );
	}

	/**
	 * What it changes.
	 *
	 * @return string
	 */
	public function description(): string {
		return __( 'Adds the site’s language to each page, if the theme leaves it out, so screen readers use the right voice.', 'accessus' );
	}

	/**
	 * Rules.
	 *
	 * @return string[]
	 */
	public function rules(): array {
		return array( 'missing_lang_attr' );
	}

	/**
	 * Register the fix's hooks.
	 *
	 * @param array<string, mixed> $options Options.
	 * @param FixLog               $log     Log.
	 * @return void
	 */
	public function apply( array $options, FixLog $log ): void {
		add_filter(
			'language_attributes',
			function ( $output ) use ( $log ) {
				$fixed = self::attributes( (string) $output, (string) get_bloginfo( 'language' ), is_rtl() );
				if ( $fixed !== $output ) {
					$log->hit( $this->id() );
				}
				return $fixed;
			},
			99
		);
	}

	/**
	 * The attributes, with what's missing.
	 *
	 * @param string $output   The attributes so far.
	 * @param string $language The site's language.
	 * @param bool   $rtl      Whether it's written right to left.
	 * @return string
	 */
	public static function attributes( string $output, string $language, bool $rtl ): string {
		if ( ! preg_match( '/(^|\s)lang\s*=\s*["\']?[^\s"\']/i', $output ) && '' !== $language ) {
			$output = trim( $output . ' lang="' . esc_attr( $language ) . '"' );
		}
		if ( $rtl && ! preg_match( '/(^|\s)dir\s*=/i', $output ) ) {
			$output = 'dir="rtl" ' . $output;
		}
		return $output;
	}
}
