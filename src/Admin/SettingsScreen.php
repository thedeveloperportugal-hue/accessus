<?php
/**
 * "Settings" screen.
 *
 * @package Accessus
 */

namespace Accessus\Admin;

use Accessus\Assets;
use Accessus\Capabilities;
use Accessus\Contracts\Registrable;

/**
 * Accessus > Settings (M2-21): everything the plugin lets a site change.
 * Which roles may do what is Accessus Pro's. The screen is built by
 * src/js/settings/screen.ts in #accessus-settings-app, over REST.
 */
final class SettingsScreen implements Registrable {

	/** Menu slug. */
	public const PAGE = 'accessus-settings';

	/** Window global holding the config. */
	public const CONFIG_GLOBAL = 'accessusSettings';

	/**
	 * Asset loader.
	 *
	 * @var Assets
	 */
	private $assets;

	/**
	 * Screen hook suffix.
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
		// After Scan site, and before the developer tools.
		add_action( 'admin_menu', array( $this, 'add_page' ), 28 );
		add_action( 'admin_enqueue_scripts', array( $this, 'enqueue' ) );
	}

	/**
	 * Add the page under Accessibility.
	 *
	 * @return void
	 */
	public function add_page(): void {
		$hook       = add_submenu_page( DashboardScreen::PAGE, __( 'Accessibility settings', 'accessus' ), __( 'Settings', 'accessus' ), Capabilities::MANAGE_SETTINGS, self::PAGE, array( $this, 'render' ) );
		$this->hook = is_string( $hook ) ? $hook : '';
	}

	/**
	 * Config for the screen: the REST root and nonce, and whether the user may
	 * change the trusted script hosts.
	 *
	 * @return array{restUrl: string, nonce: string, canTrustHosts: bool}
	 */
	public static function config(): array {
		return array(
			'restUrl'       => esc_url_raw( rest_url( 'accessus/v1/' ) ),
			'nonce'         => wp_create_nonce( 'wp_rest' ),
			'canTrustHosts' => Capabilities::can_trust_script_hosts(),
		);
	}

	/**
	 * Load the bundle and its config on this page only.
	 *
	 * @param string $hook_suffix Current admin page.
	 * @return void
	 */
	public function enqueue( $hook_suffix ): void {
		if ( '' === $this->hook || $hook_suffix !== $this->hook || ! $this->assets->enqueue( 'settings' ) ) {
			return;
		}
		wp_add_inline_script(
			Assets::handle( 'settings' ),
			'window.' . self::CONFIG_GLOBAL . ' = ' . wp_json_encode( self::config(), JSON_HEX_TAG | JSON_HEX_AMP | JSON_UNESCAPED_SLASHES ) . ';',
			'before'
		);
	}

	/**
	 * Print the screen.
	 *
	 * @return void
	 */
	public function render(): void {
		if ( ! Capabilities::can( Capabilities::MANAGE_SETTINGS ) ) {
			wp_die( esc_html__( 'Sorry, you are not allowed to change accessibility settings.', 'accessus' ), 403 );
		}
		?>
		<div class="wrap" id="accessus-settings-screen">
			<?php Navigation::title( __( 'Accessibility settings', 'accessus' ) ); ?>
			<noscript>
				<div class="notice notice-error inline"><p><?php esc_html_e( 'The settings need JavaScript.', 'accessus' ); ?></p></div>
			</noscript>
			<?php ProMention::render_roles(); ?>
			<div id="accessus-settings-app"></div>
		</div>
		<?php
	}
}
