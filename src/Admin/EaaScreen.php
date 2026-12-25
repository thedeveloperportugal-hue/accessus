<?php
/**
 * "EAA Center" screen.
 *
 * @package Accessus
 */

namespace Accessus\Admin;

use Accessus\Assets;
use Accessus\Capabilities;
use Accessus\Contracts\Registrable;
use Accessus\Statement\Languages;

/**
 * Accessus > EAA Center (R10): the scoping wizard (M3-02), and the
 * statement editor to come (M3-05). The screen is built by
 * src/js/eaa/screen.ts in #accessus-eaa-app, over REST.
 */
final class EaaScreen implements Registrable {

	/** Menu slug. */
	public const PAGE = 'accessus-eaa';

	/** Window global holding the config. */
	public const CONFIG_GLOBAL = 'accessusEaa';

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
		// After Fixes, and before Feedback.
		add_action( 'admin_menu', array( $this, 'add_page' ), 27 );
		add_action( 'admin_enqueue_scripts', array( $this, 'enqueue' ) );
	}

	/**
	 * Add the page under Accessibility.
	 *
	 * @return void
	 */
	public function add_page(): void {
		$hook       = add_submenu_page( DashboardScreen::PAGE, __( 'EAA Center', 'accessus' ), __( 'EAA Center', 'accessus' ), Capabilities::MANAGE_STATEMENT, self::PAGE, array( $this, 'render' ) );
		$this->hook = is_string( $hook ) ? $hook : '';
	}

	/**
	 * The screen's URL, opening the statement in a language.
	 *
	 * @param string $lang Language, or '' for the default.
	 * @return string
	 */
	public static function url( string $lang = '' ): string {
		$url = admin_url( 'admin.php?page=' . self::PAGE );
		return '' === $lang ? $url : add_query_arg( 'lang', $lang, $url );
	}

	/**
	 * Config for the screen: the REST root and nonce, and the statement's
	 * language: the site's (Languages::site()), or one from the URL, as
	 * Accessus Pro's links to its other languages give it.
	 *
	 * @return array{restUrl: string, nonce: string, lang: string}
	 */
	public static function config(): array {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Only picks which language to show.
		$lang = isset( $_GET['lang'] ) ? sanitize_key( wp_unslash( $_GET['lang'] ) ) : '';
		return array(
			'restUrl' => esc_url_raw( rest_url( 'accessus/v1/' ) ),
			'nonce'   => wp_create_nonce( 'wp_rest' ),
			'lang'    => in_array( $lang, Languages::CODES, true ) ? $lang : Languages::site(),
		);
	}

	/**
	 * Load the bundle and its config on this page only.
	 *
	 * @param string $hook_suffix Current admin page.
	 * @return void
	 */
	public function enqueue( $hook_suffix ): void {
		if ( '' === $this->hook || $hook_suffix !== $this->hook || ! $this->assets->enqueue( 'eaa' ) ) {
			return;
		}
		wp_add_inline_script(
			Assets::handle( 'eaa' ),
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
		if ( ! Capabilities::can( Capabilities::MANAGE_STATEMENT ) ) {
			wp_die( esc_html__( 'Sorry, you are not allowed to manage the accessibility statement.', 'accessus' ), 403 );
		}
		?>
		<div class="wrap" id="accessus-eaa-screen">
			<?php Navigation::title( __( 'EAA Center', 'accessus' ) ); ?>
			<noscript>
				<div class="notice notice-error inline"><p><?php esc_html_e( 'The EAA Center needs JavaScript.', 'accessus' ); ?></p></div>
			</noscript>
			<?php ProMention::render_statement(); ?>
			<div id="accessus-eaa-app"></div>
		</div>
		<?php
	}
}
