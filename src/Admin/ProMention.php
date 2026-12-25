<?php
/**
 * Where Accessus mentions Accessus Pro.
 *
 * @package Accessus
 */

namespace Accessus\Admin;

use Accessus\Capabilities;
use Accessus\Contracts\Registrable;
use Accessus\Inventory\Exclusions;
use Accessus\Inventory\Sources;
use Accessus\Settings\GeneralSettings;

/**
 * Where a site would need what Accessus Pro adds, Accessus shows it: a
 * preview of the Pro feature, blurred, over sample data, with what it does in
 * words, an "Unlock with Pro" link to Pro's website and a Hide button
 * (spec 06, PRO-31, previews since 2026-12-19):
 *
 * - `shop`: Scan, the whole site scanned; `speed`: Page speed, any page and
 *   its history;
 * - `history` and `monitoring`: the dashboard, the trend and the background
 *   checks; `downloads`: Issues, the list as a file;
 * - `fixes`: Fixes, the nine other fixes; `statement`: the EAA Center, the
 *   statement kept current in several languages;
 * - `inbox`: Feedback, the requests' workflow; `roles`: Settings, other
 *   roles and the white label.
 *
 * The previews are pictures with made-up data (ProPreviewSamples), hidden
 * from assistive technology and not focusable: nothing of Pro is in
 * Accessus, so nothing is locked (WordPress.org guideline 5). Only on the
 * plugin's own screens, never on the front end or as a notice across the
 * admin. Each can be hidden, per user, for good. The setting
 * (`pro_mentions`) and `accessus_show_pro_notice` hide them all. Accessus
 * Pro returns false there, so with it active there are none.
 */
final class ProMention implements Registrable {

	/** The mentions. */
	public const IDS = array( 'shop', 'statement', 'history', 'monitoring', 'downloads', 'fixes', 'roles', 'inbox', 'speed', 'page-fix' );

	/** User meta: the mentions a user dismissed. */
	public const DISMISSED = 'accessus_dismissed_mentions';

	/** The admin-post action and nonce. */
	public const DISMISS = 'accessus_dismiss_mention';

	/** Where the link goes. */
	public const URL = 'https://accessus.thedeveloper.pt/';

	/**
	 * Hook the dismiss form.
	 *
	 * @return void
	 */
	public function register(): void {
		add_action( 'admin_post_' . self::DISMISS, array( $this, 'dismiss' ) );
	}

	/**
	 * Whether the mentions are on at all.
	 *
	 * @return bool
	 */
	public static function enabled(): bool {
		/**
		 * Filters whether Accessus mentions Accessus Pro on its screens.
		 * Accessus Pro returns false.
		 *
		 * @param bool $show Whether to, by the setting in Accessus > Settings.
		 */
		return (bool) apply_filters( 'accessus_show_pro_notice', ( new GeneralSettings() )->get()['pro_mentions'] );
	}

	/**
	 * Whether the current user sees a mention.
	 *
	 * @param string $id One of IDS.
	 * @return bool
	 */
	public static function shows( string $id ): bool {
		if ( ! in_array( $id, self::IDS, true ) || ! self::enabled() ) {
			return false;
		}
		$dismissed = get_user_meta( get_current_user_id(), self::DISMISSED, true );
		return ! ( is_array( $dismissed ) && in_array( $id, $dismissed, true ) );
	}

	/**
	 * The link's address, with the mention it came from.
	 *
	 * @param string $id The mention.
	 * @return string
	 */
	public static function url( string $id ): string {
		return add_query_arg( 'from', rawurlencode( $id ), self::URL );
	}

	/**
	 * Print a preview, when the user sees it.
	 *
	 * @param string   $id    One of IDS.
	 * @param string   $title What Pro adds, as a heading.
	 * @param string   $text  What it does, as text.
	 * @param string[] $items A list after it, as text, folded.
	 * @return void
	 */
	public static function render( string $id, string $title, string $text, array $items = array() ): void {
		if ( ! self::shows( $id ) ) {
			return;
		}
		$heading = 'accessus-pro-mention-' . $id;
		?>
		<aside class="accessus-pro-mention accessus-pro-preview" aria-labelledby="<?php echo esc_attr( $heading ); ?>" data-mention="<?php echo esc_attr( $id ); ?>">
			<div class="accessus-pro-preview-sample" aria-hidden="true" inert>
				<?php echo ProPreviewSamples::html( $id ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped where it's built. ?>
			</div>
			<div class="accessus-pro-preview-card">
				<p class="accessus-pro-preview-badge"><?php esc_html_e( 'Accessus Pro', 'accessus' ); ?></p>
				<h2 id="<?php echo esc_attr( $heading ); ?>" class="accessus-pro-mention-title"><?php echo esc_html( $title ); ?></h2>
				<p><?php echo esc_html( $text ); ?></p>
				<?php if ( $items ) : ?>
					<details class="accessus-pro-preview-more">
						<summary><?php esc_html_e( 'What each one does', 'accessus' ); ?></summary>
						<ul class="ul-disc">
							<?php foreach ( $items as $item ) : ?>
								<li><?php echo esc_html( $item ); ?></li>
							<?php endforeach; ?>
						</ul>
					</details>
				<?php endif; ?>
				<p class="accessus-pro-preview-note"><?php esc_html_e( 'The picture behind shows sample data.', 'accessus' ); ?></p>
				<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" class="accessus-pro-mention-actions">
					<a class="button button-primary" href="<?php echo esc_url( self::url( $id ) ); ?>" target="_blank" rel="noopener" aria-describedby="<?php echo esc_attr( $heading ); ?>"><?php esc_html_e( 'Unlock with Pro', 'accessus' ); ?><span class="screen-reader-text"> <?php esc_html_e( '(opens in a new tab)', 'accessus' ); ?></span></a>
					<input type="hidden" name="action" value="<?php echo esc_attr( self::DISMISS ); ?>">
					<input type="hidden" name="mention" value="<?php echo esc_attr( $id ); ?>">
					<?php wp_nonce_field( self::DISMISS ); ?>
					<button type="submit" class="button-link" aria-describedby="<?php echo esc_attr( $heading ); ?>"><?php esc_html_e( 'Hide', 'accessus' ); ?></button>
				</form>
			</div>
		</aside>
		<?php
	}

	/**
	 * On admin-post: dismiss a mention for the current user, then go back.
	 *
	 * @return void
	 */
	public function dismiss(): void {
		check_admin_referer( self::DISMISS );
		$user = get_current_user_id();
		if ( $user < 1 ) {
			wp_die( esc_html__( 'Please log in.', 'accessus' ), 403 );
		}
		$id = isset( $_POST['mention'] ) ? sanitize_key( wp_unslash( $_POST['mention'] ) ) : '';
		if ( in_array( $id, self::IDS, true ) ) {
			$dismissed = get_user_meta( $user, self::DISMISSED, true );
			$dismissed = is_array( $dismissed ) ? $dismissed : array();
			update_user_meta( $user, self::DISMISSED, array_values( array_unique( array_merge( $dismissed, array( $id ) ) ) ) );
		}
		$back = wp_get_referer();
		wp_safe_redirect( $back ? $back : admin_url( 'admin.php?page=' . DashboardScreen::PAGE ) );
		exit;
	}

	/**
	 * What Accessus doesn't scan: published posts of other public kinds
	 * (products and other custom post types), and WooCommerce's shop pages.
	 *
	 * @return array{posts: int, shop: int}
	 */
	public static function unscanned(): array {
		$posts = 0;
		foreach ( array_diff( Sources::candidate_post_types(), Sources::scanned_post_types() ) as $type ) {
			$counts = wp_count_posts( (string) $type );
			$posts += (int) ( $counts->publish ?? 0 );
		}
		$shop = 0;
		if ( function_exists( 'wc_get_page_id' ) ) {
			foreach ( Exclusions::SHOP_PAGES as $page ) {
				$shop += (int) wc_get_page_id( $page ) > 0 ? 1 : 0;
			}
		}
		return array(
			'posts' => $posts,
			'shop'  => $shop,
		);
	}

	/**
	 * Scan: the whole site, naming what isn't scanned when there's any.
	 *
	 * @return void
	 */
	public static function render_shop(): void {
		if ( ! self::shows( 'shop' ) ) {
			return;
		}
		$counts = self::unscanned();
		self::render(
			'shop',
			__( 'Scan the whole site', 'accessus' ),
			$counts['posts'] < 1 && $counts['shop'] < 1
				? __( 'Accessus scans your posts and pages. Accessus Pro scans the whole site, with archives, categories, products and shop pages, and checks it in the background between scans.', 'accessus' )
				: self::shop_text( $counts )
		);
	}

	/**
	 * The Scan site mention's sentence: only what isn't scanned is named.
	 *
	 * @param array{posts: int, shop: int} $counts From unscanned(), with one at least above 0.
	 * @return string
	 */
	public static function shop_text( array $counts ): string {
		$posts = number_format_i18n( $counts['posts'] );
		$shop  = number_format_i18n( $counts['shop'] );
		if ( $counts['posts'] > 0 && $counts['shop'] > 0 ) {
			$missing = sprintf(
				/* translators: 1: number of products and other posts, 2: number of shop pages. */
				__( 'Not scanned: %1$s products and posts of other kinds, %2$s shop pages (the shop, cart, checkout and account pages), and the archives.', 'accessus' ),
				$posts,
				$shop
			);
		} elseif ( $counts['posts'] > 0 ) {
			$missing = sprintf(
				/* translators: %s: number of products and other posts. */
				_n( 'Not scanned: %s product or post of another kind, and the archives.', 'Not scanned: %s products and posts of other kinds, and the archives.', $counts['posts'], 'accessus' ),
				$posts
			);
		} else {
			$missing = sprintf(
				/* translators: %s: number of shop pages. */
				_n( 'Not scanned: %s shop page (the shop, cart, checkout or account page), and the archives.', 'Not scanned: %s shop pages (the shop, cart, checkout and account pages), and the archives.', $counts['shop'], 'accessus' ),
				$shop
			);
		}
		return __( 'Accessus scans your posts and pages.', 'accessus' ) . ' ' . $missing . ' ' . __( 'Accessus Pro scans the whole site, and checks it in the background between scans.', 'accessus' );
	}

	/**
	 * The EAA Center: the statement kept current, in several languages.
	 *
	 * @return void
	 */
	public static function render_statement(): void {
		self::render(
			'statement',
			__( 'Keep the statement current, in every language', 'accessus' ),
			__( 'Accessus Pro keeps your statement current: it warns you when new problems make it out of date, keeps each version with what changed, and writes it in several languages at once.', 'accessus' )
		);
	}

	/**
	 * The dashboard: the history.
	 *
	 * @return void
	 */
	public static function render_history(): void {
		self::render(
			'history',
			__( 'See the trend over time', 'accessus' ),
			__( 'The dashboard shows where your site stands today. Accessus Pro keeps the history, as evidence of the work done: the trend of open and critical issues, an email digest and WP-CLI commands.', 'accessus' )
		);
	}

	/**
	 * The dashboard: the background checks.
	 *
	 * @return void
	 */
	public static function render_monitoring(): void {
		self::render(
			'monitoring',
			__( 'Background checks between scans', 'accessus' ),
			__( 'Accessus Pro checks pages in the background when they change and as visitors see them, and tells you about possible new problems before your next scan.', 'accessus' )
		);
	}

	/**
	 * Issues: the list as a file.
	 *
	 * @return void
	 */
	public static function render_downloads(): void {
		self::render(
			'downloads',
			__( 'Download the issues list', 'accessus' ),
			__( 'Accessus Pro downloads the issues list as a CSV or JSON file, with the filters you chose, for a spreadsheet, a report or your developer.', 'accessus' )
		);
	}

	/**
	 * The Fixes screen: the nine other fixes.
	 *
	 * @return void
	 */
	public static function render_fixes(): void {
		self::render(
			'fixes',
			__( 'Nine more fixes', 'accessus' ),
			__( 'Accessus Pro adds nine more fixes, with a log of the pages they changed.', 'accessus' ),
			array(
				__( 'Tab order: positive tabindex values made 0, so the keyboard follows the reading order.', 'accessus' ),
				__( 'Form labels: names for search and comment fields the theme left unlabelled.', 'accessus' ),
				__( 'Underlined links, so links don’t rely on color alone.', 'accessus' ),
				__( 'Empty searches: the search page, saying nothing was found, instead of the home page.', 'accessus' ),
				__( '“Read more” links named after their post for screen readers.', 'accessus' ),
				__( 'Autoplaying media paused, with controls, and less motion for people who ask for it.', 'accessus' ),
				__( 'Document links that say their file type and size, such as “(PDF, 2 MB)”.', 'accessus' ),
				__( 'A page title where the theme prints none.', 'accessus' ),
				__( 'Repeated tooltips removed, so screen readers don’t read the same text twice.', 'accessus' ),
			)
		);
	}

	/**
	 * Settings: roles and the white label.
	 *
	 * @return void
	 */
	public static function render_roles(): void {
		self::render(
			'roles',
			__( 'Roles and white label', 'accessus' ),
			__( 'Accessus is for administrators. With Accessus Pro, you choose what other roles may do, such as editors who fix their own pages or someone who answers feedback, and agencies can remove the plugin’s credit.', 'accessus' )
		);
	}

	/**
	 * Feedback: handling requests.
	 *
	 * @return void
	 */
	public static function render_inbox(): void {
		self::render(
			'inbox',
			__( 'A workflow for feedback requests', 'accessus' ),
			__( 'Accessus Pro turns these requests into a workflow: a status, who’s handling each one, a reply-by date with reminders when it’s overdue, notes, and a CSV file.', 'accessus' )
		);
	}

	/**
	 * Page speed: other pages, and their history.
	 *
	 * @return void
	 */
	public static function render_speed(): void {
		self::render(
			'speed',
			__( 'Check any page, and see its history', 'accessus' ),
			__( 'Accessus checks the speed of your home page. Accessus Pro checks any page of the site, keeps each page’s history so you see whether it got faster or slower, and adds the results to its reports, CSV file and WP-CLI.', 'accessus' )
		);
	}
}
