<?php
/**
 * The beta build channel (M2-25).
 *
 * @package Accessus
 */

namespace Accessus\Dogfood;

use Accessus\Contracts\Registrable;
use Accessus\Options;
use Accessus\Support\DevTools;

/**
 * Tells beta sites when a newer beta build is out, and where to send
 * feedback.
 *
 * - **Only in beta builds:** `npm run plugin-zip -- --debug --beta-feed=<url>
 *   --feedback-url=<url>` writes both addresses to BETA_CHANNEL.json in the
 *   plugin folder. Other builds have no such file, and nothing here runs.
 * - **The feed** is a JSON file we publish: `{"version": "0.2.0-beta.1",
 *   "url": "<the zip on the same host>"}`. It’s fetched at
 *   most once a day, and only when someone opens the Dogfooding screen, with
 *   a user agent that doesn't name the site. The download must be on the
 *   feed's host, over HTTPS.
 * - **What it found** stays in an option, so the Plugins screen can say a
 *   newer beta is out without a request of its own.
 */
final class BetaChannel implements Registrable {

	/** Build file with the feed and feedback addresses. */
	public const FILE = 'BETA_CHANNEL.json';

	/** Time between checks. */
	public const CHECK_EVERY = DAY_IN_SECONDS;

	/** Largest feed read. */
	public const MAX_BYTES = 65536;

	/**
	 * HTTP GET, as wp_safe_remote_get().
	 *
	 * @var callable(string, array<string, mixed>): (array<string, mixed>|\WP_Error)
	 */
	private $get;

	/**
	 * Constructor.
	 *
	 * @param (callable(string, array<string, mixed>): (array<string, mixed>|\WP_Error))|null $get HTTP GET; defaults to wp_safe_remote_get().
	 */
	public function __construct( ?callable $get = null ) {
		$this->get = $get ?? static function ( string $url, array $args ) {
			return wp_safe_remote_get( $url, $args );
		};
	}

	/**
	 * The build's addresses, each '' when not set or not HTTPS.
	 *
	 * @return array{feed: string, feedback: string}
	 */
	public static function config(): array {
		$file   = ACCESSUS_PLUGIN_DIR . self::FILE;
		$stored = is_readable( $file ) ? json_decode( (string) file_get_contents( $file ), true ) : null; // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- A local file in the plugin folder.
		$stored = is_array( $stored ) ? $stored : array();

		/**
		 * Filters the beta channel's feed and feedback addresses (M2-25).
		 * Beta builds set them in BETA_CHANNEL.json.
		 *
		 * @param array<string, string> $config Addresses: feed and feedback, '' when not set.
		 */
		$config = (array) apply_filters(
			'accessus_beta_channel',
			array(
				'feed'     => (string) ( $stored['feed'] ?? '' ),
				'feedback' => (string) ( $stored['feedback'] ?? '' ),
			)
		);
		return array(
			'feed'     => self::https( (string) ( $config['feed'] ?? '' ) ),
			'feedback' => self::https( (string) ( $config['feedback'] ?? '' ) ),
		);
	}

	/**
	 * Whether this build checks for newer betas.
	 *
	 * @return bool
	 */
	public static function enabled(): bool {
		return DevTools::enabled() && '' !== self::config()['feed'];
	}

	/**
	 * What the last check found.
	 *
	 * @return array{checked_at: int, version: string, url: string, error: string}
	 */
	public static function stored(): array {
		$stored = get_option( Options::BETA_LATEST, array() );
		$stored = is_array( $stored ) ? $stored : array();
		return array(
			'checked_at' => (int) ( $stored['checked_at'] ?? 0 ),
			'version'    => (string) ( $stored['version'] ?? '' ),
			'url'        => (string) ( $stored['url'] ?? '' ),
			'error'      => (string) ( $stored['error'] ?? '' ),
		);
	}

	/**
	 * The newer beta, if the last check found one.
	 *
	 * @return array{version: string, url: string}|null
	 */
	public static function newer(): ?array {
		$stored = self::stored();
		if ( ! self::enabled() || '' === $stored['version'] || ! version_compare( $stored['version'], ACCESSUS_VERSION, '>' ) ) {
			return null;
		}
		return array(
			'version' => $stored['version'],
			'url'     => $stored['url'],
		);
	}

	/**
	 * Check the feed, unless it was checked less than a day ago.
	 *
	 * @param int $now Unix time.
	 * @return array{checked_at: int, version: string, url: string, error: string}
	 */
	public function check( int $now ): array {
		$stored = self::stored();
		$feed   = self::config()['feed'];
		if ( ! self::enabled() || $now - $stored['checked_at'] < self::CHECK_EVERY ) {
			return $stored;
		}

		$result   = array(
			'checked_at' => $now,
			'version'    => $stored['version'],
			'url'        => $stored['url'],
			'error'      => '',
		);
		$response = ( $this->get )(
			$feed,
			array(
				'timeout'             => 5,
				'redirection'         => 2,
				'limit_response_size' => self::MAX_BYTES,
				// WordPress's default names the site.
				'user-agent'          => 'accessus/' . ACCESSUS_VERSION,
			)
		);
		$data     = is_wp_error( $response ) ? null : json_decode( (string) wp_remote_retrieve_body( $response ), true );
		$version  = is_array( $data ) ? (string) ( $data['version'] ?? '' ) : '';
		$url      = is_array( $data ) ? self::https( (string) ( $data['url'] ?? '' ) ) : '';
		if ( is_wp_error( $response ) ) {
			$result['error'] = $response->get_error_message();
		} elseif ( 200 !== (int) wp_remote_retrieve_response_code( $response ) ) {
			/* translators: %d: HTTP status code. */
			$result['error'] = sprintf( __( 'The feed answered with HTTP %d.', 'accessus' ), (int) wp_remote_retrieve_response_code( $response ) );
		} elseif ( ! preg_match( '/^[0-9][0-9A-Za-z.+-]{0,39}$/', $version ) || '' === $url || wp_parse_url( $url, PHP_URL_HOST ) !== wp_parse_url( $feed, PHP_URL_HOST ) ) {
			$result['error'] = __( 'The feed isn’t a beta version file.', 'accessus' );
		} else {
			$result['version'] = $version;
			$result['url']     = $url;
		}
		update_option( Options::BETA_LATEST, $result, false );
		return $result;
	}

	/**
	 * Say on the Plugins screen that a newer beta is out.
	 *
	 * @return void
	 */
	public function register(): void {
		if ( self::enabled() ) {
			add_action( 'after_plugin_row_' . plugin_basename( ACCESSUS_PLUGIN_FILE ), array( $this, 'plugin_row' ), 10, 0 );
		}
	}

	/**
	 * The notice under the plugin's row.
	 *
	 * @return void
	 */
	public function plugin_row(): void {
		$newer = self::newer();
		if ( null === $newer || ! current_user_can( 'update_plugins' ) ) {
			return;
		}
		$table = $GLOBALS['wp_list_table'] ?? null;
		printf(
			'<tr class="plugin-update-tr active"><td colspan="%d" class="plugin-update colspanchange"><div class="update-message notice inline notice-warning notice-alt"><p>%s <a href="%s">%s</a></p></div></td></tr>',
			is_object( $table ) && method_exists( $table, 'get_column_count' ) ? (int) $table->get_column_count() : 4,
			/* translators: %s: version number. */
			esc_html( sprintf( __( 'Beta %s of Accessus is out.', 'accessus' ), $newer['version'] ) ),
			esc_url( $newer['url'] ),
			/* translators: %s: version number. */
			esc_html( sprintf( __( 'Download beta %s', 'accessus' ), $newer['version'] ) )
		);
	}

	/**
	 * An HTTPS address, or ''.
	 *
	 * @param string $url Address.
	 * @return string
	 */
	private static function https( string $url ): string {
		return 'https' === wp_parse_url( $url, PHP_URL_SCHEME ) && '' !== (string) wp_parse_url( $url, PHP_URL_HOST ) ? esc_url_raw( $url ) : '';
	}
}
