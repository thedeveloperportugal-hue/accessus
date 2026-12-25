<?php
/**
 * REST: the dashboard.
 *
 * @package Accessus
 */

namespace Accessus\Rest;

use Accessus\Capabilities;
use Accessus\Dashboard\Summary;

/**
 * GET /dashboard (M2-14): the figures of Accessus > Dashboard but the
 * trend, which is Accessus Pro's. Requires accessus_view_reports.
 */
final class DashboardController extends Controller {

	/**
	 * The dashboard's figures.
	 *
	 * @var Summary
	 */
	private $summary;

	/**
	 * Constructor.
	 *
	 * @param Summary $summary The dashboard's figures.
	 */
	public function __construct( Summary $summary ) {
		$this->summary = $summary;
	}

	/**
	 * Register routes.
	 *
	 * @return void
	 */
	public function register_routes(): void {
		register_rest_route(
			self::NAMESPACE,
			'/dashboard',
			array(
				'methods'             => 'GET',
				'callback'            => $this->guard( array( $this, 'get_item' ) ),
				'permission_callback' => $this->require_capability( Capabilities::VIEW_REPORTS ),
				'args'                => array(),
			)
		);
	}

	/**
	 * GET /dashboard.
	 *
	 * @return \WP_REST_Response
	 */
	public function get_item(): \WP_REST_Response {
		return new \WP_REST_Response( $this->summary->get(), 200 );
	}
}
