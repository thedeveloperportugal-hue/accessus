<?php
/**
 * The plugin's look on its own admin screens.
 *
 * @package Accessus
 */

namespace Accessus\Admin;

use Accessus\Assets;
use Accessus\Capabilities;
use Accessus\Contracts\Registrable;

/**
 * On the plugin's screens only (Accessus > …): the shared stylesheet
 * (build/ui.css), three body classes, `accessus-ui`, `accessus-ui--<screen>`
 * and the person's theme (`accessus-theme-dark` or `-light`, Admin\Theme),
 * which give each screen its own background and accents, and the plugin's
 * credit in the admin footer, in place of WordPress's. Nothing changes on the
 * rest of the admin, in the editor or on the site.
 *
 * The credit is a plain link, opened in the same tab; nothing is loaded from
 * theDeveloper.pt. `accessus_footer_credit` (false) removes it, for a
 * white-label site.
 */
final class Design implements Registrable {

	/** Body class on every plugin screen. */
	public const BODY_CLASS = 'accessus-ui';

	/** The credit's link. */
	public const CREDIT_URL = 'https://thedeveloper.pt/';

	/**
	 * The plugin's screens: page slug => screen name in the body class.
	 *
	 * @var array<string, string>
	 */
	private const SCREENS = array(
		DashboardScreen::PAGE    => 'dashboard',
		IssuesScreen::PAGE       => 'issues',
		ScanScreen::PAGE         => 'scan',
		SpeedScreen::PAGE        => 'speed',
		FixesScreen::PAGE        => 'fixes',
		EaaScreen::PAGE          => 'eaa',
		FeedbackScreen::PAGE     => 'feedback',
		SettingsScreen::PAGE     => 'settings',
		SupportScreen::PAGE      => 'support',
		SupportScreen::SENT_PAGE => 'sent',
		AboutScreen::PAGE        => 'about',
		DogfoodScreen::PAGE      => 'dogfood',
		ScanHarness::PAGE        => 'scan-a-url',
	);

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
	 * Hook the stylesheet and the body classes.
	 *
	 * @return void
	 */
	public function register(): void {
		add_action( 'admin_enqueue_scripts', array( $this, 'enqueue' ), 5 );
		add_filter( 'admin_body_class', array( $this, 'body_class' ) );
		add_filter( 'admin_footer_text', array( $this, 'footer_text' ), 20 );
	}

	/**
	 * The screen being shown, if it's one of the plugin's.
	 *
	 * @param string|null $page The admin page slug; null reads the request's.
	 * @return string Screen name, or '' elsewhere.
	 */
	public static function screen( ?string $page = null ): string {
		if ( null === $page ) {
			// Only which screen to style: no state changes, so no nonce.
			$page = isset( $_GET['page'] ) ? sanitize_key( wp_unslash( (string) $_GET['page'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		}
		return self::screens()[ $page ] ?? '';
	}

	/**
	 * The plugin's screens, and those add-ons give the plugin's look.
	 *
	 * @return array<string, string> Page slug => screen name.
	 */
	public static function screens(): array {
		/**
		 * Add-on screens that take the plugin's look (docs/dev/extending.md):
		 * the stylesheet, and the body classes accessus-ui and
		 * accessus-ui--<name>. The plugin's own screens can't be renamed.
		 *
		 * @param mixed $screens Page slug => screen name (lowercase letters, digits and hyphens), as an array.
		 */
		$added   = apply_filters( 'accessus_admin_screens', array() );
		$screens = self::SCREENS;
		foreach ( is_array( $added ) ? $added : array() as $page => $name ) {
			if ( is_string( $page ) && is_string( $name ) && preg_match( '/^[a-z0-9_-]+$/', $page ) && preg_match( '/^[a-z0-9-]+$/', $name ) && ! isset( $screens[ $page ] ) ) {
				$screens[ $page ] = $name;
			}
		}
		return $screens;
	}

	/**
	 * Enqueue the stylesheet on the plugin's screens, before each screen's own.
	 *
	 * @return void
	 */
	public function enqueue(): void {
		if ( '' !== self::screen() ) {
			$this->assets->enqueue( 'ui' );
		}
	}

	/**
	 * Add the body classes on the plugin's screens.
	 *
	 * @param string $classes Space-separated classes.
	 * @return string Classes.
	 */
	public function body_class( $classes ): string {
		$screen  = self::screen();
		$classes = (string) $classes;
		if ( '' === $screen ) {
			return $classes;
		}
		return $classes . ' ' . self::BODY_CLASS . ' ' . self::BODY_CLASS . '--' . $screen . ' ' . Theme::body_class() . ' ';
	}

	/**
	 * Whether the plugin's screens credit its makers (the admin footer, Help >
	 * About, beside Report a problem). Accessus Pro's white label turns it off.
	 *
	 * @return bool
	 */
	public static function credit(): bool {
		/**
		 * Whether the plugin's screens show its credit: in the admin footer,
		 * and who makes it on Help > About and beside Report a problem.
		 *
		 * @param bool $show True to show it.
		 */
		return (bool) apply_filters( 'accessus_footer_credit', true );
	}

	/**
	 * The admin footer's text on the plugin's screens: the plugin's name and
	 * what it is, and who makes it.
	 *
	 * @param string|mixed $text WordPress's footer text.
	 * @return string Footer text (HTML).
	 */
	public function footer_text( $text ): string {
		$text = is_string( $text ) ? $text : '';
		if ( '' === self::screen() ) {
			return $text;
		}
		if ( ! self::credit() ) {
			return $text;
		}
		// The way to report a problem, for those who can send one.
		$report = Capabilities::can( Capabilities::MANAGE_SETTINGS ) && 'support' !== self::screen()
			? ' · <a href="' . esc_url( SupportScreen::url() ) . '">' . esc_html__( 'Report a problem', 'accessus' ) . '</a>'
			: '';
		return sprintf(
			'<span class="accessus-credit"><strong>%1$s</strong> – %2$s · %3$s%4$s</span>',
			esc_html( 'Accessus' ),
			esc_html__( 'European Accessibility Act & WCAG Toolkit', 'accessus' ),
			sprintf(
				/* translators: %s: link to theDeveloper.pt. */
				esc_html__( 'Powered by %s', 'accessus' ),
				'<a href="' . esc_url( self::CREDIT_URL ) . '">theDeveloper.pt</a>'
			),
			$report
		);
	}
}
