<?php
/**
 * REST: full-site scan runs.
 *
 * @package Accessus
 */

namespace Accessus\Rest;

use Accessus\Capabilities;
use Accessus\Queue\RunService;
use Accessus\Repository\ScanRunRepository;
use Accessus\Scan\Isolation;
use Accessus\Scan\ScanMode;
use Accessus\Scan\ScanToken;

/**
 * The server side of the browser queue (M1-12):
 *
 * - POST /runs: start a run over the URL inventory (409 with the active run if
 *   there is one; other browsers join it by claiming)
 * - GET /runs, GET /runs/{id}: runs and their stats
 * - POST /runs/{id}/claim: lease URLs, with ready scan URLs
 * - POST /runs/{id}/report: close a leased URL (results go to POST /scan/results)
 * - POST /runs/{id}/retry: queue failed URLs again (all, or by error)
 * - POST /runs/{id}/pause, /resume, /cancel
 */
final class RunsController extends Controller {

	/**
	 * Run rules.
	 *
	 * @var RunService
	 */
	private $service;

	/**
	 * Runs, for listing.
	 *
	 * @var ScanRunRepository
	 */
	private $runs;

	/**
	 * Scan tokens for claimed URLs.
	 *
	 * @var ScanToken
	 */
	private $tokens;

	/**
	 * Constructor.
	 *
	 * @param RunService        $service Run rules.
	 * @param ScanRunRepository $runs    Runs.
	 * @param ScanToken         $tokens  Scan tokens.
	 */
	public function __construct( RunService $service, ScanRunRepository $runs, ScanToken $tokens ) {
		$this->service = $service;
		$this->runs    = $runs;
		$this->tokens  = $tokens;
	}

	/**
	 * Register routes.
	 *
	 * @return void
	 */
	public function register_routes(): void {
		$id = array(
			'id' => $this->arg(
				array(
					'description' => __( 'Run ID.', 'accessus' ),
					'type'        => 'integer',
					'minimum'     => 1,
					'required'    => true,
				)
			),
		);

		register_rest_route(
			self::NAMESPACE,
			'/runs',
			array(
				'methods'             => 'POST',
				'callback'            => $this->guard( array( $this, 'create_item' ) ),
				'permission_callback' => $this->require_capability( Capabilities::RUN_SCANS ),
				'args'                => array(
					'mode'        => $this->arg(
						array(
							'description' => __( 'incremental: URLs never scanned, failed, changed since (the post or the site template), or scanned too long ago; full: every URL.', 'accessus' ),
							'type'        => 'string',
							'enum'        => RunService::MODES,
							'default'     => 'incremental',
						)
					),
					'throttle_ms' => $this->arg(
						array(
							'description' => __( 'Time between page loads, across all browsers scanning, in milliseconds.', 'accessus' ),
							'type'        => 'integer',
							'minimum'     => 0,
							'maximum'     => 60000,
							'default'     => RunService::THROTTLE_MS,
						)
					),
				),
			)
		);
		register_rest_route(
			self::NAMESPACE,
			'/runs',
			array(
				'methods'             => 'GET',
				'callback'            => $this->guard( array( $this, 'get_items' ) ),
				'permission_callback' => $this->require_capability( Capabilities::VIEW_REPORTS ),
				'args'                => array_merge(
					$this->pagination_args(),
					array(
						'state' => $this->arg(
							array(
								'description' => __( 'Run state.', 'accessus' ),
								'type'        => 'string',
								'enum'        => array( 'running', 'paused', 'done', 'cancelled' ),
							)
						),
					)
				),
			)
		);
		register_rest_route(
			self::NAMESPACE,
			'/runs/(?P<id>\d+)',
			array(
				'methods'             => 'GET',
				'callback'            => $this->guard( array( $this, 'get_item' ) ),
				'permission_callback' => $this->require_capability( Capabilities::VIEW_REPORTS ),
				'args'                => $id,
			)
		);
		register_rest_route(
			self::NAMESPACE,
			'/runs/(?P<id>\d+)/claim',
			array(
				'methods'             => 'POST',
				'callback'            => $this->guard( array( $this, 'claim' ) ),
				'permission_callback' => $this->require_capability( Capabilities::RUN_SCANS ),
				'args'                => array_merge(
					$id,
					array(
						'count'     => $this->arg(
							array(
								'description' => __( 'Most URLs to lease.', 'accessus' ),
								'type'        => 'integer',
								'minimum'     => 1,
								'maximum'     => 10,
								'default'     => 2,
							)
						),
						'lease'     => $this->arg(
							array(
								'description' => __( 'Lease length in seconds; URLs not reported in time go back to the queue.', 'accessus' ),
								'type'        => 'integer',
								'minimum'     => 10,
								'maximum'     => 600,
								'default'     => RunService::LEASE,
							)
						),
						'isolation' => $this->arg(
							array(
								'description' => __( 'How the scanning page is cross-origin isolated, so the scan URLs match it.', 'accessus' ),
								'type'        => 'string',
								'enum'        => Isolation::all(),
								'default'     => Isolation::NONE,
							)
						),
					)
				),
			)
		);
		register_rest_route(
			self::NAMESPACE,
			'/runs/(?P<id>\d+)/report',
			array(
				'methods'             => 'POST',
				'callback'            => $this->guard( array( $this, 'report' ) ),
				'permission_callback' => $this->require_capability( Capabilities::RUN_SCANS ),
				'args'                => array_merge(
					$id,
					array(
						'queue_id'    => $this->arg(
							array(
								'description' => __( 'Queue item from the claim.', 'accessus' ),
								'type'        => 'integer',
								'minimum'     => 1,
								'required'    => true,
							)
						),
						'lease'       => $this->arg(
							array(
								'description' => __( 'Lease token from the claim.', 'accessus' ),
								'type'        => 'string',
								'pattern'     => '^[a-f0-9]{32}$',
								'required'    => true,
							)
						),
						'outcome'     => $this->arg(
							array(
								'description' => __( 'ok: scanned and results sent; error: could not be scanned.', 'accessus' ),
								'type'        => 'string',
								'enum'        => array( 'ok', 'error' ),
								'required'    => true,
							)
						),
						'error'       => $this->arg(
							array(
								'description' => __( 'Why it could not be scanned, e.g. frame_blocked, timeout, redirected, http_404.', 'accessus' ),
								'type'        => 'string',
								'maxLength'   => 255,
								'default'     => '',
							)
						),
						'final'       => $this->arg(
							array(
								'description' => __( 'Don’t retry the error: retrying can’t help (a redirect, a missing page, blocked framing).', 'accessus' ),
								'type'        => 'boolean',
								'default'     => false,
							)
						),
						'duration_ms' => $this->arg(
							array(
								'description' => __( 'How long the browser took for the page, in milliseconds.', 'accessus' ),
								'type'        => 'integer',
								'minimum'     => 0,
								'maximum'     => 600000,
							)
						),
						'response_ms' => $this->arg(
							array(
								'description' => __( 'How long the server took to answer the page request, in milliseconds.', 'accessus' ),
								'type'        => 'integer',
								'minimum'     => 0,
								'maximum'     => 600000,
							)
						),
					)
				),
			)
		);
		register_rest_route(
			self::NAMESPACE,
			'/runs/(?P<id>\d+)/retry',
			array(
				'methods'             => 'POST',
				'callback'            => $this->guard( array( $this, 'retry' ) ),
				'permission_callback' => $this->require_capability( Capabilities::RUN_SCANS ),
				'args'                => array_merge(
					$id,
					array(
						'errors' => $this->arg(
							array(
								'description' => __( 'Errors to retry, e.g. ["frame_blocked"]; empty for every failed URL.', 'accessus' ),
								'type'        => 'array',
								'maxItems'    => 20,
								'items'       => array(
									'type'      => 'string',
									'maxLength' => 255,
								),
								'default'     => array(),
							)
						),
					)
				),
			)
		);
		foreach ( array( 'pause', 'resume', 'cancel' ) as $action ) {
			register_rest_route(
				self::NAMESPACE,
				'/runs/(?P<id>\d+)/' . $action,
				array(
					'methods'             => 'POST',
					'callback'            => $this->guard(
						function ( \WP_REST_Request $request ) use ( $action ) {
							return $this->control( $request, $action );
						}
					),
					'permission_callback' => $this->require_capability( Capabilities::RUN_SCANS ),
					'args'                => $id,
				)
			);
		}
	}

	/**
	 * POST /runs.
	 *
	 * @param \WP_REST_Request $request Request.
	 * @return \WP_REST_Response|\WP_Error
	 */
	public function create_item( \WP_REST_Request $request ) {
		$started = $this->service->start( (string) $request->get_param( 'mode' ), get_current_user_id(), (int) $request->get_param( 'throttle_ms' ) );
		$stats   = empty( $started['run'] ) ? null : $this->service->stats( (int) $started['run']['id'] );
		if ( ! $started['created'] ) {
			return new \WP_Error(
				'accessus_rest_run_in_progress',
				__( 'A scan is already in progress. Join it instead of starting another.', 'accessus' ),
				array(
					'status' => 409,
					'run'    => $stats,
				)
			);
		}
		return new \WP_REST_Response( $stats, 201 );
	}

	/**
	 * GET /runs.
	 *
	 * @param \WP_REST_Request $request Request.
	 * @return \WP_REST_Response
	 */
	public function get_items( \WP_REST_Request $request ): \WP_REST_Response {
		$filters = null === $request->get_param( 'state' ) ? array() : array( 'state' => $request->get_param( 'state' ) );
		$per     = (int) $request->get_param( 'per_page' );
		$rows    = $this->runs->paginate( $filters, (int) $request->get_param( 'page' ), $per, 'id', 'DESC' );
		$items   = array();
		foreach ( $rows as $row ) {
			$items[] = $this->service->stats( (int) $row['id'] );
		}
		return $this->collection_response( $items, $this->runs->count( $filters ), $per );
	}

	/**
	 * GET /runs/{id}.
	 *
	 * @param \WP_REST_Request $request Request.
	 * @return \WP_REST_Response|\WP_Error
	 */
	public function get_item( \WP_REST_Request $request ) {
		$stats = $this->service->stats( (int) $request->get_param( 'id' ) );
		return null === $stats ? $this->not_found() : new \WP_REST_Response( $stats, 200 );
	}

	/**
	 * POST /runs/{id}/claim. 429 with Retry-After when the throttle says wait.
	 *
	 * @param \WP_REST_Request $request Request.
	 * @return \WP_REST_Response|\WP_Error
	 */
	public function claim( \WP_REST_Request $request ) {
		$run_id = (int) $request->get_param( 'id' );
		$claim  = $this->service->claim( $run_id, (int) $request->get_param( 'count' ), (int) $request->get_param( 'lease' ) );
		if ( 'missing' === $claim['state'] ) {
			return $this->not_found();
		}

		$isolation = Isolation::from( $request->get_param( 'isolation' ) );
		$user      = get_current_user_id();
		$items     = array();
		foreach ( $claim['items'] as $item ) {
			$url     = (string) $item['url'];
			$items[] = array(
				'queue_id'    => (int) $item['id'],
				'url_id'      => (int) $item['url_id'],
				'url'         => $url,
				'source'      => (string) ( $item['source'] ?? '' ),
				'scan_url'    => ScanMode::scan_url( $url, $this->tokens->mint( $url, $user ), $isolation ),
				'attempt'     => (int) $item['attempts'],
				'lease_until' => Dates::to_rfc3339( (string) $item['lease_until'] ),
			);
		}

		$response = new \WP_REST_Response(
			array(
				'state'       => $claim['state'],
				'lease'       => $claim['lease'],
				'items'       => $items,
				'retry_after' => $claim['retry_after'],
			),
			empty( $items ) && 'running' === $claim['state'] && $claim['retry_after'] > 0 ? 429 : 200
		);
		if ( $claim['retry_after'] > 0 ) {
			$response->header( 'Retry-After', (string) $claim['retry_after'] );
		}
		return $response;
	}

	/**
	 * POST /runs/{id}/report.
	 *
	 * @param \WP_REST_Request $request Request.
	 * @return \WP_REST_Response|\WP_Error
	 */
	public function report( \WP_REST_Request $request ) {
		$run_id = (int) $request->get_param( 'id' );
		$result = $this->service->report(
			$run_id,
			(int) $request->get_param( 'queue_id' ),
			(string) $request->get_param( 'lease' ),
			'ok' === $request->get_param( 'outcome' ),
			(string) $request->get_param( 'error' ),
			(bool) $request->get_param( 'final' ),
			array_map( 'intval', array_filter( array_intersect_key( $request->get_params(), array_flip( array( 'duration_ms', 'response_ms' ) ) ), 'is_numeric' ) )
		);
		if ( 'lease_lost' === $result ) {
			return new \WP_Error(
				'accessus_rest_lease_lost',
				__( 'This URL is no longer leased to you: the lease expired and it went back to the queue.', 'accessus' ),
				array( 'status' => 409 )
			);
		}
		return new \WP_REST_Response(
			array(
				'result' => $result,
				'run'    => $this->service->stats( $run_id ),
			),
			200
		);
	}

	/**
	 * POST /runs/{id}/retry.
	 *
	 * @param \WP_REST_Request $request Request.
	 * @return \WP_REST_Response|\WP_Error
	 */
	public function retry( \WP_REST_Request $request ) {
		$run_id = (int) $request->get_param( 'id' );
		if ( null === $this->service->stats( $run_id ) ) {
			return $this->not_found();
		}
		$queued = $this->service->retry( $run_id, array_map( 'strval', (array) $request->get_param( 'errors' ) ) );
		if ( null === $queued ) {
			return new \WP_Error(
				'accessus_rest_invalid_run_state',
				__( 'A cancelled run can’t be retried. Start a new one.', 'accessus' ),
				array( 'status' => 409 )
			);
		}
		return new \WP_REST_Response(
			array(
				'queued' => $queued,
				'run'    => $this->service->stats( $run_id ),
			),
			200
		);
	}

	/**
	 * POST /runs/{id}/pause, /resume, /cancel.
	 *
	 * @param \WP_REST_Request $request Request.
	 * @param string           $action  Action.
	 * @return \WP_REST_Response|\WP_Error
	 */
	public function control( \WP_REST_Request $request, string $action ) {
		$run_id = (int) $request->get_param( 'id' );
		if ( null === $this->service->stats( $run_id ) ) {
			return $this->not_found();
		}
		if ( ! $this->service->control( $run_id, $action ) ) {
			return new \WP_Error(
				'accessus_rest_invalid_run_state',
				/* translators: %s: pause, resume or cancel. */
				sprintf( __( 'This run can’t %s now.', 'accessus' ), $action ),
				array( 'status' => 409 )
			);
		}
		return new \WP_REST_Response( $this->service->stats( $run_id ), 200 );
	}
}
