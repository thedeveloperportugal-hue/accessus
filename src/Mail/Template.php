<?php
/**
 * The plugin's accessible email layout.
 *
 * @package Accessus
 */

namespace Accessus\Mail;

/**
 * The HTML around every email the plugin sends: the digest (M2-11) and the
 * feedback emails (M3-12). It has the site's language and direction, a
 * title, a main part and a footer, readable text sizes and links that keep
 * their contrast. No images, tracking or remote assets; the only styles are
 * inline.
 */
final class Template {

	/**
	 * A whole email.
	 *
	 * @param string $title  The document's title, as text.
	 * @param string $main   The main part, as HTML.
	 * @param string $footer The footer, as HTML, or ''.
	 * @return string
	 */
	public static function html( string $title, string $main, string $footer ): string {
		$html  = '<!DOCTYPE html>' . "\n" . '<html lang="' . esc_attr( (string) get_bloginfo( 'language' ) ) . '" dir="' . ( is_rtl() ? 'rtl' : 'ltr' ) . '">';
		$html .= '<head><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1"><title>' . esc_html( $title ) . '</title></head>';
		$html .= '<body style="margin:0;padding:24px;background:#ffffff;color:#1d2327;font-family:-apple-system,BlinkMacSystemFont,\'Segoe UI\',Roboto,Helvetica,Arial,sans-serif;font-size:16px;line-height:1.5">';
		$html .= '<main style="max-width:40em">' . $main . '</main>';
		if ( '' !== $footer ) {
			$html .= '<footer style="max-width:40em;margin-top:2em;border-top:1px solid #8c8f94;padding-top:1em;font-size:0.9em">' . $footer . '</footer>';
		}
		return $html . '</body></html>';
	}

	/**
	 * The main heading.
	 *
	 * @param string $text Text.
	 * @return string
	 */
	public static function h1( string $text ): string {
		return '<h1 style="font-size:1.4em;margin:0 0 0.5em">' . esc_html( $text ) . '</h1>';
	}

	/**
	 * A section heading.
	 *
	 * @param string $text Text.
	 * @return string
	 */
	public static function h2( string $text ): string {
		return '<h2 style="font-size:1.15em;margin:1.5em 0 0.5em">' . esc_html( $text ) . '</h2>';
	}

	/**
	 * A link whose label says where it goes.
	 *
	 * @param string $url   Address.
	 * @param string $label Label.
	 * @return string
	 */
	public static function link( string $url, string $label ): string {
		return '<a href="' . esc_url( $url ) . '" style="color:#1d4f91;text-decoration:underline">' . esc_html( $label ) . '</a>';
	}

	/**
	 * Send an email: HTML with the plain text as its alternative part.
	 *
	 * @param string   $to      Recipient.
	 * @param string   $subject Subject.
	 * @param string   $html    HTML body.
	 * @param string   $text    Plain text body.
	 * @param string[] $headers More headers.
	 * @return bool Whether wp_mail() accepted it.
	 */
	public static function send( string $to, string $subject, string $html, string $text, array $headers = array() ): bool {
		$alternative = static function ( $phpmailer ) use ( $text ): void {
			if ( is_object( $phpmailer ) && property_exists( $phpmailer, 'AltBody' ) ) {
				$phpmailer->AltBody = $text; // phpcs:ignore WordPress.NamingConventions.ValidVariableName.UsedPropertyNotSnakeCase -- PHPMailer's property.
			}
		};
		add_action( 'phpmailer_init', $alternative );
		try {
			return (bool) wp_mail( $to, $subject, $html, array_merge( array( 'Content-Type: text/html; charset=UTF-8' ), $headers, array( 'Auto-Submitted: auto-generated' ) ) );
		} finally {
			remove_action( 'phpmailer_init', $alternative );
		}
	}
}
