<?php
/**
 * "Scan site" screen.
 *
 * @package Accessus
 */

namespace Accessus\Admin;

use Accessus\Assets;
use Accessus\Capabilities;
use Accessus\Contracts\Registrable;
use Accessus\Queue\RunService;
use Accessus\Scan\ScannerConfig;
use Accessus\Scan\ScriptPolicy;
use Accessus\Settings\GeneralSettings;

/**
 * Accessus > Scan site (M1-14): the full-site scan, run in this browser
 * tab by the queue runner (M1-13). The screen is built by src/js/queue/screen.ts
 * in #accessus-scan-app.
 */
final class ScanScreen implements Registrable {

	/** Menu slug. */
	public const PAGE = 'accessus-scan';

	/** Window global holding the config. */
	public const CONFIG_GLOBAL = 'accessusQueue';

	/** Pages loading at once. */
	public const CONCURRENCY = 2;

	/**
	 * Asset loader.
	 *
	 * @var Assets
	 */
	private $assets;

	/**
	 * Hook suffix of the page, once added.
	 *
	 * @var string
	 */
	private $hook = '';

	/**
	 * Constructor.
	 *
	 * @param Assets $assets Asset loader.
	 */
	public function __construct( Assets $assets ) {
		$this->assets = $assets;
	}

	/**
	 * Hook the menu and assets.
	 *
	 * @return void
	 */
	public function register(): void {
		// After the dashboard adds the Accessibility menu, and the issues list.
		add_action( 'admin_menu', array( $this, 'add_page' ), 25 );
		add_action( 'admin_enqueue_scripts', array( $this, 'enqueue' ) );
	}

	/**
	 * Add the page under Accessibility.
	 *
	 * @return void
	 */
	public function add_page(): void {
		$hook       = add_submenu_page( DashboardScreen::PAGE, __( 'Scan site', 'accessus' ), __( 'Scan site', 'accessus' ), Capabilities::RUN_SCANS, self::PAGE, array( $this, 'render' ) );
		$this->hook = is_string( $hook ) ? $hook : '';
	}

	/**
	 * Pages a scan loads at once in the browser.
	 *
	 * @return int At least 1.
	 */
	public static function concurrency(): int {
		/**
		 * Pages a scan loads at once in the browser.
		 *
		 * @param int $concurrency Pages at once.
		 */
		return max( 1, (int) apply_filters( 'accessus_scan_concurrency', self::CONCURRENCY ) );
	}

	/**
	 * Config for the runner.
	 *
	 * @param string $engine_url URL of the engine bundle.
	 * @return array<string, mixed>
	 */
	public static function config( string $engine_url ): array {
		return array_merge(
			ScannerConfig::build( $engine_url ),
			array(
				'concurrency'  => self::concurrency(),
				'throttleMs'   => ( new GeneralSettings() )->throttle_ms(),
				'lease'        => RunService::LEASE,
				// Only for those who can do something about it.
				'blockedHosts' => Capabilities::can( Capabilities::MANAGE_SETTINGS ) ? count( ( new ScriptPolicy() )->blocked() ) : 0,
				'settingsUrl'  => esc_url_raw( admin_url( 'admin.php?page=' . SettingsScreen::PAGE ) ),
				'reflow'       => ( new GeneralSettings() )->get()['reflow_checks'],
			)
		);
	}

	/**
	 * Load the queue bundle and its config on this page only.
	 *
	 * @param string $hook_suffix Current admin page.
	 * @return void
	 */
	public function enqueue( $hook_suffix ): void {
		if ( '' === $this->hook || $hook_suffix !== $this->hook ) {
			return;
		}
		$engine_url = $this->assets->script_url( 'engine' );
		if ( null === $engine_url || ! $this->assets->enqueue( 'queue' ) ) {
			return;
		}
		wp_add_inline_script(
			Assets::handle( 'queue' ),
			'window.' . self::CONFIG_GLOBAL . ' = ' . wp_json_encode( self::config( $engine_url ), JSON_HEX_TAG | JSON_HEX_AMP | JSON_UNESCAPED_SLASHES ) . ';',
			'before'
		);
	}

	/**
	 * Print the screen.
	 *
	 * @return void
	 */
	public function render(): void {
		if ( ! Capabilities::can( Capabilities::RUN_SCANS ) ) {
			wp_die( esc_html__( 'Sorry, you are not allowed to run accessibility scans.', 'accessus' ), 403 );
		}
		?>
		<div class="wrap" id="accessus-scan-screen">
			<?php Navigation::title( __( 'Scan site', 'accessus' ) ); ?>
			<noscript>
				<div class="notice notice-error inline"><p><?php esc_html_e( 'Scanning needs JavaScript: pages are checked in your browser.', 'accessus' ); ?></p></div>
			</noscript>
			<p><?php esc_html_e( 'Pages are checked in this browser tab, at desktop and mobile widths, as a logged-out visitor would see them. You can leave and come back: the scan carries on where it stopped.', 'accessus' ); ?></p>
			<?php ProMention::render_shop(); ?>
			<div id="accessus-scan-app"></div>
		</div>
		<?php
	}
}
