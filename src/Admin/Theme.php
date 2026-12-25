<?php
/**
 * Dark or light, per person, on the plugin's screens.
 *
 * @package Accessus
 */

namespace Accessus\Admin;

use Accessus\Contracts\Registrable;

/**
 * The plugin's screens come in two themes: dark glass (the default) and
 * light glass. Each person picks theirs with the switch in the top bar; it's
 * kept in their user meta, so it follows them to every browser, and printed
 * as a body class, so a page never flashes the other theme while it loads.
 *
 * The switch is a small form (admin-post.php), so it works without
 * JavaScript; with it, `bar.ts` changes the class at once and saves the
 * choice through admin-ajax.php instead of reloading.
 *
 * `accessus_admin_theme` (filter) sets the theme of anyone who hasn't
 * picked one: 'dark' or 'light'.
 */
final class Theme implements Registrable {

	/** User meta with the person's theme. */
	public const META = 'accessus_theme';

	/** The admin-post and admin-ajax action, and the nonce's. */
	public const ACTION = 'accessus_theme';

	/** The themes, the default first. */
	public const THEMES = array( 'dark', 'light' );

	/**
	 * Hook the save.
	 *
	 * @return void
	 */
	public function register(): void {
		add_action( 'admin_post_' . self::ACTION, array( $this, 'save' ) );
		add_action( 'wp_ajax_' . self::ACTION, array( $this, 'save' ) );
	}

	/**
	 * The current person's theme.
	 *
	 * @return string 'dark' or 'light'.
	 */
	public static function current(): string {
		$user  = get_current_user_id();
		$saved = $user > 0 ? get_user_meta( $user, self::META, true ) : '';
		if ( is_string( $saved ) && in_array( $saved, self::THEMES, true ) ) {
			return $saved;
		}
		/**
		 * The theme of the plugin's screens for anyone who hasn't picked one.
		 *
		 * @param mixed $theme 'dark' or 'light'.
		 */
		$default = apply_filters( 'accessus_admin_theme', self::THEMES[0] );
		return is_string( $default ) && in_array( $default, self::THEMES, true ) ? $default : self::THEMES[0];
	}

	/**
	 * The body class for a theme.
	 *
	 * @param string|null $theme A theme; null is the current person's.
	 * @return string
	 */
	public static function body_class( ?string $theme = null ): string {
		return 'accessus-theme-' . ( $theme ?? self::current() );
	}

	/**
	 * Save the person's theme (admin-post.php without JavaScript, then back
	 * to the screen; admin-ajax.php with it).
	 *
	 * @return void
	 */
	public function save(): void {
		$ajax = wp_doing_ajax();
		if ( ! is_user_logged_in() || ! check_ajax_referer( self::ACTION, '_wpnonce', false ) ) {
			if ( $ajax ) {
				wp_send_json_error( null, 403 );
			}
			wp_die( esc_html__( 'The link has expired. Go back, reload the page and try again.', 'accessus' ), '', array( 'response' => 403 ) );
		}
		$theme = isset( $_POST['theme'] ) ? sanitize_key( wp_unslash( (string) $_POST['theme'] ) ) : '';
		if ( ! in_array( $theme, self::THEMES, true ) ) {
			$theme = self::THEMES[0];
		}
		update_user_meta( get_current_user_id(), self::META, $theme );
		if ( $ajax ) {
			wp_send_json_success( array( 'theme' => $theme ) );
		}
		wp_safe_redirect( wp_get_referer() ? wp_get_referer() : admin_url( 'admin.php?page=' . DashboardScreen::PAGE ) );
		exit;
	}

	/**
	 * The switch, for the top bar: a button that turns the other theme on.
	 *
	 * @return string HTML.
	 */
	public static function toggle(): string {
		$current = self::current();
		$next    = 'dark' === $current ? 'light' : 'dark';
		// The icons: a moon in the dark theme, a sun in the light one.
		$moon = '<svg class="accessus-theme__icon accessus-theme__icon--dark" viewBox="0 0 24 24" width="18" height="18" aria-hidden="true" focusable="false"><path fill="currentColor" d="M20.2 14.6A8.5 8.5 0 0 1 9.4 3.8a.75.75 0 0 0-.97-.93A10 10 0 1 0 21.13 15.57a.75.75 0 0 0-.93-.97Z"/></svg>';
		$sun  = '<svg class="accessus-theme__icon accessus-theme__icon--light" viewBox="0 0 24 24" width="18" height="18" aria-hidden="true" focusable="false"><circle cx="12" cy="12" r="4.5" fill="currentColor"/><path stroke="currentColor" stroke-width="2" stroke-linecap="round" d="M12 2v2.2M12 19.8V22M4.9 4.9l1.6 1.6M17.5 17.5l1.6 1.6M2 12h2.2M19.8 12H22M4.9 19.1l1.6-1.6M17.5 6.5l1.6-1.6"/></svg>';
		return sprintf(
			'<form class="accessus-theme" method="post" action="%1$s">'
			. '<input type="hidden" name="action" value="%2$s">%3$s'
			. '<input type="hidden" name="theme" value="%4$s">'
			// A toggle button: its name stays, aria-pressed says whether it's on.
			. '<button type="submit" class="accessus-theme__button" aria-pressed="%5$s" title="%6$s">%7$s%8$s<span class="screen-reader-text">%9$s</span></button>'
			. '</form>',
			esc_url( admin_url( 'admin-post.php' ) ),
			esc_attr( self::ACTION ),
			wp_nonce_field( self::ACTION, '_wpnonce', true, false ),
			esc_attr( $next ),
			'dark' === $current ? 'true' : 'false',
			esc_attr__( 'Dark theme', 'accessus' ),
			$moon,
			$sun,
			esc_html__( 'Dark theme', 'accessus' )
		);
	}
}
