<?php
/**
 * "Dashboard" screen and the Accessus menu.
 *
 * @package Accessus
 */

namespace Accessus\Admin;

use Accessus\Assets;
use Accessus\Capabilities;
use Accessus\Contracts\Registrable;
use Accessus\History\SnapshotJob;
use Accessus\Statement\Languages;

/**
 * Accessus > Dashboard (M2-14), the first page of the Accessibility menu
 * (OQ-D1: Dashboard, Issues, Scan site; Fixes and Settings come with M2-18
 * and M2-21). The screen is built by src/js/dashboard/screen.ts in
 * #accessus-dashboard-app, over GET /dashboard.
 */
final class DashboardScreen implements Registrable {

	/** Menu slug of the Accessus menu, and of this page. */
	public const PAGE = 'accessus-dashboard';

	/** Window global holding the config. */
	public const CONFIG_GLOBAL = 'accessusDashboard';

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
		// Before the other screens add their pages to the menu.
		add_action( 'admin_menu', array( $this, 'add_page' ), 9 );
		add_action( 'admin_enqueue_scripts', array( $this, 'enqueue' ) );
		add_action( 'admin_head', array( $this, 'menu_style' ) );
	}

	/**
	 * The menu's name: the plugin's (a name, not translated), so it's easy to
	 * find once installed.
	 *
	 * @return string
	 */
	public static function menu_title(): string {
		/**
		 * Filters the name of the plugin's menu. Accessus Pro's white label
		 * gives "Accessibility".
		 *
		 * @since 1.10
		 * @param string $title Default "Accessus".
		 */
		$title = (string) apply_filters( 'accessus_menu_title', 'Accessus' );
		return '' === trim( $title ) ? 'Accessus' : $title;
	}

	/**
	 * Whether the menu item stands out in the plugin's red.
	 *
	 * @return bool
	 */
	public static function menu_highlighted(): bool {
		/**
		 * Filters whether the plugin's menu item is drawn in its red on every
		 * admin screen. Accessus Pro's white label turns it off.
		 *
		 * @since 1.10
		 * @param bool $highlight Default true.
		 */
		return (bool) apply_filters( 'accessus_menu_highlight', true );
	}

	/**
	 * Add the Accessus menu with this page first.
	 *
	 * @return void
	 */
	public function add_page(): void {
		$this->hook = add_menu_page(
			__( 'Accessibility dashboard', 'accessus' ),
			self::menu_title(),
			Capabilities::VIEW_REPORTS,
			self::PAGE,
			array( $this, 'render' ),
			Logo::menu_icon()
		);
		add_submenu_page( self::PAGE, __( 'Accessibility dashboard', 'accessus' ), __( 'Dashboard', 'accessus' ), Capabilities::VIEW_REPORTS, self::PAGE, array( $this, 'render' ) );
	}

	/**
	 * The menu item's look on every admin screen: white on the plugin's red
	 * (5.6:1), darker on hover and focus, so it stands out in WordPress's menu.
	 * The icon is turned white too (WordPress paints it the scheme's grey).
	 *
	 * @return string
	 */
	public static function menu_css(): string {
		$item = '#adminmenu #toplevel_page_' . self::PAGE . ' > a.menu-top';
		return $item . '{background:#ca1919;color:#fff}'
			. $item . ':hover,' . $item . ':focus{background:#a31414;color:#fff}'
			. $item . ' .wp-menu-image{filter:brightness(0) invert(1);opacity:1}'
			. $item . ' .wp-menu-name{color:#fff;font-weight:600}';
	}

	/**
	 * On admin_head: the menu item's look, for those who see the menu.
	 *
	 * @return void
	 */
	public function menu_style(): void {
		if ( ! Capabilities::can( Capabilities::VIEW_REPORTS ) || ! self::menu_highlighted() ) {
			return;
		}
		echo '<style id="accessus-menu">' . self::menu_css() . '</style>' . "\n"; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Fixed CSS built from constants.
	}

	/**
	 * Config for the screen: the REST root and nonce, links to the other
	 * screens, and whether the user may start scans.
	 *
	 * @return array{restUrl: string, nonce: string, issuesUrl: string, scanUrl: string, canScan: bool}
	 */
	public static function config(): array {
		return array(
			'restUrl'   => esc_url_raw( rest_url( 'accessus/v1/' ) ),
			'nonce'     => wp_create_nonce( 'wp_rest' ),
			'issuesUrl' => esc_url_raw( admin_url( 'admin.php?page=' . IssuesScreen::PAGE ) ),
			'scanUrl'   => esc_url_raw( admin_url( 'admin.php?page=' . ScanScreen::PAGE ) ),
			'canScan'   => Capabilities::can( Capabilities::RUN_SCANS ),
		);
	}

	/**
	 * Load the bundle and its config on this page only.
	 *
	 * @param string $hook_suffix Current admin page.
	 * @return void
	 */
	public function enqueue( $hook_suffix ): void {
		if ( '' === $this->hook || $hook_suffix !== $this->hook || ! $this->assets->enqueue( 'dashboard' ) ) {
			return;
		}
		wp_add_inline_script(
			Assets::handle( 'dashboard' ),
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
		if ( ! Capabilities::can( Capabilities::VIEW_REPORTS ) ) {
			wp_die( esc_html__( 'Sorry, you are not allowed to view accessibility reports.', 'accessus' ), 403 );
		}
		?>
		<div class="wrap" id="accessus-dashboard-screen">
			<?php Navigation::title( __( 'Accessibility dashboard', 'accessus' ) ); ?>
			<?php
			/**
			 * Notices at the top of the dashboard, for add-ons (Accessus Pro:
			 * statements that may be out of date).
			 */
			do_action( 'accessus_dashboard_notices' );
			?>
			<noscript>
				<div class="notice notice-error inline"><p><?php esc_html_e( 'The dashboard needs JavaScript.', 'accessus' ); ?></p></div>
			</noscript>
			<div id="accessus-dashboard-app"></div>
			<?php ProMention::render_history(); ?>
			<?php ProMention::render_monitoring(); ?>
		</div>
		<?php
	}
}
