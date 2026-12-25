<?php
/**
 * The statement's languages.
 *
 * @package Accessus
 */

namespace Accessus\Statement;

/**
 * The languages a statement can be written in, in v1.0 (product spec R10).
 * Each has its own draft and versions (M3-03).
 *
 * **Which can be chosen** (M3-08): English, and each language whose
 * translation of the statement is complete and reviewed for that country.
 * tools/statement-i18n.mjs compiles only those, to
 * languages/statement/<locale>.json, so a language is available when its
 * file is there. The others fall back to English, and the EAA Center says
 * so.
 */
final class Languages {

	/** ISO 639-1 codes. */
	public const CODES = array( 'en', 'de', 'fr', 'es', 'it', 'nl', 'pl' );

	/** The language until another is chosen. */
	public const DEFAULT = 'en';

	/** Each language's locale, for its translation file and the page. */
	public const LOCALES = array(
		'en' => 'en_US',
		'de' => 'de_DE',
		'fr' => 'fr_FR',
		'es' => 'es_ES',
		'it' => 'it_IT',
		'nl' => 'nl_NL',
		'pl' => 'pl_PL',
	);

	/**
	 * A language's name, in the admin's language.
	 *
	 * @param string $code ISO 639-1 code.
	 * @return string
	 */
	public static function name( string $code ): string {
		$names = array(
			'en' => __( 'English', 'accessus' ),
			'de' => __( 'German', 'accessus' ),
			'fr' => __( 'French', 'accessus' ),
			'es' => __( 'Spanish', 'accessus' ),
			'it' => __( 'Italian', 'accessus' ),
			'nl' => __( 'Dutch', 'accessus' ),
			'pl' => __( 'Polish', 'accessus' ),
		);
		return $names[ $code ] ?? $code;
	}

	/**
	 * A language's compiled translation of the statement.
	 *
	 * @param string $code ISO 639-1 code.
	 * @return string Path; there may be no file.
	 */
	public static function translation_file( string $code ): string {
		$locale = self::LOCALES[ $code ] ?? '';
		$file   = '' === $locale || self::DEFAULT === $code ? '' : ACCESSUS_PLUGIN_DIR . 'languages/statement/' . $locale . '.json';
		/**
		 * Filters the file a statement language's translation is read from,
		 * as tools/statement-i18n.mjs compiles it.
		 *
		 * @param string $file   Path.
		 * @param string $code   ISO 639-1 code.
		 * @param string $locale Locale.
		 */
		return (string) apply_filters( 'accessus_statement_translation_file', $file, $code, $locale );
	}

	/**
	 * The languages a statement can be written in now: English, then those
	 * with a reviewed translation, in CODES order.
	 *
	 * @return string[]
	 */
	public static function available(): array {
		$codes = array( self::DEFAULT );
		foreach ( self::CODES as $code ) {
			$file = self::translation_file( $code );
			if ( self::DEFAULT !== $code && '' !== $file && is_readable( $file ) ) {
				$codes[] = $code;
			}
		}
		/**
		 * Filters the languages a statement can be written in. Add one only
		 * with a translation of the statement that's been reviewed for that
		 * country's law, through accessus_statement_translation_file: without
		 * it, the statement is in English.
		 *
		 * @param string[] $codes ISO 639-1 codes; English is always kept.
		 */
		$filtered = array_map( 'strval', (array) apply_filters( 'accessus_statement_languages', $codes ) );
		return array_values(
			array_filter(
				self::CODES,
				static function ( string $code ) use ( $filtered ): bool {
					return self::DEFAULT === $code || in_array( $code, $filtered, true );
				}
			)
		);
	}

	/**
	 * The site's statement language: the site's own language when a
	 * statement can be written in it, English otherwise. Accessus writes one
	 * statement, in this language; Accessus Pro writes one per language
	 * (spec 06, PRO-27).
	 *
	 * @return string ISO 639-1 code.
	 */
	public static function site(): string {
		$code = strtolower( substr( (string) get_locale(), 0, 2 ) );
		return self::is_available( $code ) ? $code : self::DEFAULT;
	}

	/**
	 * Whether a statement can be written in a language now.
	 *
	 * @param string $code ISO 639-1 code.
	 * @return bool
	 */
	public static function is_available( string $code ): bool {
		return in_array( $code, self::available(), true );
	}
}
