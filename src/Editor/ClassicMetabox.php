<?php
/**
 * The Classic editor's box.
 *
 * @package Accessus
 */

namespace Accessus\Editor;

use Accessus\Assets;
use Accessus\Capabilities;
use Accessus\Contracts\Registrable;
use Accessus\Inventory\Sources;
use Accessus\Scan\ScannerConfig;

/**
 * A box in the Classic editor with the block editor's results panel (M2-05).
 * Saving there reloads the page, so a save leaves a note, for a short time, and
 * the reloaded page starts the scan in the browser (src/js/classic).
 */
final class ClassicMetabox implements Registrable {

	/** Window global holding the config. */
	public const CONFIG_GLOBAL = 'accessusClassic';

	/** Prefix of the note a save leaves; the user and post follow. */
	public const PENDING = 'accessus_classic_scan_';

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
	 * Hook the box, its assets and saves.
	 *
	 * @return void
	 */
	public function register(): void {
		add_action( 'add_meta_boxes', array( $this, 'add' ), 10, 2 );
		add_action( 'admin_enqueue_scripts', array( $this, 'enqueue' ) );
		add_action( 'save_post', array( $this, 'mark' ), 10, 2 );
	}

	/**
	 * Whether a post gets the box: in the Classic editor, for someone who can
	 * scan, if visitors can view it.
	 *
	 * @param mixed $post Post.
	 * @return bool
	 */
	public static function applies( $post ): bool {
		return $post instanceof \WP_Post
			&& Capabilities::can( Capabilities::RUN_SCANS )
			&& in_array( $post->post_type, Sources::scanned_post_types(), true )
			&& ! use_block_editor_for_post( $post );
	}

	/**
	 * Add the box.
	 *
	 * @param string $post_type Post type.
	 * @param mixed  $post      Post.
	 * @return void
	 */
	public function add( $post_type, $post ): void {
		if ( self::applies( $post ) ) {
			add_meta_box( 'accessus-scan', __( 'Accessibility', 'accessus' ), array( $this, 'render' ), (string) $post_type, 'side' );
		}
	}

	/**
	 * Print the box.
	 *
	 * @return void
	 */
	public function render(): void {
		echo '<div id="accessus-classic-app"></div><noscript><p>' . esc_html__( 'The accessibility results need JavaScript.', 'accessus' ) . '</p></noscript>';
	}

	/**
	 * Note that the post needs a scan after a save from the Classic editor.
	 *
	 * @param int   $post_id Post ID.
	 * @param mixed $post    Post.
	 * @return void
	 */
	public function mark( $post_id, $post ): void {
		if ( wp_is_post_autosave( $post_id ) || wp_is_post_revision( $post_id ) || ! self::applies( $post ) ) {
			return;
		}
		set_transient( self::PENDING . get_current_user_id() . '_' . $post_id, 1, 5 * MINUTE_IN_SECONDS );
	}

	/**
	 * Load the bundle and its config on the edit screen.
	 *
	 * @param string $hook_suffix Current admin page.
	 * @return void
	 */
	public function enqueue( $hook_suffix ): void {
		$post = get_post();
		if ( ! in_array( $hook_suffix, array( 'post.php', 'post-new.php' ), true ) || ! self::applies( $post ) ) {
			return;
		}
		$engine_url = $this->assets->script_url( 'engine' );
		if ( null === $engine_url || ! $this->assets->enqueue( 'classic' ) ) {
			return;
		}

		$key     = self::PENDING . get_current_user_id() . '_' . $post->ID;
		$pending = false !== get_transient( $key );
		delete_transient( $key );
		$config = ScannerConfig::build( $engine_url ) + array(
			'post'        => array(
				'status'   => (string) $post->post_status,
				'link'     => (string) get_permalink( $post ),
				'password' => (string) $post->post_password,
			),
			'pendingScan' => $pending,
		);
		wp_add_inline_script(
			Assets::handle( 'classic' ),
			'window.' . self::CONFIG_GLOBAL . ' = ' . wp_json_encode( $config, JSON_HEX_TAG | JSON_HEX_AMP | JSON_UNESCAPED_SLASHES ) . ';',
			'before'
		);
	}
}
