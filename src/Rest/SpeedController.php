<?php
/**
 * REST: page speed checks.
 *
 * @package Accessus
 */

namespace Accessus\Rest;

use Accessus\Capabilities;
use Accessus\Speed\Policy;
use Accessus\Speed\Result;
use Accessus\Speed\Store;

/**
 * The page speed check (Admin\SpeedScreen) runs in the browser and keeps its
 * results here:
 *
 * - GET /speed: each page's latest check, newest first, the home page, and
 *   what the site may check. Requires accessus_view_reports or
 *   accessus_run_scans (the screen's).
 * - GET /speed/history?url=: a page's checks, newest first. The same.
 * - POST /speed/results: keep a check of a page the site may check
 *   (Speed\Policy). Requires accessus_run_scans.
 */
final class SpeedController extends Controller {

	/** Most pages GET /speed lists. */
	public const MAX_PAGES = 100;

	/**
	 * Storage.
	 *
	 * @var Store
	 */
	private $store;

	/**
	 * Which pages, and how many checks.
	 *
	 * @var Policy
	 */
	private $policy;

	/**
	 * Constructor.
	 *
	 * @param Store  $store  Storage.
	 * @param Policy $policy Which pages, and how many checks.
	 */
	public function __construct( Store $store, Policy $policy ) {
		$this->store  = $store;
		$this->policy = $policy;
	}

	/**
	 * Register routes.
	 *
	 * @return void
	 */
	public function register_routes(): void {
		register_rest_route(
			self::NAMESPACE,
			'/speed',
			array(
				'methods'             => 'GET',
				'callback'            => $this->guard( array( $this, 'get_items' ) ),
				'permission_callback' => array( self::class, 'can_read' ),
				'args'                => array(),
			)
		);
		register_rest_route(
			self::NAMESPACE,
			'/speed/history',
			array(
				'methods'             => 'GET',
				'callback'            => $this->guard( array( $this, 'get_history' ) ),
				'permission_callback' => array( self::class, 'can_read' ),
				'args'                => array(
					'url'      => $this->arg(
						array(
							'description' => __( 'The page.', 'accessus' ),
							'type'        => 'string',
							'format'      => 'uri',
							'required'    => true,
						)
					),
					'per_page' => $this->arg(
						array(
							'description' => __( 'Most checks.', 'accessus' ),
							'type'        => 'integer',
							'default'     => self::PER_PAGE_MAX,
							'minimum'     => 1,
							'maximum'     => Policy::MAX_HISTORY,
						)
					),
				),
			)
		);
		register_rest_route(
			self::NAMESPACE,
			'/speed/results',
			array(
				'methods'             => 'POST',
				'callback'            => $this->guard( array( $this, 'create_item' ) ),
				'permission_callback' => $this->require_capability( Capabilities::RUN_SCANS ),
				'args'                => array(
					'url'     => $this->arg(
						array(
							'description' => __( 'The page that was checked.', 'accessus' ),
							'type'        => 'string',
							'format'      => 'uri',
							'required'    => true,
						)
					),
					'metrics' => $this->arg(
						array(
							'description'          => __( 'Timings, sizes and counts.', 'accessus' ),
							'type'                 => 'object',
							'required'             => true,
							'additionalProperties' => true,
						)
					),
					'audits'  => $this->arg(
						array(
							'description' => __( 'What to improve.', 'accessus' ),
							'type'        => 'array',
							'items'       => array( 'type' => 'object' ),
							'maxItems'    => count( Result::AUDITS ),
							'default'     => array(),
						)
					),
				),
			)
		);
	}

	/**
	 * Who may read the checks: those who can view reports, and those who can
	 * run scans, who open the Page speed screen (its capability) and need its
	 * results.
	 *
	 * @return true|\WP_Error
	 */
	public static function can_read() {
		return Capabilities::can( Capabilities::VIEW_REPORTS ) || Capabilities::can( Capabilities::RUN_SCANS ) ? true : self::denied();
	}

	/**
	 * GET /speed.
	 *
	 * @return \WP_REST_Response
	 */
	public function get_items(): \WP_REST_Response {
		return new \WP_REST_Response(
			array(
				'home'     => $this->policy->home(),
				'any_page' => $this->policy->any_page(),
				'history'  => $this->policy->history(),
				'pages'    => array_map( array( self::class, 'item' ), $this->store->latest( self::MAX_PAGES ) ),
			),
			200
		);
	}

	/**
	 * GET /speed/history.
	 *
	 * @param \WP_REST_Request $request Request.
	 * @return \WP_REST_Response
	 */
	public function get_history( \WP_REST_Request $request ): \WP_REST_Response {
		$limit = min( $this->policy->history(), max( 1, (int) $request->get_param( 'per_page' ) ) );
		return new \WP_REST_Response(
			array_map( array( self::class, 'item' ), $this->store->history( (string) $request->get_param( 'url' ), $limit ) ),
			200
		);
	}

	/**
	 * POST /speed/results.
	 *
	 * @param \WP_REST_Request $request Request.
	 * @return \WP_REST_Response|\WP_Error
	 */
	public function create_item( \WP_REST_Request $request ) {
		$url = (string) $request->get_param( 'url' );
		if ( ! $this->policy->allowed( $url ) ) {
			return new \WP_Error(
				'accessus_rest_speed_page',
				$this->policy->any_page()
					? __( 'Only pages on this site can be checked.', 'accessus' )
					: __( 'Accessus checks the speed of the home page.', 'accessus' ),
				array( 'status' => 403 )
			);
		}

		$check = $this->store->add( $url, Result::metrics( $request->get_param( 'metrics' ) ), Result::audits( $request->get_param( 'audits' ) ), $this->policy->history() );
		if ( null === $check ) {
			return new \WP_Error(
				'accessus_rest_speed_failed',
				__( 'The check could not be saved.', 'accessus' ),
				array( 'status' => 500 )
			);
		}
		return new \WP_REST_Response( self::item( $check ), 201 );
	}

	/**
	 * A check as the API gives it: its time in RFC 3339.
	 *
	 * @param array<string, mixed> $check Check (Speed\Store).
	 * @return array<string, mixed>
	 */
	public static function item( array $check ): array {
		$check['measured_at'] = Dates::to_rfc3339( (string) ( $check['measured_at'] ?? '' ) );
		return $check;
	}
}
