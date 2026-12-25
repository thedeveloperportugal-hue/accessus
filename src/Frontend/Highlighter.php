<?php
/**
 * Front-end issue highlighter.
 *
 * @package Accessus
 */

namespace Accessus\Frontend;

use Accessus\Admin\Logo;
use Accessus\Admin\ProMention;
use Accessus\Assets;
use Accessus\Capabilities;
use Accessus\Contracts\Registrable;
use Accessus\Support\DevTools;

/**
 * The front-end highlighter (M1-19): a panel that steps through the stored
 * issues of the page being viewed, outlining each element. Built by
 * src/js/highlighter/.
 *
 * - Only for logged-in users with accessus_view_reports, on the front end. Other
 *   visitors get no highlighter bytes at all, and scan requests render as a
 *   logged-out visitor (Scan\ScanMode), so scans never see it.
 * - Opened from the toolbar ("Accessibility issues"), or straight to one
 *   issue with ?a11y_highlight=<issue ID> (the editor's "View on page").
 * - Under "How to fix", add-ons can offer a fix (`accessus.highlighter.fixes`);
 *   for the rules Accessus Pro fixes, a note on Pro when it isn't active.
 * - The accessus_highlighter_enabled filter turns it off.
 */
final class Highlighter implements Registrable {

	/** Query parameter with the issue to open on. */
	public const PARAM = 'a11y_highlight';

	/** Value of PARAM that opens the panel on the first issue. */
	public const OPEN = 'open';

	/** Window global holding the config. */
	public const CONFIG_GLOBAL = 'accessusHighlighter';

	/** Toolbar node ID; the bundle uses it as the panel's trigger. */
	public const NODE = 'accessus-highlighter';

	/**
	 * Asset loader.
	 *
	 * @var Assets
	 */
	private $assets;

	/**
	 * Constructor.
	 *
	 * @param Assets $assets Asset loader.
	 */
	public function __construct( Assets $assets ) {
		$this->assets = $assets;
	}

	/**
	 * Hook the assets and the toolbar item.
	 *
	 * @return void
	 */
	public function register(): void {
		add_action( 'wp_enqueue_scripts', array( $this, 'enqueue' ) );
		add_action( 'admin_bar_menu', array( $this, 'toolbar' ), 100 );
	}

	/**
	 * Whether the current request gets the highlighter.
	 *
	 * @return bool
	 */
	public static function enabled(): bool {
		if ( is_admin() || ! is_user_logged_in() || ! Capabilities::can( Capabilities::VIEW_REPORTS ) ) {
			return false;
		}
		/**
		 * Filters whether report viewers get the front-end highlighter.
		 *
		 * @param bool $enabled Default true.
		 */
		return (bool) apply_filters( 'accessus_highlighter_enabled', true );
	}

	/**
	 * The issue to open on, from ?a11y_highlight; 0 for none.
	 *
	 * @return int
	 */
	public static function requested_issue(): int {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only: which issue to show; the REST API checks access.
		return isset( $_GET[ self::PARAM ] ) ? absint( wp_unslash( $_GET[ self::PARAM ] ) ) : 0;
	}

	/**
	 * Config for the bundle: the REST root and nonce, this page's URL (without
	 * a11y_highlight), the issue to open on, and whether false positives can be
	 * reported (developer tools, M1-21).
	 *
	 * @return array{restUrl: string, nonce: string, pageUrl: string, issue: int, open: bool, trigger: string, reportFalsePositives: bool, proFix: array{url: string, hide: array{action: string, fields: array<string, string>}}|null}
	 */
	public static function config(): array {
		$path = isset( $_SERVER['REQUEST_URI'] ) ? (string) wp_unslash( $_SERVER['REQUEST_URI'] ) : '/'; // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Rebuilt into a URL and escaped below.
		return array(
			'restUrl'              => esc_url_raw( rest_url( 'accessus/v1/' ) ),
			'nonce'                => wp_create_nonce( 'wp_rest' ),
			'pageUrl'              => esc_url_raw( remove_query_arg( self::PARAM, home_url( $path ) ) ),
			'issue'                => self::requested_issue(),
			// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only: whether to open the panel.
			'open'                 => isset( $_GET[ self::PARAM ] ),
			'trigger'              => 'wp-admin-bar-' . self::NODE,
			// Dogfooding (M1-21): the "Report a false positive" button.
			'reportFalsePositives' => DevTools::enabled(),
			'proFix'               => self::pro_fix_note(),
		);
	}

	/**
	 * The note under "How to fix" on fixing from the panel with Accessus Pro:
	 * Pro's website, and the fields of its Hide button (Admin\ProMention). Null
	 * when the user doesn't see it: Pro is active, or the previews are hidden.
	 *
	 * @return array{url: string, hide: array{action: string, fields: array<string, string>}}|null
	 */
	public static function pro_fix_note(): ?array {
		if ( ! ProMention::shows( 'page-fix' ) ) {
			return null;
		}
		return array(
			'url'  => esc_url_raw( ProMention::url( 'page-fix' ) ),
			'hide' => array(
				'action' => esc_url_raw( admin_url( 'admin-post.php' ) ),
				'fields' => array(
					'action'   => ProMention::DISMISS,
					'mention'  => 'page-fix',
					'_wpnonce' => wp_create_nonce( ProMention::DISMISS ),
				),
			),
		);
	}

	/**
	 * Load the bundle and its config for report viewers.
	 *
	 * @return void
	 */
	public function enqueue(): void {
		if ( ! self::enabled() || ! $this->assets->enqueue( 'highlighter' ) ) {
			return;
		}
		wp_add_inline_script(
			Assets::handle( 'highlighter' ),
			'window.' . self::CONFIG_GLOBAL . ' = ' . wp_json_encode( self::config(), JSON_HEX_TAG | JSON_HEX_AMP | JSON_UNESCAPED_SLASHES ) . ';',
			'before'
		);
	}

	/**
	 * The toolbar item that opens the panel: the mark and its name, white on
	 * the plugin's red so it's easy to spot, and room for the number of open
	 * issues on the page, which the bundle fills in.
	 *
	 * @param \WP_Admin_Bar $bar Toolbar.
	 * @return void
	 */
	public function toolbar( $bar ): void {
		if ( ! self::enabled() ) {
			return;
		}
		$bar->add_node(
			array(
				'id'    => self::NODE,
				'title' => Logo::mark_svg( 'accessus-ab__mark', 18 )
					. '<span class="ab-label accessus-ab__label">' . esc_html__( 'Accessibility issues', 'accessus' ) . '</span>'
					. '<span class="accessus-ab__count" hidden></span>',
				'href'  => '#accessus-highlighter',
				'meta'  => array( 'class' => 'accessus-ab' ),
			)
		);
	}
}
