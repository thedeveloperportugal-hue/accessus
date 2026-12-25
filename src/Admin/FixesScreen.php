<?php
/**
 * "Fixes" screen.
 *
 * @package Accessus
 */

namespace Accessus\Admin;

use Accessus\Assets;
use Accessus\Capabilities;
use Accessus\Contracts\Registrable;

/**
 * Accessus > Fixes (M2-18): turn each fix on or off, with what it changes.
 * The screen is built by src/js/fixes/screen.ts in #accessus-fixes-app, over REST.
 */
final class FixesScreen implements Registrable {

	/** Menu slug. */
	public const PAGE = 'accessus-fixes';

	/** Window global holding the config. */
	public const CONFIG_GLOBAL = 'accessusFixes';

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
		// After Scan site, and before Settings.
		add_action( 'admin_menu', array( $this, 'add_page' ), 26 );
		add_action( 'admin_enqueue_scripts', array( $this, 'enqueue' ) );
	}

	/**
	 * Add the page under Accessibility.
	 *
	 * @return void
	 */
	public function add_page(): void {
		$hook       = add_submenu_page( DashboardScreen::PAGE, __( 'Accessibility fixes', 'accessus' ), __( 'Fixes', 'accessus' ), Capabilities::MANAGE_FIXES, self::PAGE, array( $this, 'render' ) );
		$this->hook = is_string( $hook ) ? $hook : '';
	}

	/**
	 * Config for the screen: the REST root and nonce.
	 *
	 * @return array{restUrl: string, nonce: string}
	 */
	public static function config(): array {
		return array(
			'restUrl' => esc_url_raw( rest_url( 'accessus/v1/' ) ),
			'nonce'   => wp_create_nonce( 'wp_rest' ),
		);
	}

	/**
	 * Load the bundle and its config on this page only.
	 *
	 * @param string $hook_suffix Current admin page.
	 * @return void
	 */
	public function enqueue( $hook_suffix ): void {
		if ( '' === $this->hook || $hook_suffix !== $this->hook || ! $this->assets->enqueue( 'fixes' ) ) {
			return;
		}
		wp_add_inline_script(
			Assets::handle( 'fixes' ),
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
		if ( ! Capabilities::can( Capabilities::MANAGE_FIXES ) ) {
			wp_die( esc_html__( 'Sorry, you are not allowed to change accessibility fixes.', 'accessus' ), 403 );
		}
		?>
		<div class="wrap" id="accessus-fixes-screen">
			<?php Navigation::title( __( 'Accessibility fixes', 'accessus' ) ); ?>
			<noscript>
				<div class="notice notice-error inline"><p><?php esc_html_e( 'The fixes screen needs JavaScript.', 'accessus' ); ?></p></div>
			</noscript>
			<p><?php esc_html_e( 'Fixes change what your site outputs for common theme problems. They work through WordPress’s own hooks, and each stays off until you turn it on. They don’t replace fixing the source, and they can’t make a site conform on their own.', 'accessus' ); ?></p>
			<div id="accessus-fixes-app"></div>
			<?php ProMention::render_fixes(); ?>
		</div>
		<?php
	}
}
