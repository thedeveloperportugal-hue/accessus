<?php
/**
 * "Scan a URL" developer screen.
 *
 * @package Accessus
 */

namespace Accessus\Admin;

use Accessus\Assets;
use Accessus\Capabilities;
use Accessus\Contracts\Registrable;
use Accessus\Support\DevTools;
use Accessus\Scan\ResultsIngestor;
use Accessus\Scan\ScannerConfig;

/**
 * Internal screen under Tools that scans one URL end to end: mint a token,
 * load the page as a logged-out visitor in a hidden frame, run the engine,
 * store the results and show them in a raw table (src/js/admin/scan-harness).
 *
 * Only available with the developer tools on (Support\DevTools: the
 * ACCESSUS_DEV_TOOLS constant, a debug build, or the accessus_dev_tools_enabled
 * filter).
 */
final class ScanHarness implements Registrable {

	/** Admin page slug. */
	public const PAGE = 'accessus-scan-a-url';

	/** Frame and engine load timeout, in milliseconds. */
	public const TIMEOUT_MS = ScannerConfig::TIMEOUT_MS;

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
	 * Whether developer tools are enabled.
	 *
	 * @return bool
	 */
	public static function enabled(): bool {
		return DevTools::enabled();
	}

	/**
	 * Hook the screen when developer tools are enabled.
	 *
	 * @return void
	 */
	public function register(): void {
		if ( ! self::enabled() ) {
			return;
		}
		add_action( 'admin_menu', array( $this, 'add_page' ) );
		add_action( 'admin_enqueue_scripts', array( $this, 'enqueue' ) );
	}

	/**
	 * Add the page under Tools.
	 *
	 * @return void
	 */
	public function add_page(): void {
		$hook       = add_management_page(
			__( 'Scan a URL', 'accessus' ),
			__( 'Scan a URL', 'accessus' ),
			Capabilities::RUN_SCANS,
			self::PAGE,
			array( $this, 'render' )
		);
		$this->hook = is_string( $hook ) ? $hook : '';
	}

	/**
	 * Load the admin bundle and its config on this page only.
	 *
	 * @param string $hook_suffix Current admin page.
	 * @return void
	 */
	public function enqueue( $hook_suffix ): void {
		if ( '' === $this->hook || $hook_suffix !== $this->hook ) {
			return;
		}

		$engine_url = $this->assets->script_url( 'engine' );
		if ( null === $engine_url || ! $this->assets->enqueue( 'admin' ) ) {
			return;
		}

		wp_add_inline_script(
			Assets::handle( 'admin' ),
			ScannerConfig::script( 'accessusHarness', $engine_url ),
			'before'
		);
	}

	/**
	 * Config for the screen's script.
	 *
	 * @param string $engine_url URL of the engine bundle.
	 * @return array{restUrl: string, nonce: string, engineUrl: string, timeoutMs: int}
	 */
	public function config( string $engine_url ): array {
		return ScannerConfig::build( $engine_url );
	}

	/**
	 * Print the screen. Element IDs match src/js/admin/scan-harness/constants.ts.
	 *
	 * @return void
	 */
	public function render(): void {
		if ( ! Capabilities::can( Capabilities::RUN_SCANS ) ) {
			wp_die( esc_html__( 'Sorry, you are not allowed to run accessibility scans.', 'accessus' ), 403 );
		}
		?>
		<div class="wrap">
			<h1><?php esc_html_e( 'Scan a URL', 'accessus' ); ?></h1>
			<div class="notice notice-info inline">
				<p><?php esc_html_e( 'Developer tool. It scans one page of this site as a logged-out visitor, stores the issues and lists them as raw data. It will be replaced by the scanner screens.', 'accessus' ); ?></p>
			</div>
			<noscript>
				<div class="notice notice-error inline"><p><?php esc_html_e( 'Scanning needs JavaScript: pages are checked in your browser.', 'accessus' ); ?></p></div>
			</noscript>
			<form id="accessus-harness-form" novalidate>
				<table class="form-table" role="presentation">
					<tr>
						<th scope="row"><label for="accessus-harness-url"><?php esc_html_e( 'Page URL', 'accessus' ); ?></label></th>
						<td>
							<input type="url" id="accessus-harness-url" class="regular-text code" required value="<?php echo esc_url( home_url( '/' ) ); ?>" aria-describedby="accessus-harness-url-help">
							<p class="description" id="accessus-harness-url-help"><?php esc_html_e( 'Must be a page on this site.', 'accessus' ); ?></p>
						</td>
					</tr>
					<tr>
						<th scope="row"><?php esc_html_e( 'Viewport', 'accessus' ); ?></th>
						<td>
							<fieldset>
								<legend class="screen-reader-text"><?php esc_html_e( 'Viewport', 'accessus' ); ?></legend>
								<label><input type="radio" name="accessus-harness-viewport" value="desktop" checked> <?php esc_html_e( 'Desktop (1280 px wide)', 'accessus' ); ?></label><br>
								<label><input type="radio" name="accessus-harness-viewport" value="mobile"> <?php esc_html_e( 'Mobile (375 px wide)', 'accessus' ); ?></label>
							</fieldset>
						</td>
					</tr>
				</table>
				<p class="submit">
					<button type="submit" id="accessus-harness-submit" class="button button-primary"><?php esc_html_e( 'Scan', 'accessus' ); ?></button>
				</p>
			</form>
			<p id="accessus-harness-status" role="status" aria-live="polite"></p>
			<?php // Wide tables scroll in their own box on narrow screens (WCAG 1.4.10), reachable by keyboard. ?>
			<style>.accessus-table-scroll{overflow-x:auto;max-width:100%}.accessus-table-scroll:empty{display:none}.accessus-table-scroll:focus-visible{outline:2px solid var(--wp-admin-theme-color,#2271b1);outline-offset:2px}.accessus-table-scroll code{word-break:break-all}</style>
			<div id="accessus-harness-results" class="accessus-table-scroll" role="region" tabindex="0" aria-label="<?php esc_attr_e( 'Scan results', 'accessus' ); ?>"></div>
			<p class="description">
				<?php
				printf(
					/* translators: %d: maximum number of issues. */
					esc_html__( 'Pages with more than %d issues are rejected by the server.', 'accessus' ),
					(int) ResultsIngestor::MAX_ISSUES
				);
				?>
			</p>
		</div>
		<?php
	}
}
