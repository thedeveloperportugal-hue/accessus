<?php
/**
 * The site's template signature.
 *
 * @package Accessus
 */

namespace Accessus\Scan;

/**
 * What every page's look depends on besides its own content (M1-15). Each
 * scan stores the signature it ran under (urls.template_fp); when the current
 * one differs, "Scan changed pages" takes the page again. It covers:
 *
 * - the WordPress version
 * - the active theme and its parent, with versions, and the theme's
 *   Customizer settings (theme mods, which include menu locations)
 * - active plugins (site-wide and network) and must-use plugins, with
 *   versions. This plugin is left out: it does not change how pages look.
 * - menus, navigation blocks, block templates, template parts, global styles
 *   and Additional CSS: how many are published and when one last changed
 * - widgets: a hash of sidebars_widgets and every widget_* option
 *
 * Reading it takes one query and a header read per active plugin; it is
 * worked out once per instance.
 */
final class TemplateSignature {

	/** Post types whose posts are part of every page's template. */
	public const POST_TYPES = array( 'custom_css', 'nav_menu_item', 'wp_global_styles', 'wp_navigation', 'wp_template', 'wp_template_part' );

	/**
	 * Database.
	 *
	 * @var \wpdb
	 */
	private $wpdb;

	/**
	 * This plugin's main file, left out of the signature.
	 *
	 * @var string
	 */
	private $plugin_file;

	/**
	 * Plugins directory; null for WP_PLUGIN_DIR.
	 *
	 * @var string|null
	 */
	private $plugin_dir;

	/**
	 * The signature, once worked out.
	 *
	 * @var string|null
	 */
	private $hash = null;

	/**
	 * Constructor. Nothing is read until hash() or parts().
	 *
	 * @param \wpdb       $wpdb        Database.
	 * @param string      $plugin_file This plugin's main file, left out of the signature.
	 * @param string|null $plugin_dir  Plugins directory; null for WP_PLUGIN_DIR.
	 */
	public function __construct( \wpdb $wpdb, string $plugin_file, ?string $plugin_dir = null ) {
		$this->wpdb        = $wpdb;
		$this->plugin_file = $plugin_file;
		$this->plugin_dir  = $plugin_dir;
	}

	/**
	 * The signature: a SHA-256 of parts().
	 *
	 * @return string 64 hex characters.
	 */
	public function hash(): string {
		if ( null === $this->hash ) {
			$this->hash = hash( 'sha256', (string) wp_json_encode( $this->parts() ) );
		}
		return $this->hash;
	}

	/**
	 * What the signature is made of.
	 *
	 * @return array<string, mixed>
	 */
	public function parts(): array {
		$theme  = wp_get_theme();
		$parent = $theme->parent();

		return array(
			'wordpress'  => (string) get_bloginfo( 'version' ),
			'theme'      => array( $theme->get_stylesheet(), (string) $theme->get( 'Version' ) ),
			'parent'     => $parent ? array( $parent->get_stylesheet(), (string) $parent->get( 'Version' ) ) : null,
			'theme_mods' => md5( (string) maybe_serialize( get_option( 'theme_mods_' . $theme->get_stylesheet(), array() ) ) ),
			'plugins'    => $this->plugins(),
			'mu_plugins' => $this->mu_plugins(),
			'posts'      => $this->posts(),
			'widgets'    => $this->widgets(),
		);
	}

	/**
	 * Active plugins (site-wide and network) and their versions, except this one.
	 *
	 * @return array<string, string> Plugin file => version.
	 */
	private function plugins(): array {
		$files = (array) get_option( 'active_plugins', array() );
		if ( is_multisite() ) {
			$files = array_merge( $files, array_keys( (array) get_site_option( 'active_sitewide_plugins', array() ) ) );
		}

		$dir     = rtrim( $this->plugin_dir ?? WP_PLUGIN_DIR, '/\\' );
		$self    = plugin_basename( $this->plugin_file );
		$plugins = array();
		foreach ( $files as $file ) {
			$file = (string) $file;
			if ( $file !== $self ) {
				$plugins[ $file ] = self::version( $dir . '/' . $file );
			}
		}
		ksort( $plugins );
		return $plugins;
	}

	/**
	 * Must-use plugins and their versions.
	 *
	 * @return array<string, string> File name => version.
	 */
	private function mu_plugins(): array {
		$plugins = array();
		foreach ( wp_get_mu_plugins() as $path ) {
			$plugins[ basename( $path ) ] = self::version( $path );
		}
		ksort( $plugins );
		return $plugins;
	}

	/**
	 * A plugin file's Version header.
	 *
	 * @param string $path Plugin file.
	 * @return string Version, or '' when there is none.
	 */
	private static function version( string $path ): string {
		if ( ! is_readable( $path ) ) {
			return '';
		}
		return (string) ( get_file_data( $path, array( 'Version' => 'Version' ) )['Version'] ?? '' );
	}

	/**
	 * Published template posts by type: how many, and when one last changed.
	 * A deleted or trashed one changes the count.
	 *
	 * @return array<string, array{0: int, 1: string}>
	 */
	private function posts(): array {
		$sql  = "SELECT post_type, COUNT(*) AS total, MAX(post_modified_gmt) AS modified FROM %i WHERE post_status = 'publish' AND post_type IN (" . implode( ', ', array_fill( 0, count( self::POST_TYPES ), '%s' ) ) . ') GROUP BY post_type';
		$args = array_merge( array( $this->wpdb->posts ), self::POST_TYPES );
		// phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared, WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, PluginCheck.Security.DirectDB.UnescapedDBParameter -- Core posts, once per request; $sql holds only placeholders.
		$rows = $this->wpdb->get_results( $this->wpdb->prepare( $sql, ...$args ), ARRAY_A );

		$posts = array();
		foreach ( is_array( $rows ) ? $rows : array() as $row ) {
			$posts[ (string) $row['post_type'] ] = array( (int) $row['total'], (string) $row['modified'] );
		}
		ksort( $posts );
		return $posts;
	}

	/**
	 * A hash of the widget areas and every widget's settings.
	 *
	 * @return string
	 */
	private function widgets(): string {
		$widgets = array( 'sidebars_widgets' => get_option( 'sidebars_widgets', array() ) );
		foreach ( wp_load_alloptions() as $name => $value ) {
			if ( 0 === strpos( (string) $name, 'widget_' ) ) {
				$widgets[ (string) $name ] = $value;
			}
		}
		ksort( $widgets );
		return md5( (string) maybe_serialize( $widgets ) );
	}
}
