<?php
/**
 * Registers and enqueues the plugin's built JS/CSS bundles.
 *
 * @package Accessus
 */

namespace Accessus;

/**
 * Loads build/<entry>.js, build/<entry>.css and build/<entry>.asset.php by entry name.
 *
 * Nothing is enqueued automatically: each feature enqueues only the entry it needs,
 * on the screens where it is needed. Logged-out visitors get no plugin assets.
 */
final class Assets {

	/**
	 * Entry names. Must match tools/entries.json (checked by AssetsTest).
	 */
	public const ENTRIES = array( 'engine', 'editor', 'queue', 'highlighter', 'admin', 'issues', 'dashboard', 'settings', 'fixes', 'fix-skip-link', 'fix-new-window', 'classic', 'feedback-form', 'feedback-block', 'eaa', 'statement-link-block', 'ui', 'speed' );

	public const HANDLE_PREFIX = 'accessus-';

	public const TEXT_DOMAIN = 'accessus';

	/**
	 * Absolute path to the build directory, with trailing slash.
	 *
	 * @var string
	 */
	private $build_dir;

	/**
	 * URL of the build directory, with trailing slash.
	 *
	 * @var string
	 */
	private $build_url;

	/**
	 * Absolute path to the languages directory for JSON translations.
	 *
	 * @var string
	 */
	private $languages_dir;

	/**
	 * Entries registered in this request, with their versions.
	 *
	 * @var array<string, string>
	 */
	private $registered = array();

	/**
	 * Constructor.
	 *
	 * @param string $build_dir     Absolute path to the build directory.
	 * @param string $build_url     URL of the build directory.
	 * @param string $languages_dir Absolute path to the languages directory.
	 */
	public function __construct( string $build_dir, string $build_url, string $languages_dir ) {
		$this->build_dir     = trailingslashit( $build_dir );
		$this->build_url     = trailingslashit( $build_url );
		$this->languages_dir = $languages_dir;
	}

	/**
	 * Script/style handle for an entry.
	 *
	 * @param string $entry Entry name.
	 * @return string
	 */
	public static function handle( string $entry ): string {
		return self::HANDLE_PREFIX . $entry;
	}

	/**
	 * Register an entry's script (and style, if built) without enqueueing it.
	 *
	 * @param string $entry Entry name, one of self::ENTRIES.
	 * @return bool True if registered (now or earlier), false if unknown or not built.
	 */
	public function register( string $entry ): bool {
		if ( isset( $this->registered[ $entry ] ) ) {
			return true;
		}

		if ( ! in_array( $entry, self::ENTRIES, true ) ) {
			_doing_it_wrong(
				__METHOD__,
				/* translators: %s: entry name. */
				esc_html( sprintf( __( 'Unknown asset entry "%s".', 'accessus' ), $entry ) ),
				'1.0.0'
			);
			return false;
		}

		$asset = $this->read_asset_file( $entry );
		if ( null === $asset ) {
			return false;
		}

		$handle = self::handle( $entry );

		wp_register_script(
			$handle,
			$this->build_url . $entry . '.js',
			$asset['dependencies'],
			$asset['version'],
			array( 'in_footer' => true )
		);

		if ( in_array( 'wp-i18n', $asset['dependencies'], true ) ) {
			wp_set_script_translations( $handle, self::TEXT_DOMAIN, $this->languages_dir );
		}

		if ( file_exists( $this->build_dir . $entry . '.css' ) ) {
			wp_register_style( $handle, $this->build_url . $entry . '.css', array(), $asset['version'] );
			// The build also writes <entry>-rtl.css; WordPress swaps it in for right-to-left languages.
			if ( file_exists( $this->build_dir . $entry . '-rtl.css' ) ) {
				wp_style_add_data( $handle, 'rtl', 'replace' );
			}
		}

		$this->registered[ $entry ] = $asset['version'];
		return true;
	}

	/**
	 * Versioned URL of an entry's script, for loading it outside the admin page
	 * (the engine is injected into the scan frame). Registers it first if needed.
	 *
	 * @param string $entry Entry name, one of self::ENTRIES.
	 * @return string|null Null if unknown or not built.
	 */
	public function script_url( string $entry ): ?string {
		if ( ! $this->register( $entry ) ) {
			return null;
		}
		return $this->build_url . $entry . '.js?ver=' . rawurlencode( $this->registered[ $entry ] );
	}

	/**
	 * Enqueue an entry's script and style. Registers it first if needed.
	 *
	 * @param string $entry Entry name, one of self::ENTRIES.
	 * @return bool True if enqueued, false if unknown or not built.
	 */
	public function enqueue( string $entry ): bool {
		if ( ! $this->register( $entry ) ) {
			return false;
		}

		$handle = self::handle( $entry );
		wp_enqueue_script( $handle );

		if ( wp_style_is( $handle, 'registered' ) ) {
			wp_enqueue_style( $handle );
		}

		return true;
	}

	/**
	 * Read build/<entry>.asset.php.
	 *
	 * @param string $entry Entry name.
	 * @return array{dependencies: string[], version: string}|null Null when the entry is not built.
	 */
	private function read_asset_file( string $entry ): ?array {
		$path = $this->build_dir . $entry . '.asset.php';

		if ( ! file_exists( $path ) || ! file_exists( $this->build_dir . $entry . '.js' ) ) {
			_doing_it_wrong(
				__METHOD__,
				/* translators: %s: entry name. */
				esc_html( sprintf( __( 'Asset entry "%s" is not built. Run "npm run build".', 'accessus' ), $entry ) ),
				'1.0.0'
			);
			return null;
		}

		$asset = require $path;

		return array(
			'dependencies' => isset( $asset['dependencies'] ) && is_array( $asset['dependencies'] ) ? array_values( $asset['dependencies'] ) : array(),
			'version'      => isset( $asset['version'] ) ? (string) $asset['version'] : ACCESSUS_VERSION,
		);
	}
}
