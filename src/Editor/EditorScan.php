<?php
/**
 * Block editor scan on save.
 *
 * @package Accessus
 */

namespace Accessus\Editor;

use Accessus\Assets;
use Accessus\Capabilities;
use Accessus\Contracts\Registrable;
use Accessus\Fixes\Settings as FixSettings;
use Accessus\Inventory\Sources;
use Accessus\Scan\ScannerConfig;

/**
 * Loads the editor bundle (src/js/editor) in the post editor, for users who can
 * run scans and post types visitors can view. The bundle scans the post after
 * each save and shows the results in a sidebar.
 */
final class EditorScan implements Registrable {

	/** Window global holding the config. */
	public const CONFIG_GLOBAL = 'accessusEditor';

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
	 * Hook into the block editor.
	 *
	 * @return void
	 */
	public function register(): void {
		add_action( 'enqueue_block_editor_assets', array( $this, 'enqueue' ) );
	}

	/**
	 * Whether the current screen edits a post that visitors can view. The site
	 * editor and widget screens use the block editor too, but have no permalink.
	 *
	 * @return bool
	 */
	public static function is_scannable_screen(): bool {
		$screen = function_exists( 'get_current_screen' ) ? get_current_screen() : null;
		if ( null === $screen || 'post' !== $screen->base || '' === $screen->post_type ) {
			return false;
		}
		// The post types in scope: posts and pages, and what an add-on adds (PRO-24).
		return in_array( $screen->post_type, Sources::scanned_post_types(), true );
	}

	/**
	 * Load the editor bundle and its config.
	 *
	 * @return void
	 */
	public function enqueue(): void {
		if ( ! Capabilities::can( Capabilities::RUN_SCANS ) || ! self::is_scannable_screen() ) {
			return;
		}

		$engine_url = $this->assets->script_url( 'engine' );
		if ( null === $engine_url || ! $this->assets->enqueue( 'editor' ) ) {
			return;
		}

		wp_add_inline_script(
			Assets::handle( 'editor' ),
			ScannerConfig::script( self::CONFIG_GLOBAL, $engine_url ) . 'window.' . self::CONFIG_GLOBAL . '.altTextWarning = ' . ( ( new FixSettings() )->enabled( 'alt_text_warning' ) ? 'true' : 'false' ) . ';',
			'before'
		);
	}
}
