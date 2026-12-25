<?php
/**
 * "Issues" screen.
 *
 * @package Accessus
 */

namespace Accessus\Admin;

use Accessus\Assets;
use Accessus\Capabilities;
use Accessus\Contracts\Registrable;
use Accessus\Rules\RuleRegistry;

/**
 * Accessus > Issues (M1-18): the alpha issues list for dogfooding, a
 * table of page issues and template-level groups with filters, sorting and
 * pages, over GET /issue-list. The screen is built by src/js/issues/screen.ts in #accessus-issues-app.
 */
final class IssuesScreen implements Registrable {

	/** Menu slug. */
	public const PAGE = 'accessus-issues';

	/** Window global holding the config. */
	public const CONFIG_GLOBAL = 'accessusIssues';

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
		// After the dashboard adds the Accessibility menu.
		add_action( 'admin_menu', array( $this, 'add_page' ), 20 );
		add_action( 'admin_enqueue_scripts', array( $this, 'enqueue' ) );
	}

	/**
	 * Add the page under Accessibility.
	 *
	 * @return void
	 */
	public function add_page(): void {
		$hook       = add_submenu_page( DashboardScreen::PAGE, __( 'Issues', 'accessus' ), __( 'Issues', 'accessus' ), Capabilities::VIEW_REPORTS, self::PAGE, array( $this, 'render' ) );
		$this->hook = is_string( $hook ) ? $hook : '';
	}

	/**
	 * Config for the screen: the REST root and nonce, and the choices of the
	 * post type and WCAG filters.
	 *
	 * @return array{restUrl: string, nonce: string, postTypes: array<int, array{name: string, label: string}>, fixesUrl: string, wcag: string[]}
	 */
	public static function config(): array {
		$types = array();
		foreach ( get_post_types( array( 'public' => true ), 'objects' ) as $name => $type ) {
			if ( 'attachment' !== $name ) {
				$types[] = array(
					'name'  => (string) $name,
					'label' => (string) $type->labels->singular_name,
				);
			}
		}
		return array(
			'restUrl'   => esc_url_raw( rest_url( 'accessus/v1/' ) ),
			'nonce'     => wp_create_nonce( 'wp_rest' ),
			'postTypes' => $types,
			'fixesUrl'  => Capabilities::can( Capabilities::MANAGE_FIXES ) ? esc_url_raw( admin_url( 'admin.php?page=' . FixesScreen::PAGE ) ) : '',
			'wcag'      => RuleRegistry::wcag_criteria(),
		);
	}

	/**
	 * Load the bundle and its config on this page only.
	 *
	 * @param string $hook_suffix Current admin page.
	 * @return void
	 */
	public function enqueue( $hook_suffix ): void {
		if ( '' === $this->hook || $hook_suffix !== $this->hook || ! $this->assets->enqueue( 'issues' ) ) {
			return;
		}
		wp_add_inline_script(
			Assets::handle( 'issues' ),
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
		<div class="wrap" id="accessus-issues-screen">
			<?php Navigation::title( __( 'Issues', 'accessus' ) ); ?>
			<noscript>
				<div class="notice notice-error inline"><p><?php esc_html_e( 'The issues list needs JavaScript.', 'accessus' ); ?></p></div>
			</noscript>
			<p><?php esc_html_e( 'Problems found by scans. An issue in the header, footer, menus or sidebars, or on three or more pages, is listed once with the number of pages it is on.', 'accessus' ); ?></p>
			<div id="accessus-issues-app"></div>
			<?php ProMention::render_downloads(); ?>
		</div>
		<?php
	}
}
