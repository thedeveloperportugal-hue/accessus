<?php
/**
 * The statement's text in one language.
 *
 * @package Accessus
 */

namespace Accessus\Statement;

/**
 * What a statement says in its own language, which may not be the admin's or
 * the site's (M3-08): the legal content's text, the phrases, the rules'
 * wording, dates and numbers.
 *
 * - **Its own lookup,** from the translation tools/statement-i18n.mjs
 *   compiled (Languages::translation_file()), not WordPress's gettext:
 *   switch_to_locale() works only for languages whose WordPress language
 *   pack is installed, and a German statement must be German on an English
 *   site without one. The text domain is accessus-statement, apart from the
 *   admin's.
 * - **English** is the legal content as it is; a string a translation lacks
 *   stays in English (the tool compiles only complete translations).
 * - **Plurals** follow the translation's Plural-Forms rule (core's
 *   Plural_Forms).
 * - **Dates** use the date_format phrase and the month phrases, so they don't
 *   depend on WordPress's locale either. In English, the site's own date
 *   format is kept when it uses only what DATE_FORMAT allows.
 */
final class Wording {

	/** What a date format may use: d, j, m, n, F, Y, spaces and punctuation. */
	public const DATE_FORMAT = '/^[djmnFY\s.,\/\-–]+$/u';

	/**
	 * A date format that replaces the date_format phrase, or ''.
	 *
	 * @var string
	 */
	private $date_format;

	/**
	 * Translations by English text: a string, or a list of plural forms.
	 *
	 * @var array<string, string|string[]>|\ArrayAccess<string, string|string[]>
	 */
	private $messages;

	/**
	 * The plural rule, as in Plural-Forms; '' for English's.
	 *
	 * @var string
	 */
	private $plural;

	/**
	 * The phrases, by ID.
	 *
	 * @var array<string, array<string, mixed>>
	 */
	private $phrases;

	/**
	 * The plural rule, parsed.
	 *
	 * @var \Plural_Forms|null
	 */
	private $rule;

	/**
	 * Constructor.
	 *
	 * @param array<string, string|string[]>|\ArrayAccess<string, string|string[]> $messages    Translations by English text.
	 * @param string                                                               $plural      Plural rule, e.g. "n != 1"; '' for English's.
	 * @param array<string, array<string, mixed>>                                  $phrases     LegalContent::phrases().
	 * @param string                                                               $date_format A date format to use instead of the phrase's, or ''.
	 */
	public function __construct( $messages, string $plural, array $phrases, string $date_format = '' ) {
		$this->messages    = $messages;
		$this->plural      = $plural;
		$this->phrases     = $phrases;
		$this->date_format = preg_match( self::DATE_FORMAT, $date_format ) ? $date_format : '';
	}

	/**
	 * A language's wording.
	 *
	 * @param string       $lang    ISO 639-1 code.
	 * @param LegalContent $content Legal content.
	 * @return self English when the language has no translation that can be read.
	 */
	public static function for( string $lang, LegalContent $content ): self {
		$file = Languages::translation_file( $lang );
		$data = null;
		if ( '' !== $file && is_readable( $file ) ) {
			$json = file_get_contents( $file ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- A local file of the plugin's.
			$data = false === $json ? null : json_decode( $json, true );
		}
		if ( ! is_array( $data ) || ! is_array( $data['messages'] ?? null ) ) {
			return new self( array(), '', $content->phrases(), Languages::DEFAULT === $lang ? (string) get_option( 'date_format', '' ) : '' );
		}
		return new self( $data['messages'], (string) ( $data['plural'] ?? '' ), $content->phrases() );
	}

	/**
	 * A text in this language.
	 *
	 * @param string $text English, as in the legal content.
	 * @return string
	 */
	public function t( string $text ): string {
		$found = $this->messages[ $text ] ?? null;
		if ( is_array( $found ) ) {
			$found = $found[0] ?? null;
		}
		return is_string( $found ) && '' !== $found ? $found : $text;
	}

	/**
	 * A text with a number in this language: its form for that number.
	 *
	 * @param string $one   English, for one.
	 * @param string $other English, for other numbers.
	 * @param int    $count The number.
	 * @return string
	 */
	public function n( string $one, string $other, int $count ): string {
		$forms = $this->messages[ $one ] ?? null;
		if ( ! is_array( $forms ) || ! $forms ) {
			return 1 === $count ? $one : $other;
		}
		$form = (string) ( $forms[ $this->form( $count ) ] ?? '' );
		return '' === $form ? ( 1 === $count ? $one : $other ) : $form;
	}

	/**
	 * A phrase in this language.
	 *
	 * @param string $id Phrase ID.
	 * @return string
	 */
	public function phrase( string $id ): string {
		return $this->t( (string) ( $this->phrases[ $id ]['text'] ?? '' ) );
	}

	/**
	 * A phrase with a number in this language.
	 *
	 * @param string $id    Phrase ID.
	 * @param int    $count The number.
	 * @return string
	 */
	public function phrase_n( string $id, int $count ): string {
		return $this->n( (string) ( $this->phrases[ $id ]['one'] ?? '' ), (string) ( $this->phrases[ $id ]['other'] ?? '' ), $count );
	}

	/**
	 * A date as it reads in this language.
	 *
	 * @param string $date Y-m-d.
	 * @return string The date as given when it isn't one.
	 */
	public function date( string $date ): string {
		if ( ! preg_match( '/^(\d{4})-(\d{2})-(\d{2})$/', $date, $parts ) || ! checkdate( (int) $parts[2], (int) $parts[3], (int) $parts[1] ) ) {
			return $date;
		}
		$month  = (int) $parts[2];
		$values = array(
			'd' => $parts[3],
			'j' => (string) (int) $parts[3],
			'm' => $parts[2],
			'n' => (string) $month,
			'F' => $this->phrase( 'month_' . $month ),
			'Y' => $parts[1],
		);
		$format = '' === $this->date_format ? $this->phrase( 'date_format' ) : $this->date_format;
		$out    = '';
		$length = strlen( $format );
		for ( $i = 0; $i < $length; $i++ ) {
			$out .= $values[ $format[ $i ] ] ?? $format[ $i ];
		}
		return $out;
	}

	/**
	 * A whole number as it reads in this language.
	 *
	 * @param int $number Number.
	 * @return string
	 */
	public function number( int $number ): string {
		return number_format( $number, 0, '.', $this->phrase( 'thousands_separator' ) );
	}

	/**
	 * Which plural form a number takes.
	 *
	 * @param int $count The number.
	 * @return int
	 */
	private function form( int $count ): int {
		if ( '' === $this->plural ) {
			return 1 === $count ? 0 : 1;
		}
		if ( null === $this->rule ) {
			try {
				$this->rule = new \Plural_Forms( $this->plural );
			} catch ( \Exception $e ) {
				$this->plural = '';
				return 1 === $count ? 0 : 1;
			}
		}
		return (int) $this->rule->get( $count );
	}
}
