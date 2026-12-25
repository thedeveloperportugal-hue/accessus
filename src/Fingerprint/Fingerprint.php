<?php
/**
 * Issue and content fingerprints.
 *
 * @package Accessus
 */

namespace Accessus\Fingerprint;

/**
 * PHP twin of src/js/engine/fingerprint.ts. Specification:
 * docs/dev/fingerprinting.md. Both must produce byte-identical results; the
 * shared vectors in tests/fixtures/fingerprint/vectors.json check them.
 *
 * Patterns only use ASCII classes ([ \t\n\r\f], \d, \w) so PCRE and JavaScript
 * agree; no /u flag is used.
 */
final class Fingerprint {

	private const WS         = '[ \t\n\r\f]';
	private const ATTR_VALUE = '("[^"]*"|\'[^\']*\'|[^ \t\n\r\f>]+)';

	private const UUID             = '/[0-9a-f]{8}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{12}/i';
	private const GENERATED_SUFFIX = '/([-_])(?:\d{3,}|(?=[0-9a-f]*\d)[0-9a-f]{6,})$/i';
	private const SELECTOR_TOKEN   = '/([#.][A-Za-z0-9_-]*?[-_])(?:\d{3,}|(?=[0-9a-f]*\d)[0-9a-f]{6,})(?![A-Za-z0-9_-])/i';

	/**
	 * Remove surrounding quotes from an attribute value.
	 *
	 * @param string $value Raw value, possibly quoted.
	 * @return string
	 */
	private static function unquote( string $value ): string {
		return preg_match( '/^(["\']).*\1$/s', $value ) ? substr( $value, 1, -1 ) : $value;
	}

	/**
	 * Whether a data-* value looks random (spec §1.5).
	 *
	 * @param string $value Unquoted value.
	 * @return bool
	 */
	public static function is_random_looking( string $value ): bool {
		return 1 === preg_match( '/^(?=.*\d)[0-9a-f]{6,}$/i', $value )
			|| 1 === preg_match( '/^\d{4,}$/', $value )
			|| 1 === preg_match( '/^(?=.*\d)(?=.*[a-z])[a-z0-9_-]{8,}$/i', $value );
	}

	/**
	 * Normalize generated ID tokens in an attribute value (spec §1.6).
	 *
	 * @param string $value Unquoted value.
	 * @return string
	 */
	public static function normalize_id_tokens( string $value ): string {
		$value  = (string) preg_replace( self::UUID, '#uuid', $value );
		$tokens = preg_split( '/([ \t\n\r\f]+)/', $value, -1, PREG_SPLIT_DELIM_CAPTURE );

		return implode(
			'',
			array_map(
				static function ( string $token ): string {
					return (string) preg_replace( self::GENERATED_SUFFIX, '$1#', $token );
				},
				is_array( $tokens ) ? $tokens : array( $value )
			)
		);
	}

	/**
	 * Attribute normalization shared by snippets and content (spec §1).
	 *
	 * @param string $html HTML.
	 * @return string
	 */
	public static function normalize_attributes( string $html ): string {
		$ws    = self::WS;
		$value = self::ATTR_VALUE;

		$html = (string) preg_replace( "/{$ws}+style{$ws}*={$ws}*{$value}/i", '', $html );
		$html = (string) preg_replace( "/{$ws}+(?:nonce|data-nonce|data-wp-nonce){$ws}*={$ws}*{$value}/i", '', $html );

		$html = (string) preg_replace_callback(
			'/<input\b[^>]*>/i',
			static function ( array $m ) use ( $ws, $value ): string {
				if ( ! preg_match( "/{$ws}name{$ws}*={$ws}*[\"']?[^\"' \\t\\n\\r\\f>]*nonce/i", $m[0] ) ) {
					return $m[0];
				}
				return (string) preg_replace( "/{$ws}+value{$ws}*={$ws}*{$value}/i", '', $m[0], 1 );
			},
			$html
		);

		$html = (string) preg_replace(
			'/([?&](?:amp;)?(?:_wpnonce|_ajax_nonce|nonce|ver|cb|ts|timestamp|_t|rand)=)[^&"\' \t\n\r\f>#]*/i',
			'$1',
			$html
		);

		$html = (string) preg_replace_callback(
			"/{$ws}+data-[\\w-]+{$ws}*={$ws}*{$value}/i",
			static function ( array $m ): string {
				return self::is_random_looking( self::unquote( $m[1] ) ) ? '' : $m[0];
			},
			$html
		);

		return (string) preg_replace_callback(
			"/({$ws}+(id|for|name|headers|class|aria-[\\w-]+|data-[\\w-]+|href){$ws}*={$ws}*){$value}/i",
			static function ( array $m ): string {
				$inner = self::unquote( $m[3] );
				if ( 'href' === strtolower( $m[2] ) && 0 !== strpos( $inner, '#' ) ) {
					return $m[0];
				}
				$quote = strlen( $m[3] ) > strlen( $inner ) ? $m[3][0] : '';
				return $m[1] . $quote . self::normalize_id_tokens( $inner ) . $quote;
			},
			$html
		);
	}

	/**
	 * Collapse whitespace (spec §2.3).
	 *
	 * @param string $html HTML.
	 * @return string
	 */
	private static function collapse( string $html ): string {
		$html = (string) preg_replace( '/[ \t\n\r\f]+/', ' ', $html );
		return trim( str_replace( '> <', '><', $html ), " \t\n\r\f" );
	}

	/**
	 * Normalize an element's outer HTML (spec §2).
	 *
	 * @param string $html Outer HTML.
	 * @return string
	 */
	public static function normalize_snippet( string $html ): string {
		return self::collapse( self::normalize_attributes( (string) preg_replace( '/<!--.*?-->/s', '', $html ) ) );
	}

	/**
	 * Hash of a normalized snippet.
	 *
	 * @param string $html Outer HTML.
	 * @return string SHA-256 hex.
	 */
	public static function snippet_hash( string $html ): string {
		return hash( 'sha256', self::normalize_snippet( $html ) );
	}

	/**
	 * Normalize a CSS selector for hashing (spec §3).
	 *
	 * @param string $selector Selector.
	 * @return string
	 */
	public static function normalize_selector( string $selector ): string {
		$selector = (string) preg_replace( self::UUID, '#uuid', $selector );
		$selector = (string) preg_replace( self::SELECTOR_TOKEN, '$1#', $selector );
		$selector = (string) preg_replace( '/:nth-(child|of-type)\(\d+\)/i', ':nth-$1(n)', $selector );
		return trim( (string) preg_replace( '/[ \t\n\r\f]+/', ' ', $selector ), " \t\n\r\f" );
	}

	/**
	 * Issue fingerprint (spec §4).
	 *
	 * @param string $rule_id      Rule ID.
	 * @param string $landmark     Landmark role.
	 * @param string $selector     Selector (raw).
	 * @param string $snippet_hash Snippet hash.
	 * @param int    $occurrence   Earlier identical issues on the page.
	 * @return string SHA-256 hex.
	 */
	public static function issue_fingerprint( string $rule_id, string $landmark, string $selector, string $snippet_hash, int $occurrence ): string {
		return hash(
			'sha256',
			implode( '|', array( $rule_id, $landmark, self::normalize_selector( $selector ), $snippet_hash, (string) $occurrence ) )
		);
	}

	/**
	 * Where an issue is on its page, without what it looks like: like the
	 * fingerprint but without the snippet hash (fingerprinting.md §4a). A
	 * dismissed issue whose snippet changed keeps its location, so the new
	 * one can be flagged "changed since dismissed" (M1-17). Server only.
	 *
	 * @param string $rule_id    Rule ID.
	 * @param string $landmark   Landmark role.
	 * @param string $selector   Selector (raw).
	 * @param int    $occurrence Earlier issues on the page with the same rule, landmark and normalized selector.
	 * @return string SHA-256 hex.
	 */
	public static function location_hash( string $rule_id, string $landmark, string $selector, int $occurrence ): string {
		return hash(
			'sha256',
			implode( '|', array( 'location', $rule_id, $landmark, self::normalize_selector( $selector ), (string) $occurrence ) )
		);
	}

	/**
	 * Normalize page content (spec §5).
	 *
	 * @param string $html Page HTML.
	 * @return string
	 */
	public static function normalize_content( string $html ): string {
		$html = (string) preg_replace( '/<!--.*?-->/s', '', $html );
		$html = (string) preg_replace( '/<(script|style|noscript)\b[^>]*>.*?<\/\1[ \t\n\r\f]*>/is', '', $html );
		$html = self::normalize_attributes( $html );
		$html = (string) preg_replace(
			'/\b\d{4}-\d{2}-\d{2}T\d{2}:\d{2}(?::\d{2}(?:\.\d+)?)?(?:Z|[+-]\d{2}:?\d{2})?\b/',
			'#datetime',
			$html
		);
		return self::collapse( $html );
	}

	/**
	 * Content fingerprint of a page HTML string (spec §5).
	 *
	 * @param string $html Page HTML.
	 * @return string SHA-256 hex.
	 */
	public static function content_fingerprint( string $html ): string {
		return hash( 'sha256', self::normalize_content( $html ) );
	}
}
