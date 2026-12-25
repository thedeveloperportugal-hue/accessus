<?php
/**
 * REST: the Site Health tests that make HTTP requests.
 *
 * @package Accessus
 */

namespace Accessus\Rest;

use Accessus\Health\SiteHealth;

/**
 * GET /site-health/{test} (M2-23): the tests Site Health runs in the
 * background, one request each, because they fetch pages from the site.
 * Requires WordPress's view_site_health_checks, like Site Health itself.
 */
final class SiteHealthController extends Controller {

	/** Test: the scan frame is allowed. */
	public const SCAN_FRAME = 'scan-frame';

	/** Test: the isolation headers get through. */
	public const ISOLATION = 'isolation';

	/**
	 * The tests.
	 *
	 * @var SiteHealth
	 */
	private $health;

	/**
	 * Constructor.
	 *
	 * @param SiteHealth $health The tests.
	 */
	public function __construct( SiteHealth $health ) {
		$this->health = $health;
	}

	/**
	 * Register routes.
	 *
	 * @return void
	 */
	public function register_routes(): void {
		register_rest_route(
			self::NAMESPACE,
			'/site-health/(?P<test>' . self::SCAN_FRAME . '|' . self::ISOLATION . ')',
			array(
				'methods'             => 'GET',
				'callback'            => $this->guard( array( $this, 'get_item' ) ),
				'permission_callback' => static function () {
					return current_user_can( 'view_site_health_checks' ) ? true : self::denied();
				},
				'args'                => array(),
			)
		);
	}

	/**
	 * GET /site-health/{test}.
	 *
	 * @param \WP_REST_Request $request Request.
	 * @return \WP_REST_Response
	 */
	public function get_item( \WP_REST_Request $request ): \WP_REST_Response {
		switch ( (string) $request->get_param( 'test' ) ) {
			case self::SCAN_FRAME:
				$result = $this->health->scan_frame();
				break;
			default:
				$result = $this->health->isolation();
		}
		return new \WP_REST_Response( $result, 200 );
	}
}
