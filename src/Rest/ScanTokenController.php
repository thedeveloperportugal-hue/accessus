<?php
/**
 * REST: scan tokens.
 *
 * @package Accessus
 */

namespace Accessus\Rest;

use Accessus\Capabilities;
use Accessus\Scan\Isolation;
use Accessus\Scan\PreviewAccess;
use Accessus\Scan\ScanMode;
use Accessus\Scan\ScanToken;

/**
 * POST /scan/token: mint a token for one URL on this site. Requires accessus_run_scans,
 * and edit_post for a draft preview URL (Scan\PreviewAccess).
 */
final class ScanTokenController extends Controller {

	/**
	 * Token service.
	 *
	 * @var ScanToken
	 */
	private $tokens;

	/**
	 * Constructor.
	 *
	 * @param ScanToken $tokens Token service.
	 */
	public function __construct( ScanToken $tokens ) {
		$this->tokens = $tokens;
	}

	/**
	 * Register routes.
	 *
	 * @return void
	 */
	public function register_routes(): void {
		register_rest_route(
			self::NAMESPACE,
			'/scan/token',
			array(
				'methods'             => 'POST',
				'callback'            => $this->guard( array( $this, 'create_item' ) ),
				'permission_callback' => $this->require_capability( Capabilities::RUN_SCANS ),
				'args'                => array(
					'url'       => $this->arg(
						array(
							'description' => __( 'URL on this site to scan.', 'accessus' ),
							'type'        => 'string',
							'format'      => 'uri',
							'required'    => true,
						)
					),
					'isolation' => $this->arg(
						array(
							'description' => __( 'How the scanning page is cross-origin isolated, so the scan frame can match it.', 'accessus' ),
							'type'        => 'string',
							'enum'        => Isolation::all(),
							'default'     => Isolation::NONE,
						)
					),
				),
			)
		);
	}

	/**
	 * POST /scan/token.
	 *
	 * @param \WP_REST_Request $request Request.
	 * @return \WP_REST_Response|\WP_Error
	 */
	public function create_item( \WP_REST_Request $request ) {
		$url = (string) $request->get_param( 'url' );

		if ( ! self::is_same_site( $url, home_url( '/' ) ) ) {
			return new \WP_Error(
				'accessus_rest_foreign_url',
				__( 'Only URLs on this site can be scanned.', 'accessus' ),
				array( 'status' => 400 )
			);
		}

		// Draft previews show unpublished content: only to people who can edit it.
		$preview = PreviewAccess::post_id( $url );
		if ( $preview > 0 && ! current_user_can( 'edit_post', $preview ) ) {
			return new \WP_Error(
				'accessus_rest_cannot_preview',
				__( 'Sorry, you are not allowed to scan a preview of this post.', 'accessus' ),
				array( 'status' => 403 )
			);
		}

		$now   = time();
		$token = $this->tokens->mint( $url, get_current_user_id(), $now );

		return new \WP_REST_Response(
			array(
				'token'      => $token,
				'scan_url'   => ScanMode::scan_url( $url, $token, Isolation::from( $request->get_param( 'isolation' ) ) ),
				'expires_at' => gmdate( DATE_RFC3339, $now + ScanToken::TTL ),
			),
			201
		);
	}

	/**
	 * Whether a URL has the same scheme, host and port as the site.
	 *
	 * @param string $url      URL to check.
	 * @param string $home_url Site home URL.
	 * @return bool
	 */
	public static function is_same_site( string $url, string $home_url ): bool {
		$a = wp_parse_url( $url );
		$b = wp_parse_url( $home_url );
		if ( ! is_array( $a ) || ! is_array( $b ) || empty( $a['host'] ) || empty( $b['host'] ) ) {
			return false;
		}

		return strtolower( $a['scheme'] ?? '' ) === strtolower( $b['scheme'] ?? '' )
			&& strtolower( $a['host'] ) === strtolower( $b['host'] )
			&& ( $a['port'] ?? null ) === ( $b['port'] ?? null );
	}
}
