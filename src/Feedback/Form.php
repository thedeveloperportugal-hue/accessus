<?php
/**
 * The feedback form block and shortcode.
 *
 * @package Accessus
 */

namespace Accessus\Feedback;

use Accessus\Assets;
use Accessus\Contracts\Registrable;
use Accessus\Options;

/**
 * The feedback form (M3-10), as the accessus/feedback-form block and the
 * [accessus_feedback] shortcode.
 *
 * - **A plain POST to the page itself**, handled on template_redirect, with
 *   the result shown in the same response. Page caches don't serve POST
 *   requests, and the response is marked not to be cached. The page's title
 *   starts with "Error:" when the form has errors.
 * - **Assets only where the form is:** its small style and script are
 *   enqueued when it's rendered. The block's editor script loads only in
 *   the editor.
 * - **Only once the site has a form:** a sent form is taken only after the
 *   form has been shown at least once (Options::FEEDBACK_FORM_SEEN), so a
 *   site that never added it can't be sent requests, or made to send
 *   acknowledgements (S14).
 */
final class Form implements Registrable {

	/** Block name. */
	public const BLOCK = 'accessus/feedback-form';

	/** Shortcode. */
	public const SHORTCODE = 'accessus_feedback';

	/**
	 * Asset loader.
	 *
	 * @var Assets
	 */
	private $assets;

	/**
	 * Makes the submission handler, only when a form is sent.
	 *
	 * @var callable(): Submission
	 */
	private $submission;

	/**
	 * The sent form's result in this request, or null.
	 *
	 * @var array{state: string, id: int, due_at: string, errors: array<string, string>, values: array<string, string>}|null
	 */
	private $result = null;

	/**
	 * Constructor.
	 *
	 * @param Assets                 $assets     Asset loader.
	 * @param callable(): Submission $submission Makes the submission handler.
	 */
	public function __construct( Assets $assets, callable $submission ) {
		$this->assets     = $assets;
		$this->submission = $submission;
	}

	/**
	 * Hook the block, the shortcode and the form's handler.
	 *
	 * @return void
	 */
	public function register(): void {
		add_action( 'init', array( $this, 'register_block' ) );
		add_action( 'template_redirect', array( $this, 'maybe_handle' ), 1 );
	}

	/**
	 * On init: the shortcode, and the block, rendered on the server.
	 *
	 * @return void
	 */
	public function register_block(): void {
		add_shortcode( self::SHORTCODE, array( $this, 'shortcode' ) );
		$args = array(
			'title'           => __( 'Accessibility feedback form', 'accessus' ),
			'description'     => __( 'A form for visitors to report accessibility problems and ask for content in another format.', 'accessus' ),
			'category'        => 'widgets',
			'icon'            => 'universal-access-alt',
			'keywords'        => array( __( 'accessibility', 'accessus' ), __( 'feedback', 'accessus' ), __( 'contact', 'accessus' ) ),
			'supports'        => array(
				'html'     => false,
				'multiple' => false,
			),
			'render_callback' => array( $this, 'render_block' ),
		);
		if ( is_admin() && $this->assets->register( 'feedback-block' ) ) {
			$args['editor_script_handles'] = array( Assets::handle( 'feedback-block' ) );
		}
		register_block_type( self::BLOCK, $args );
	}

	/**
	 * On template_redirect: handle a sent form.
	 *
	 * @return void
	 */
	public function maybe_handle(): void {
		// phpcs:disable WordPress.Security.NonceVerification.Missing -- Page caches serve the form, so a nonce would expire; Submission checks the origin, a honeypot and a rate limit.
		$method = isset( $_SERVER['REQUEST_METHOD'] ) ? sanitize_key( wp_unslash( $_SERVER['REQUEST_METHOD'] ) ) : '';
		if ( 'post' !== $method || ! isset( $_POST[ Submission::FLAG ] ) || ! get_option( Options::FEEDBACK_FORM_SEEN ) ) {
			return;
		}
		nocache_headers();
		$this->result = ( $this->submission )()->handle( wp_unslash( $_POST ), $_SERVER, time() ); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Submission cleans each field.
		// phpcs:enable
		add_filter( 'document_title_parts', array( $this, 'title' ) );
	}

	/**
	 * On document_title_parts: say in the title that the form had errors, or was sent.
	 *
	 * @param mixed $parts Title parts.
	 * @return mixed
	 */
	public function title( $parts ) {
		if ( ! is_array( $parts ) || null === $this->result || ! isset( $parts['title'] ) ) {
			return $parts;
		}
		$parts['title'] = sprintf(
			'sent' === $this->result['state']
				/* translators: %s: the page's title. */
				? __( 'Request sent: %s', 'accessus' )
				/* translators: %s: the page's title. */
				: __( 'Error: %s', 'accessus' ),
			$parts['title']
		);
		return $parts;
	}

	/**
	 * The block's output.
	 *
	 * @return string
	 */
	public function render_block(): string {
		return $this->render();
	}

	/**
	 * The shortcode's output.
	 *
	 * @return string
	 */
	public function shortcode(): string {
		return $this->render();
	}

	/**
	 * The form, with its assets.
	 *
	 * @return string
	 */
	public function render(): string {
		if ( ! get_option( Options::FEEDBACK_FORM_SEEN ) ) {
			update_option( Options::FEEDBACK_FORM_SEEN, time(), true );
		}
		$this->assets->enqueue( 'feedback-form' );
		$page = self::page_url();
		return FormView::render( $this->result, $page, $page );
	}

	/**
	 * The page's address, for the form's action and its page field: the post's
	 * permalink, or the address requested without its query.
	 *
	 * @return string
	 */
	public static function page_url(): string {
		if ( is_singular() ) {
			$link = get_permalink();
			if ( is_string( $link ) && '' !== $link ) {
				return $link;
			}
		}
		$path = isset( $_SERVER['REQUEST_URI'] ) ? (string) wp_parse_url( esc_url_raw( wp_unslash( $_SERVER['REQUEST_URI'] ) ), PHP_URL_PATH ) : ''; // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- esc_url_raw() cleans it.
		$home = (array) wp_parse_url( home_url( '/' ) );
		// The request's path already has any subdirectory the site is in.
		return ( $home['scheme'] ?? 'https' ) . '://' . ( $home['host'] ?? '' ) . ( isset( $home['port'] ) ? ':' . $home['port'] : '' ) . ( '' !== $path ? $path : '/' );
	}

	/**
	 * The sent form's result in this request.
	 *
	 * @return array{state: string, id: int, due_at: string, errors: array<string, string>, values: array<string, string>}|null
	 */
	public function result(): ?array {
		return $this->result;
	}
}
