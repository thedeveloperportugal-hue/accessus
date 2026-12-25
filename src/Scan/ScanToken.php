<?php
/**
 * Signed scan tokens.
 *
 * @package Accessus
 */

namespace Accessus\Scan;

use Accessus\Options;
use Accessus\Repository\UrlRepository;

/**
 * Mints and verifies tokens that let one URL be rendered in scan mode.
 *
 * Format: base64url(payload) . "." . base64url(HMAC-SHA256(base64url(payload), secret)).
 * Payload: {"v":1,"u":<sha256 of normalized URL>,"uid":<user>,"exp":<unix>,"n":<nonce>}.
 * See docs/dev/security/scan-token.md for the threat model.
 */
final class ScanToken {

	/** Token lifetime in seconds. */
	public const TTL = 600;

	/** Allowed clock difference in seconds when checking a token's expiry. */
	public const CLOCK_SKEW = 60;

	/** Longest token accepted before any decoding. */
	public const MAX_LENGTH = 512;

	private const VERSION = 1;

	/**
	 * Returns the signing secret, or null when none exists yet.
	 *
	 * @var callable(bool): ?string
	 */
	private $secret_provider;

	/**
	 * Constructor.
	 *
	 * @param callable(bool): ?string $secret_provider Returns the secret; when its argument is true it must create one if missing.
	 */
	public function __construct( callable $secret_provider ) {
		$this->secret_provider = $secret_provider;
	}

	/**
	 * Token service backed by the accessus_scan_secret option.
	 *
	 * @return self
	 */
	public static function from_options(): self {
		return new self(
			static function ( bool $create ): ?string {
				$secret = get_option( Options::SCAN_SECRET );
				if ( is_string( $secret ) && 64 === strlen( $secret ) ) {
					return $secret;
				}
				if ( ! $create ) {
					return null;
				}

				$secret = bin2hex( random_bytes( 32 ) );
				// Not autoloaded: only needed on scan requests.
				if ( ! add_option( Options::SCAN_SECRET, $secret, '', false ) ) {
					update_option( Options::SCAN_SECRET, $secret, false );
				}
				return $secret;
			}
		);
	}

	/**
	 * Mint a token for one URL.
	 *
	 * @param string   $url     URL to scan.
	 * @param int      $user_id User requesting the scan.
	 * @param int|null $now     Current time; defaults to time().
	 * @return string
	 */
	public function mint( string $url, int $user_id, ?int $now = null ): string {
		$payload = self::base64url_encode(
			(string) wp_json_encode(
				array(
					'v'   => self::VERSION,
					'u'   => UrlRepository::hash( $url ),
					'uid' => $user_id,
					'exp' => ( $now ?? time() ) + self::TTL,
					'n'   => bin2hex( random_bytes( 8 ) ),
				)
			)
		);

		$secret = (string) call_user_func( $this->secret_provider, true );

		return $payload . '.' . self::base64url_encode( hash_hmac( 'sha256', $payload, $secret, true ) );
	}

	/**
	 * Verify a token for a URL.
	 *
	 * @param string   $token Token from the request.
	 * @param string   $url   URL being requested, without scan parameters.
	 * @param int|null $now   Current time; defaults to time().
	 * @return array{uid: int, exp: int}|null Claims when valid, null otherwise.
	 */
	public function verify( string $token, string $url, ?int $now = null ): ?array {
		if ( '' === $token || strlen( $token ) > self::MAX_LENGTH || 1 !== substr_count( $token, '.' ) ) {
			return null;
		}

		$secret = call_user_func( $this->secret_provider, false );
		if ( ! is_string( $secret ) || '' === $secret ) {
			return null;
		}

		list( $payload, $signature ) = explode( '.', $token );
		$expected                    = self::base64url_encode( hash_hmac( 'sha256', $payload, $secret, true ) );
		if ( ! hash_equals( $expected, $signature ) ) {
			return null;
		}

		$claims = json_decode( (string) self::base64url_decode( $payload ), true );
		if (
			! is_array( $claims )
			|| self::VERSION !== ( $claims['v'] ?? null )
			|| ! is_string( $claims['u'] ?? null )
			|| ! is_int( $claims['uid'] ?? null )
			|| ! is_int( $claims['exp'] ?? null )
		) {
			return null;
		}

		$now = $now ?? time();
		if ( $claims['exp'] < $now || $claims['exp'] > $now + self::TTL + self::CLOCK_SKEW ) {
			return null;
		}

		if ( ! hash_equals( $claims['u'], UrlRepository::hash( $url ) ) ) {
			return null;
		}

		return array(
			'uid' => $claims['uid'],
			'exp' => $claims['exp'],
		);
	}

	/**
	 * URL-safe base64 without padding.
	 *
	 * @param string $data Bytes.
	 * @return string
	 */
	private static function base64url_encode( string $data ): string {
		return rtrim( strtr( base64_encode( $data ), '+/', '-_' ), '=' ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_encode -- Token encoding, not obfuscation.
	}

	/**
	 * Decode URL-safe base64.
	 *
	 * @param string $data Encoded string.
	 * @return string|false
	 */
	private static function base64url_decode( string $data ) {
		return base64_decode( strtr( $data, '-_', '+/' ), true ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_decode -- Token decoding, not obfuscation.
	}
}
