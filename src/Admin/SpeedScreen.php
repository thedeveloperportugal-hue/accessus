<?php
/**
 * "Page speed" screen.
 *
 * @package Accessus
 */

namespace Accessus\Admin;

use Accessus\Assets;
use Accessus\Capabilities;
use Accessus\Contracts\Registrable;
use Accessus\Scan\ScannerConfig;
use Accessus\Speed\Policy;

/**
 * Accessus > Scan > Page speed: how fast a page loads, measured in this
 * browser tab like the scans, with what to improve. Accessus checks the home
 * page; add-ons may allow other pages (Speed\Policy) and add panels
 * (`accessus.speed.panels`, src/js/shared/slots.ts). The screen is built by
 * src/js/speed/screen.ts in #accessus-speed-app.
 */
final class SpeedScreen implements Registrable {

	/** Menu slug. */
	public const PAGE = 'accessus-speed';

	/** Window global holding the config. */
	public const CONFIG_GLOBAL = 'accessusSpeed';

	/** Google's PageSpeed Insights, which the screen links to for a second opinion. */
	public const PAGESPEED_URL = 'https://pagespeed.web.dev/analysis';

	/**
	 * Asset loader.
	 *
	 * @var Assets
	 */
	private $assets;

	/**
	 * Which pages may be checked.
	 *
	 * @var Policy
	 */
	private $policy;

	/**
	 * Hook suffix of the page, once added.
	 *
	 * @var string
	 */
	private $hook = '';

	/**
	 * Constructor.
	 *
	 * @param Assets      $assets Asset loader.
	 * @param Policy|null $policy Which pages may be checked.
	 */
	public function __construct( Assets $assets, ?Policy $policy = null ) {
		$this->assets = $assets;
		$this->policy = $policy ?? new Policy();
	}

	/**
	 * Hook the menu and assets.
	 *
	 * @return void
	 */
	public function register(): void {
		// After Scan site.
		add_action( 'admin_menu', array( $this, 'add_page' ), 26 );
		add_action( 'admin_enqueue_scripts', array( $this, 'enqueue' ) );
	}

	/**
	 * Add the page under Accessibility.
	 *
	 * @return void
	 */
	public function add_page(): void {
		$hook       = add_submenu_page( DashboardScreen::PAGE, __( 'Page speed', 'accessus' ), __( 'Page speed', 'accessus' ), Capabilities::RUN_SCANS, self::PAGE, array( $this, 'render' ) );
		$this->hook = is_string( $hook ) ? $hook : '';
	}

	/**
	 * Config for the screen.
	 *
	 * @return array<string, mixed>
	 */
	public function config(): array {
		$scanner = ScannerConfig::build( '' );
		return array(
			'restUrl'      => $scanner['restUrl'],
			'nonce'        => $scanner['nonce'],
			'timeoutMs'    => $scanner['timeoutMs'],
			'home'         => esc_url_raw( $this->policy->home() ),
			'anyPage'      => $this->policy->any_page(),
			'pagespeedUrl' => self::PAGESPEED_URL,
		);
	}

	/**
	 * Load the screen's bundle and its config on this page only.
	 *
	 * @param string $hook_suffix Current admin page.
	 * @return void
	 */
	public function enqueue( $hook_suffix ): void {
		if ( '' === $this->hook || $hook_suffix !== $this->hook || ! $this->assets->enqueue( 'speed' ) ) {
			return;
		}
		wp_add_inline_script(
			Assets::handle( 'speed' ),
			'window.' . self::CONFIG_GLOBAL . ' = ' . wp_json_encode( $this->config(), JSON_HEX_TAG | JSON_HEX_AMP | JSON_UNESCAPED_SLASHES ) . ';',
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
			wp_die( esc_html__( 'Sorry, you are not allowed to check page speed.', 'accessus' ), 403 );
		}
		?>
		<div class="wrap" id="accessus-speed-screen">
			<?php Navigation::title( __( 'Page speed', 'accessus' ) ); ?>
			<noscript>
				<div class="notice notice-error inline"><p><?php esc_html_e( 'The speed check needs JavaScript: pages are measured in your browser.', 'accessus' ); ?></p></div>
			</noscript>
			<p class="accessus-speed-intro"><?php esc_html_e( 'A page that loads quickly helps everyone, and most of all people on slow connections, older devices or assistive technology. The check loads the page in this browser tab, as a logged-out visitor, and measures it. Nothing is sent to another site.', 'accessus' ); ?></p>
			<div id="accessus-speed-app"></div>
			<?php ProMention::render_speed(); ?>
		</div>
		<?php
	}
}
