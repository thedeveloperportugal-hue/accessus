<?php
/**
 * REST: dismissals.
 *
 * @package Accessus
 */

namespace Accessus\Rest;

use Accessus\Capabilities;
use Accessus\Dismissals\DismissalException;
use Accessus\Dismissals\Policy;
use Accessus\Dismissals\Rules;
use Accessus\Dismissals\Service;
use Accessus\Repository\DismissalRepository;

/**
 * Dismissals (M1-17):
 *
 * - POST /issues/{id}/dismiss: one issue on its page (accessus_dismiss_any, or
 *   accessus_dismiss_own on the user's own posts).
 * - POST /groups/{id}/dismiss: a group on every page (accessus_dismiss_sitewide).
 * - POST /dismissals/{id}/reopen: end one; needs what dismissing it needed.
 * - GET /dismissals and GET /dismissals/{id}: accessus_view_reports.
 *
 * The comment is plain text: tags are stripped, and clients render it as text.
 */
final class DismissalsController extends Controller {

	/**
	 * Dismissing and reopening.
	 *
	 * @var Service
	 */
	private $service;

	/**
	 * Dismissal storage, for lists.
	 *
	 * @var DismissalRepository
	 */
	private $dismissals;

	/**
	 * Permissions.
	 *
	 * @var Policy
	 */
	private $policy;

	/**
	 * Constructor.
	 *
	 * @param Service             $service    Dismissing and reopening.
	 * @param DismissalRepository $dismissals Dismissal storage.
	 * @param Policy              $policy     Permissions.
	 */
	public function __construct( Service $service, DismissalRepository $dismissals, Policy $policy ) {
		$this->service    = $service;
		$this->dismissals = $dismissals;
		$this->policy     = $policy;
	}

	/**
	 * Register routes.
	 *
	 * @return void
	 */
	public function register_routes(): void {
		$id = function ( string $description ): array {
			return $this->arg(
				array(
					'description' => $description,
					'type'        => 'integer',
					'minimum'     => 1,
					'required'    => true,
				)
			);
		};

		register_rest_route(
			self::NAMESPACE,
			'/issues/(?P<id>\d+)/dismiss',
			array(
				'methods'             => 'POST',
				'callback'            => $this->guard( array( $this, 'dismiss_issue' ) ),
				'permission_callback' => array( $this, 'may_dismiss' ),
				'args'                => array_merge( array( 'id' => $id( __( 'Issue ID.', 'accessus' ) ) ), $this->dismiss_args() ),
			)
		);

		register_rest_route(
			self::NAMESPACE,
			'/groups/(?P<id>\d+)/dismiss',
			array(
				'methods'             => 'POST',
				'callback'            => $this->guard( array( $this, 'dismiss_group' ) ),
				'permission_callback' => $this->require_capability( Capabilities::DISMISS_SITEWIDE ),
				'args'                => array_merge( array( 'id' => $id( __( 'Group ID.', 'accessus' ) ) ), $this->dismiss_args() ),
			)
		);

		register_rest_route(
			self::NAMESPACE,
			'/dismissals/(?P<id>\d+)/reopen',
			array(
				'methods'             => 'POST',
				'callback'            => $this->guard( array( $this, 'reopen' ) ),
				'permission_callback' => array( $this, 'may_dismiss' ),
				'args'                => array( 'id' => $id( __( 'Dismissal ID.', 'accessus' ) ) ),
			)
		);

		register_rest_route(
			self::NAMESPACE,
			'/dismissals',
			array(
				'methods'             => 'GET',
				'callback'            => $this->guard( array( $this, 'get_items' ) ),
				'permission_callback' => $this->require_capability( Capabilities::VIEW_REPORTS ),
				'args'                => $this->collection_args(),
			)
		);

		register_rest_route(
			self::NAMESPACE,
			'/dismissals/(?P<id>\d+)',
			array(
				'methods'             => 'GET',
				'callback'            => $this->guard( array( $this, 'get_item' ) ),
				'permission_callback' => $this->require_capability( Capabilities::VIEW_REPORTS ),
				'args'                => array( 'id' => $id( __( 'Dismissal ID.', 'accessus' ) ) ),
			)
		);
	}

	/**
	 * Arguments for dismissing.
	 *
	 * @return array<string, array<string, mixed>>
	 */
	private function dismiss_args(): array {
		return array(
			'reason'  => $this->arg(
				array(
					'description' => __( 'Why: confirmed_accessible, false_positive, not_applicable, or remediated_pending (fixed; reopens if the next scan still finds it).', 'accessus' ),
					'type'        => 'string',
					'enum'        => Rules::REASONS,
					'required'    => true,
				)
			),
			'comment' => $this->arg(
				array(
					'description' => __( 'Optional note, plain text.', 'accessus' ),
					'type'        => 'string',
					'maxLength'   => Service::MAX_COMMENT,
					'default'     => '',
				)
			),
		);
	}

	/**
	 * Arguments for GET /dismissals.
	 *
	 * @return array<string, array<string, mixed>>
	 */
	public function collection_args(): array {
		return array_merge(
			$this->pagination_args(),
			array(
				'active'      => $this->arg(
					array(
						'description' => __( 'true for dismissals in force, false for reopened ones.', 'accessus' ),
						'type'        => 'boolean',
					)
				),
				'scope'       => $this->arg(
					array(
						'description' => __( 'page or sitewide.', 'accessus' ),
						'type'        => 'string',
						'enum'        => array( 'page', 'sitewide' ),
					)
				),
				'url_id'      => $this->arg(
					array(
						'description' => __( 'Only page dismissals on this URL.', 'accessus' ),
						'type'        => 'integer',
						'minimum'     => 1,
					)
				),
				'fingerprint' => $this->arg(
					array(
						'description' => __( 'Issue fingerprint.', 'accessus' ),
						'type'        => 'string',
						'pattern'     => '^[a-f0-9]{64}$',
					)
				),
				'reason'      => $this->arg(
					array(
						'description' => __( 'Reason.', 'accessus' ),
						'type'        => 'string',
						'enum'        => Rules::REASONS,
					)
				),
				'user_id'     => $this->arg(
					array(
						'description' => __( 'Who dismissed.', 'accessus' ),
						'type'        => 'integer',
						'minimum'     => 1,
					)
				),
			)
		);
	}

	/**
	 * Route permission for dismissing and reopening: logged in with any
	 * dismiss capability. The callbacks check the page or scope.
	 *
	 * @return true|\WP_Error
	 */
	public function may_dismiss() {
		if ( $this->policy->may_dismiss_something( get_current_user_id() ) ) {
			return true;
		}
		if ( ! is_user_logged_in() ) {
			return new \WP_Error( 'accessus_rest_unauthorized', __( 'You must be logged in to do that.', 'accessus' ), array( 'status' => 401 ) );
		}
		return new \WP_Error( 'accessus_rest_forbidden', __( 'Sorry, you are not allowed to do that.', 'accessus' ), array( 'status' => 403 ) );
	}

	/**
	 * POST /issues/{id}/dismiss.
	 *
	 * @param \WP_REST_Request $request Request.
	 * @return \WP_REST_Response|\WP_Error
	 */
	public function dismiss_issue( \WP_REST_Request $request ) {
		return $this->respond(
			function () use ( $request ): array {
				return $this->service->dismiss_issue( (int) $request->get_param( 'id' ), (string) $request->get_param( 'reason' ), self::comment( $request ), get_current_user_id() );
			},
			201
		);
	}

	/**
	 * POST /groups/{id}/dismiss.
	 *
	 * @param \WP_REST_Request $request Request.
	 * @return \WP_REST_Response|\WP_Error
	 */
	public function dismiss_group( \WP_REST_Request $request ) {
		return $this->respond(
			function () use ( $request ): array {
				return $this->service->dismiss_group( (int) $request->get_param( 'id' ), (string) $request->get_param( 'reason' ), self::comment( $request ), get_current_user_id() );
			},
			201
		);
	}

	/**
	 * POST /dismissals/{id}/reopen.
	 *
	 * @param \WP_REST_Request $request Request.
	 * @return \WP_REST_Response|\WP_Error
	 */
	public function reopen( \WP_REST_Request $request ) {
		return $this->respond(
			function () use ( $request ): array {
				return $this->service->reopen( (int) $request->get_param( 'id' ), get_current_user_id() );
			},
			200
		);
	}

	/**
	 * GET /dismissals.
	 *
	 * @param \WP_REST_Request $request Request.
	 * @return \WP_REST_Response
	 */
	public function get_items( \WP_REST_Request $request ): \WP_REST_Response {
		$filters = array();
		foreach ( array( 'scope', 'url_id', 'fingerprint', 'reason', 'user_id' ) as $filter ) {
			if ( null !== $request->get_param( $filter ) ) {
				$filters[ $filter ] = $request->get_param( $filter );
			}
		}
		if ( null !== $request->get_param( 'active' ) ) {
			$filters[ DismissalRepository::ACTIVE ] = (bool) $request->get_param( 'active' );
		}

		$per_page = (int) $request->get_param( 'per_page' );
		$rows     = $this->dismissals->paginate( $filters, (int) $request->get_param( 'page' ), $per_page, 'id', 'DESC' );
		return $this->collection_response(
			array_map( array( self::class, 'prepare_item' ), $rows ),
			$this->dismissals->count( $filters ),
			$per_page
		);
	}

	/**
	 * GET /dismissals/{id}.
	 *
	 * @param \WP_REST_Request $request Request.
	 * @return \WP_REST_Response|\WP_Error
	 */
	public function get_item( \WP_REST_Request $request ) {
		$row = $this->dismissals->find( (int) $request->get_param( 'id' ) );
		return null === $row ? $this->not_found() : new \WP_REST_Response( self::prepare_item( $row ), 200 );
	}

	/**
	 * Run a service call and shape its result.
	 *
	 * @param callable $call   Returns {dismissal, issues}.
	 * @param int      $status HTTP status on success.
	 * @return \WP_REST_Response|\WP_Error
	 */
	private function respond( callable $call, int $status ) {
		try {
			$result = $call();
		} catch ( DismissalException $e ) {
			return new \WP_Error( $e->error_code(), $e->getMessage(), array( 'status' => $e->status() ) );
		}
		return new \WP_REST_Response(
			array(
				'dismissal' => self::prepare_item( $result['dismissal'] ),
				'issues'    => (int) $result['issues'],
			),
			$status
		);
	}

	/**
	 * The comment as plain text.
	 *
	 * @param \WP_REST_Request $request Request.
	 * @return string
	 */
	private static function comment( \WP_REST_Request $request ): string {
		return sanitize_textarea_field( (string) $request->get_param( 'comment' ) );
	}

	/**
	 * Shape a database row for the API.
	 *
	 * @param array<string, mixed> $row Dismissal row.
	 * @return array<string, mixed>
	 */
	public static function prepare_item( array $row ): array {
		return array(
			'id'            => (int) $row['id'],
			'fingerprint'   => (string) $row['fingerprint'],
			'scope'         => (string) $row['scope'],
			'url_id'        => (int) $row['url_id'],
			'rule_id'       => (string) ( $row['rule_id'] ?? '' ),
			'reason'        => (string) $row['reason'],
			'comment'       => (string) $row['comment'],
			'user_id'       => (int) $row['user_id'],
			'created_at'    => Dates::to_rfc3339( $row['created_at'] ?? null ),
			'active'        => null === ( $row['reopened_at'] ?? null ),
			'reopened_at'   => Dates::to_rfc3339( $row['reopened_at'] ?? null ),
			'reopened_by'   => (int) ( $row['reopened_by'] ?? 0 ),
			'reopen_reason' => (string) ( $row['reopen_reason'] ?? '' ),
		);
	}
}
