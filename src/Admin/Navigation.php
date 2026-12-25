<?php
/**
 * The plugin's navigation: its sections, their tabs, the top bar and the
 * Accessibility menu.
 *
 * @package Accessus
 */

namespace Accessus\Admin;

use Accessus\Capabilities;
use Accessus\Contracts\Registrable;

/**
 * Every screen of the plugin belongs to one of eight sections: Overview,
 * Issues, Scan, Fixes, EAA Center, Feedback, Settings and Help. A section
 * holds one or more tabs, each an admin page of its own, so every screen
 * keeps its address.
 *
 * - **The top bar.** On the plugin's screens (Design::screen()), a floating
 *   bar after theDeveloper.pt's: the plugin's name, the sections, and a
 *   button for the notices of WordPress and other plugins, which are folded
 *   away there (src/js/ui/notices.ts) so the screen shows only the plugin.
 * - **The tabs.** A screen's title (self::title()) is followed by its
 *   section's tabs when it has more than one.
 * - **The Accessibility menu** lists the same sections, each linking to its
 *   first tab the user may open. The other tabs stay registered pages (so
 *   WordPress lets them open) but are taken out of the menu just before it's
 *   drawn, on admin_head, after WordPress has checked access.
 * - **Add-ons** add tabs to a section with `accessus_admin_tabs`
 *   (docs/dev/extending.md); Accessus Pro adds Monitoring and Reports to
 *   Overview, Roles and its licence to Settings.
 */
final class Navigation implements Registrable {

	/** Id of the box the folded notices go into. */
	public const NOTICES_ID = 'accessus-notices';

	/**
	 * Hook the menu, its highlight and the bar.
	 *
	 * @return void
	 */
	public function register(): void {
		add_action( 'admin_head', array( $this, 'regroup' ) );
		add_filter( 'submenu_file', array( $this, 'submenu_file' ), 10, 2 );
		add_action( 'in_admin_header', array( $this, 'render_bar' ) );
	}

	/**
	 * The sections, in order.
	 *
	 * @return array<string, string> Key => label.
	 */
	public static function sections(): array {
		return array(
			'overview' => __( 'Overview', 'accessus' ),
			'issues'   => __( 'Issues', 'accessus' ),
			'scan'     => __( 'Scan', 'accessus' ),
			'fixes'    => __( 'Fixes', 'accessus' ),
			'eaa'      => __( 'EAA Center', 'accessus' ),
			'feedback' => __( 'Feedback', 'accessus' ),
			'settings' => __( 'Settings', 'accessus' ),
			'help'     => __( 'Help', 'accessus' ),
		);
	}

	/**
	 * Every tab, the plugin's and those add-ons add, each section's in order.
	 *
	 * @return list<array{section: string, page: string, label: string, capability: string}>
	 */
	public static function tabs(): array {
		$own   = array(
			array( 'overview', DashboardScreen::PAGE, __( 'Summary', 'accessus' ), Capabilities::VIEW_REPORTS ),
			array( 'issues', IssuesScreen::PAGE, __( 'Issues', 'accessus' ), Capabilities::VIEW_REPORTS ),
			array( 'scan', ScanScreen::PAGE, __( 'Accessibility', 'accessus' ), Capabilities::RUN_SCANS ),
			array( 'scan', SpeedScreen::PAGE, __( 'Page speed', 'accessus' ), Capabilities::RUN_SCANS ),
			array( 'fixes', FixesScreen::PAGE, __( 'Fixes', 'accessus' ), Capabilities::MANAGE_FIXES ),
			array( 'eaa', EaaScreen::PAGE, __( 'EAA Center', 'accessus' ), Capabilities::MANAGE_STATEMENT ),
			array( 'feedback', FeedbackScreen::PAGE, __( 'Feedback', 'accessus' ), Capabilities::MANAGE_FEEDBACK ),
			array( 'settings', SettingsScreen::PAGE, __( 'General', 'accessus' ), Capabilities::MANAGE_SETTINGS ),
			array( 'help', SupportScreen::PAGE, __( 'Report a problem', 'accessus' ), Capabilities::MANAGE_SETTINGS ),
			array( 'help', SupportScreen::SENT_PAGE, __( 'Sent reports', 'accessus' ), Capabilities::MANAGE_SETTINGS ),
			array( 'help', AboutScreen::PAGE, __( 'About', 'accessus' ), Capabilities::VIEW_REPORTS ),
			array( 'help', DogfoodScreen::PAGE, __( 'Dogfooding', 'accessus' ), Capabilities::VIEW_REPORTS ),
		);
		$tabs  = array();
		$pages = array();
		foreach ( $own as $tab ) {
			$tabs[]           = array(
				'section'    => $tab[0],
				'page'       => $tab[1],
				'label'      => $tab[2],
				'capability' => $tab[3],
			);
			$pages[ $tab[1] ] = true;
		}

		/**
		 * Tabs add-ons add to the plugin's sections (docs/dev/extending.md).
		 * Each is an array: `section` (overview, issues, scan, fixes, eaa,
		 * feedback, settings or help), `page` (the admin page's slug, added
		 * under the Accessibility menu), `label`, and `capability` (who sees
		 * the tab; a plugin capability or any WordPress one). A tab goes after
		 * the section's own.
		 *
		 * @param mixed $tabs Tabs, as a list of arrays.
		 */
		$added = apply_filters( 'accessus_admin_tabs', array() );
		foreach ( is_array( $added ) ? $added : array() as $tab ) {
			if ( ! is_array( $tab ) ) {
				continue;
			}
			$section    = $tab['section'] ?? '';
			$page       = $tab['page'] ?? '';
			$label      = $tab['label'] ?? '';
			$capability = $tab['capability'] ?? Capabilities::VIEW_REPORTS;
			if ( ! is_string( $section ) || ! isset( self::sections()[ $section ] ) || ! is_string( $page ) || ! preg_match( '/^[a-z0-9_-]+$/', $page ) || isset( $pages[ $page ] ) || ! is_string( $label ) || '' === $label || ! is_string( $capability ) || '' === $capability ) {
				continue;
			}
			$tabs[]         = array(
				'section'    => $section,
				'page'       => $page,
				'label'      => $label,
				'capability' => $capability,
			);
			$pages[ $page ] = true;
		}

		// Each section's tabs together, in the sections' order, each keeping its own order.
		$order = array_flip( array_keys( self::sections() ) );
		$keyed = array();
		foreach ( $tabs as $i => $tab ) {
			$keyed[] = array( $order[ $tab['section'] ], $i, $tab );
		}
		sort( $keyed );
		return array_column( $keyed, 2 );
	}

	/**
	 * Whether the current user may see a tab, and its page exists.
	 *
	 * @param array{section: string, page: string, label: string, capability: string} $tab Tab.
	 * @return bool
	 */
	public static function visible( array $tab ): bool {
		if ( ! self::registered( $tab['page'] ) ) {
			return false;
		}
		return in_array( $tab['capability'], Capabilities::all(), true )
			? Capabilities::can( $tab['capability'] )
			: current_user_can( $tab['capability'] );
	}

	/**
	 * Whether an admin page was added under the Accessibility menu.
	 *
	 * @param string $page Page slug.
	 * @return bool
	 */
	private static function registered( string $page ): bool {
		global $_registered_pages;
		return is_array( $_registered_pages ) && isset( $_registered_pages[ get_plugin_page_hookname( $page, DashboardScreen::PAGE ) ] );
	}

	/**
	 * A section's tabs the current user may open.
	 *
	 * @param string $section Section key.
	 * @return list<array{section: string, page: string, label: string, capability: string}>
	 */
	public static function section_tabs( string $section ): array {
		$tabs = array();
		foreach ( self::tabs() as $tab ) {
			if ( $section === $tab['section'] && self::visible( $tab ) ) {
				$tabs[] = $tab;
			}
		}
		return $tabs;
	}

	/**
	 * The section a page belongs to.
	 *
	 * @param string $page Page slug.
	 * @return string Section key, or '' for a page in none.
	 */
	public static function section_of( string $page ): string {
		foreach ( self::tabs() as $tab ) {
			if ( $page === $tab['page'] ) {
				return $tab['section'];
			}
		}
		return '';
	}

	/**
	 * The page being shown.
	 *
	 * @return string Page slug, or ''.
	 */
	private static function current_page(): string {
		// Only which page is shown: no state changes, so no nonce.
		return isset( $_GET['page'] ) ? sanitize_key( wp_unslash( (string) $_GET['page'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
	}

	/**
	 * An admin page's address.
	 *
	 * @param string $page Page slug.
	 * @return string
	 */
	private static function url( string $page ): string {
		return add_query_arg( 'page', $page, admin_url( 'admin.php' ) );
	}

	/**
	 * The Accessibility menu: one item per section, linking to its first tab
	 * the user may open. Items of pages in no section (an add-on's) stay,
	 * after the sections.
	 *
	 * @return void
	 */
	public function regroup(): void {
		global $submenu;
		if ( ! is_array( $submenu ) || empty( $submenu[ DashboardScreen::PAGE ] ) || ! is_array( $submenu[ DashboardScreen::PAGE ] ) ) {
			return;
		}
		$items = array();
		foreach ( $submenu[ DashboardScreen::PAGE ] as $item ) {
			if ( is_array( $item ) && isset( $item[2] ) ) {
				$items[ (string) $item[2] ] = $item;
			}
		}
		$grouped = array();
		$known   = array();
		foreach ( self::tabs() as $tab ) {
			$known[ $tab['page'] ] = true;
		}
		foreach ( self::sections() as $section => $label ) {
			$tabs = self::section_tabs( $section );
			if ( ! $tabs || ! isset( $items[ $tabs[0]['page'] ] ) ) {
				continue;
			}
			$item = $items[ $tabs[0]['page'] ];
			// A count after the label (Feedback's new requests) stays.
			$item[0]   = esc_html( $label ) . self::badge( (string) $item[0] );
			$grouped[] = $item;
		}
		foreach ( $items as $page => $item ) {
			if ( ! isset( $known[ $page ] ) ) {
				$grouped[] = $item;
			}
		}
		$submenu[ DashboardScreen::PAGE ] = $grouped; // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited -- Regrouping the plugin's own menu.
	}

	/**
	 * The count bubble at the end of a menu label, if any.
	 *
	 * @param string $label Menu label (HTML).
	 * @return string The bubble's HTML, with a space before it, or ''.
	 */
	private static function badge( string $label ): string {
		return preg_match( '/\s*(<span class="awaiting-mod.*)$/s', $label, $match ) ? ' ' . $match[1] : '';
	}

	/**
	 * Highlight the section's item in the menu on any of its tabs.
	 *
	 * @param string|null $submenu_file The menu item WordPress highlights.
	 * @param string      $parent_file  The menu it's in.
	 * @return string|null
	 */
	public function submenu_file( $submenu_file, $parent_file = '' ) {
		if ( DashboardScreen::PAGE !== $parent_file ) {
			return $submenu_file;
		}
		$section = self::section_of( self::current_page() );
		$tabs    = '' === $section ? array() : self::section_tabs( $section );
		return $tabs ? $tabs[0]['page'] : $submenu_file;
	}

	/**
	 * The top bar, and the box the notices are folded into, on the plugin's
	 * screens.
	 *
	 * @return void
	 */
	public function render_bar(): void {
		if ( '' === Design::screen() ) {
			return;
		}
		$current = self::section_of( self::current_page() );
		$links   = array();
		foreach ( self::sections() as $section => $label ) {
			$tabs = self::section_tabs( $section );
			if ( $tabs ) {
				$links[ $section ] = array( $label, self::url( $tabs[0]['page'] ) );
			}
		}
		$help = $links['help'] ?? null;
		unset( $links['help'] );
		?>
		<nav class="accessus-bar" aria-label="<?php esc_attr_e( 'Accessus', 'accessus' ); ?>">
			<button type="button" class="accessus-bar__toggle" aria-expanded="false" aria-controls="accessus-bar-links" hidden>
				<span class="accessus-bar__toggle-icon" aria-hidden="true"></span>
				<?php esc_html_e( 'Menu', 'accessus' ); ?>
			</button>
			<div class="accessus-bar__menu" id="accessus-bar-links">
				<ul class="accessus-bar__links">
					<?php foreach ( $links as $section => $link ) : ?>
						<li><a href="<?php echo esc_url( $link[1] ); ?>"<?php echo $section === $current ? ' aria-current="page"' : ''; ?>><?php echo esc_html( $link[0] ); ?></a></li>
					<?php endforeach; ?>
				</ul>
				<?php if ( null !== $help ) : ?>
					<a class="accessus-bar__help" href="<?php echo esc_url( $help[1] ); ?>"<?php echo 'help' === $current ? ' aria-current="page"' : ''; ?>><?php echo esc_html( $help[0] ); ?></a>
				<?php endif; ?>
			</div>
			<button type="button" class="accessus-bar__notices" aria-expanded="false" aria-controls="<?php echo esc_attr( self::NOTICES_ID ); ?>" title="<?php esc_attr_e( 'Notices from WordPress and other plugins', 'accessus' ); ?>" hidden>
				<svg viewBox="0 0 24 24" width="18" height="18" aria-hidden="true" focusable="false"><path fill="currentColor" d="M12 22a2.5 2.5 0 0 0 2.45-2h-4.9A2.5 2.5 0 0 0 12 22Zm7-6V11a7 7 0 0 0-5.5-6.84V3.5a1.5 1.5 0 0 0-3 0v.66A7 7 0 0 0 5 11v5l-2 2v1h18v-1l-2-2Z"/></svg>
				<span class="accessus-bar__notices-label"><?php esc_html_e( 'Notices', 'accessus' ); ?></span>
				<span class="screen-reader-text"><?php esc_html_e( 'from WordPress and other plugins:', 'accessus' ); ?></span>
				<span class="accessus-bar__count">0</span>
			</button>
			<?php echo Theme::toggle(); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped where it's built. ?>
		</nav>
		<div class="accessus-notices" id="<?php echo esc_attr( self::NOTICES_ID ); ?>" role="region" aria-label="<?php esc_attr_e( 'Notices from WordPress and other plugins', 'accessus' ); ?>" hidden>
			<p class="accessus-notices__intro"><?php esc_html_e( 'These notices come from WordPress and your other plugins, not from Accessus.', 'accessus' ); ?></p>
			<hr class="wp-header-end">
		</div>
		<?php
	}

	/**
	 * A screen's title, then its section's tabs when there's more than one.
	 *
	 * @param string $title The screen's title (plain text).
	 * @return void
	 */
	public static function title( string $title ): void {
		$page    = self::current_page();
		$section = self::section_of( $page );
		$tabs    = '' === $section ? array() : self::section_tabs( $section );
		if ( count( $tabs ) < 2 ) {
			echo '<h1>' . esc_html( $title ) . '</h1>';
			return;
		}
		echo '<h1 class="accessus-title--tabs">' . esc_html( $title ) . '</h1>';
		printf( '<nav class="accessus-tabs" aria-label="%s"><ul>', esc_attr( self::sections()[ $section ] ) );
		foreach ( $tabs as $tab ) {
			printf(
				'<li><a href="%1$s"%2$s>%3$s</a></li>',
				esc_url( self::url( $tab['page'] ) ),
				$page === $tab['page'] ? ' aria-current="page"' : '',
				esc_html( $tab['label'] )
			);
		}
		echo '</ul></nav>';
	}
}
