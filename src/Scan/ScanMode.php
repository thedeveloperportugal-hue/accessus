<?php
/**
 * Scan render mode.
 *
 * @package Accessus
 */

namespace Accessus\Scan;

use Accessus\Capabilities;

/**
 * Renders a front-end request as a logged-out, uncached, same-origin-framable
 * page when it carries a valid scan token (?a11y_scan=...).
 *
 * Scan mode can only lower privilege: the request is never authenticated as
 * anyone. Invalid tokens are ignored and the page renders normally.
 * Threat model: docs/dev/security/scan-token.md.
 */
final class ScanMode {

	public const PARAM           = 'a11y_scan';
	public const ISOLATION_PARAM = 'a11y_isolation';

	/**
	 * Token service.
	 *
	 * @var ScanToken
	 */
	private $tokens;

	/**
	 * Copy of $_SERVER.
	 *
	 * @var array<string, mixed>
	 */
	private $server;

	/**
	 * Copy of $_GET.
	 *
	 * @var array<string, mixed>
	 */
	private $get;

	/**
	 * Response headers.
	 *
	 * @var Headers
	 */
	private $headers;

	/**
	 * Script policy.
	 *
	 * @var ScriptPolicy
	 */
	private $scripts;

	/**
	 * Script policy text, once computed (false until then).
	 *
	 * @var string|null|false
	 */
	private $script_policy = false;

	/**
	 * Cached result of is_active().
	 *
	 * @var bool|null
	 */
	private $active = null;

	/**
	 * User who minted the token, once is_active() accepted it.
	 *
	 * @var int
	 */
	private $user_id = 0;

	/**
	 * Scheme, host and port of the site, as "scheme://host[:port]".
	 *
	 * @var string
	 */
	private $origin;

	/**
	 * Constructor.
	 *
	 * @param ScanToken            $tokens   Token service.
	 * @param string               $home_url Site home URL; its scheme, host and port are used for the current URL.
	 * @param array<string, mixed> $server   Request server variables.
	 * @param array<string, mixed> $get      Request query parameters.
	 * @param Headers|null         $headers  Response headers; defaults to PHP's.
	 * @param ScriptPolicy|null    $scripts  Script policy.
	 */
	public function __construct( ScanToken $tokens, string $home_url, array $server, array $get, ?Headers $headers = null, ?ScriptPolicy $scripts = null ) {
		$this->tokens  = $tokens;
		$this->origin  = self::origin( $home_url );
		$this->server  = $server;
		$this->get     = $get;
		$this->headers = $headers ?? new PhpHeaders();
		$this->scripts = $scripts ?? new ScriptPolicy();
	}

	/**
	 * Scan mode for the current request.
	 *
	 * @return self
	 */
	public static function from_globals(): self {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- The signed token is the authorization; it is verified in is_active().
		return new self( ScanToken::from_options(), home_url( '/' ), $_SERVER, $_GET );
	}

	/**
	 * Scheme, host and port of a URL.
	 *
	 * @param string $url URL.
	 * @return string
	 */
	private static function origin( string $url ): string {
		$parts = wp_parse_url( $url );
		if ( ! is_array( $parts ) || empty( $parts['host'] ) ) {
			return '';
		}
		return ( $parts['scheme'] ?? 'https' ) . '://' . $parts['host'] . ( isset( $parts['port'] ) ? ':' . $parts['port'] : '' );
	}

	/**
	 * Build the URL that loads a page in scan mode.
	 *
	 * Appends the parameter without re-encoding the page's own query string, so
	 * the URL seen by the server matches the URL the token was minted for.
	 *
	 * @param string $url       Page URL; any #fragment is dropped.
	 * @param string $token     Token minted for $url.
	 * @param string $isolation Isolation mode of the scanning page (Isolation::*).
	 * @return string
	 */
	public static function scan_url( string $url, string $token, string $isolation = Isolation::NONE ): string {
		$url       = explode( '#', $url, 2 )[0];
		$url      .= ( false === strpos( $url, '?' ) ? '?' : '&' ) . self::PARAM . '=' . rawurlencode( $token );
		$isolation = Isolation::from( $isolation );
		if ( Isolation::NONE !== $isolation ) {
			$url .= '&' . self::ISOLATION_PARAM . '=' . $isolation;
		}
		return $url;
	}

	/**
	 * Isolation mode requested for this scan.
	 *
	 * The mode isn't part of the token: it only selects which isolation headers
	 * the frame gets, never privileges.
	 *
	 * @return string Isolation::*.
	 */
	public function isolation(): string {
		return Isolation::from( $this->get[ self::ISOLATION_PARAM ] ?? null );
	}

	/**
	 * Hook in when this request could be a scan request. Call as early as possible.
	 *
	 * @return void
	 */
	public function boot(): void {
		if ( ! $this->is_candidate() ) {
			return;
		}

		add_filter( 'determine_current_user', array( $this, 'filter_current_user' ), PHP_INT_MAX );
		add_action( 'init', array( $this, 'apply' ), 0 );
	}

	/**
	 * Whether the request has a token and is a plain front-end page load.
	 *
	 * Never AJAX, REST, cron, XML-RPC, wp-admin or a non-GET/HEAD method, so
	 * scan mode cannot be used for writes.
	 *
	 * @return bool
	 */
	public function is_candidate(): bool {
		if ( ! isset( $this->get[ self::PARAM ] ) || ! is_string( $this->get[ self::PARAM ] ) ) {
			return false;
		}

		$method = strtoupper( (string) ( $this->server['REQUEST_METHOD'] ?? 'GET' ) );
		if ( 'GET' !== $method && 'HEAD' !== $method ) {
			return false;
		}

		$script = basename( (string) ( $this->server['SCRIPT_NAME'] ?? '' ) );
		if ( in_array( $script, array( 'admin-ajax.php', 'wp-cron.php', 'xmlrpc.php', 'wp-login.php' ), true ) ) {
			return false;
		}

		$uri = (string) ( $this->server['REQUEST_URI'] ?? '' );
		if (
			isset( $this->get['rest_route'] )
			|| false !== strpos( $uri, '/' . rest_get_url_prefix() . '/' )
			|| false !== strpos( $uri, '/wp-admin/' )
		) {
			return false;
		}

		return true;
	}

	/**
	 * Whether this request is a valid scan request. Computed once.
	 *
	 * @return bool
	 */
	public function is_active(): bool {
		if ( null !== $this->active ) {
			return $this->active;
		}

		$this->active = false;
		if ( ! $this->is_candidate() ) {
			return false;
		}

		$claims = $this->tokens->verify( (string) $this->get[ self::PARAM ], $this->current_url() );
		if ( null === $claims || $claims['uid'] < 1 ) {
			return false;
		}

		// The minter must still exist and still be allowed to run scans.
		if ( ! get_userdata( $claims['uid'] ) || ! Capabilities::can( Capabilities::RUN_SCANS, $claims['uid'] ) ) {
			return false;
		}

		$this->active  = true;
		$this->user_id = $claims['uid'];
		return true;
	}

	/**
	 * Force the logged-out user for valid scan requests.
	 *
	 * @param int|false $user_id User determined so far.
	 * @return int|false
	 */
	public function filter_current_user( $user_id ) {
		return $this->is_active() ? 0 : $user_id;
	}

	/**
	 * On init: hide the admin bar, bypass page caches, and queue the scan headers.
	 *
	 * The framing, isolation and script-policy headers are rewritten in an
	 * output-buffer handler, just before headers go out, so senders on any later
	 * hook (e.g. template_redirect) can't override them, and the site's CSP is
	 * kept.
	 *
	 * @return void
	 */
	public function apply(): void {
		if ( ! $this->is_active() ) {
			return;
		}

		// User 0 was set by filter_current_user(); make sure later code sees it
		// even if the current user was determined before this plugin loaded.
		wp_set_current_user( 0 );

		add_filter( 'show_admin_bar', '__return_false', PHP_INT_MAX );

		foreach ( array( 'DONOTCACHEPAGE', 'DONOTCACHEOBJECT', 'DONOTCACHEDB' ) as $constant ) {
			if ( ! defined( $constant ) ) {
				define( $constant, true ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.VariableConstantNameFound -- Standard constants that page/object cache plugins honor.
			}
		}
		add_filter( 'do_rocket_generate_caching_files', '__return_false', PHP_INT_MAX );
		do_action( 'litespeed_control_set_nocache', 'accessus scan' ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- LiteSpeed Cache's documented no-cache hook.

		add_action( 'send_headers', array( $this, 'send_headers' ), PHP_INT_MAX );
		ob_start( array( $this, 'rewrite_buffer' ) );
		// Before any enqueued script, so it sees every blocked one.
		add_action( 'wp_head', array( $this, 'print_blocked_recorder' ), PHP_INT_MIN );

		// A draft preview (M1-10): the logged-out request may see that one post if
		// the token's minter can edit it.
		$preview = PreviewAccess::post_id( $this->current_url() );
		if ( $preview > 0 && user_can( $this->user_id, 'edit_post', $preview ) ) {
			add_filter( 'the_posts', array( new PreviewAccess( $preview ), 'reveal' ), 10, 2 );
		}
	}

	/**
	 * Send the scan response headers.
	 *
	 * Also rewrites the framing headers set so far; rewrite_buffer() repeats
	 * that for anything sent later.
	 *
	 * @return void
	 */
	public function send_headers(): void {
		if ( ! $this->is_active() ) {
			return;
		}

		nocache_headers();

		foreach (
			array(
				'Cache-Control' => 'no-store, no-cache, must-revalidate, max-age=0, private',
				'X-Robots-Tag'  => 'noindex, nofollow',
			) as $name => $value
		) {
			$this->headers->remove( $name );
			$this->headers->add( $name . ': ' . $value );
		}

		$this->rewrite_headers();
	}

	/**
	 * Output-buffer handler: rewrite the framing and isolation headers once,
	 * before the first output (and with it the headers) goes out.
	 *
	 * @param string $buffer Output.
	 * @param int    $phase  PHP_OUTPUT_HANDLER_* flags.
	 * @return string The output, unchanged.
	 */
	public function rewrite_buffer( $buffer, $phase = 0 ) { // phpcs:ignore Generic.CodeAnalysis.UnusedFunctionParameter.FoundAfterLastUsed -- ob_start() callback signature.
		$this->rewrite_headers();
		return $buffer;
	}

	/**
	 * The script policy for this response (ScriptPolicy), computed once.
	 *
	 * @return string|null Null when it's turned off.
	 */
	public function script_policy(): ?string {
		if ( false === $this->script_policy ) {
			$this->script_policy = $this->scripts->header_value();
		}
		return $this->script_policy;
	}

	/**
	 * On wp_head: print the script that records which script origins the script
	 * policy blocked (ScriptPolicy::recorder()).
	 *
	 * @return void
	 */
	public function print_blocked_recorder(): void {
		$policy = $this->is_active() ? $this->script_policy() : null;
		if ( null === $policy ) {
			return;
		}
		// The attribute keeps it out of scans and the content fingerprint.
		wp_print_inline_script_tag( ScriptPolicy::recorder( $policy ), array( 'data-accessus-ui' => true ) );
	}

	/**
	 * Replace the framing, isolation and script-policy headers
	 * (ScanHeaders::rewrite()).
	 *
	 * @return void
	 */
	public function rewrite_headers(): void {
		if ( ! $this->is_active() || $this->headers->sent() ) {
			return;
		}

		$result = ScanHeaders::rewrite( $this->headers->all(), $this->isolation(), $this->script_policy() );
		foreach ( $result['remove'] as $name ) {
			$this->headers->remove( $name );
		}
		foreach ( $result['send'] as $line ) {
			$this->headers->add( $line );
		}
	}

	/**
	 * The requested URL without the scan parameters, keeping the original
	 * encoding of everything else.
	 *
	 * Scheme, host and port come from the site's home URL, not the request, so
	 * proxies and CDNs that change Host or HTTPS don't break verification and a
	 * spoofed Host header has no effect.
	 *
	 * @return string
	 */
	public function current_url(): string {
		$uri = (string) ( $this->server['REQUEST_URI'] ?? '/' );

		$parts = explode( '?', $uri, 2 );
		$path  = $parts[0];
		$query = $parts[1] ?? '';

		$kept = array();
		foreach ( '' === $query ? array() : explode( '&', $query ) as $pair ) {
			$key = rawurldecode( explode( '=', $pair, 2 )[0] );
			if ( self::PARAM !== $key && self::ISOLATION_PARAM !== $key ) {
				$kept[] = $pair;
			}
		}

		return $this->origin . $path . ( empty( $kept ) ? '' : '?' . implode( '&', $kept ) );
	}
}
