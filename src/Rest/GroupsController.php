<?php
/**
 * REST: template-level issue groups.
 *
 * @package Accessus
 */

namespace Accessus\Rest;

use Accessus\Capabilities;
use Accessus\Repository\IssueGroupRepository;

/**
 * GET /groups and GET /groups/{id}: issues found once across many pages
 * (M1-16). A group's issues are GET /issues?group_id={id}. Requires
 * accessus_view_reports.
 *
 * The snippet field is raw HTML from a page; clients must render it as text.
 */
final class GroupsController extends Controller {

	/**
	 * Group storage.
	 *
	 * @var IssueGroupRepository
	 */
	private $groups;

	/**
	 * Constructor.
	 *
	 * @param IssueGroupRepository $groups Group storage.
	 */
	public function __construct( IssueGroupRepository $groups ) {
		$this->groups = $groups;
	}

	/**
	 * Register routes.
	 *
	 * @return void
	 */
	public function register_routes(): void {
		register_rest_route(
			self::NAMESPACE,
			'/groups',
			array(
				'methods'             => 'GET',
				'callback'            => $this->guard( array( $this, 'get_items' ) ),
				'permission_callback' => $this->require_capability( Capabilities::VIEW_REPORTS ),
				'args'                => $this->collection_args(),
			)
		);

		register_rest_route(
			self::NAMESPACE,
			'/groups/(?P<id>\d+)',
			array(
				'methods'             => 'GET',
				'callback'            => $this->guard( array( $this, 'get_item' ) ),
				'permission_callback' => $this->require_capability( Capabilities::VIEW_REPORTS ),
				'args'                => array(
					'id' => $this->arg(
						array(
							'description' => __( 'Group ID.', 'accessus' ),
							'type'        => 'integer',
							'minimum'     => 1,
							'required'    => true,
						)
					),
				),
			)
		);
	}

	/**
	 * Arguments for GET /groups.
	 *
	 * @return array<string, array<string, mixed>>
	 */
	public function collection_args(): array {
		return array_merge(
			$this->pagination_args(),
			array(
				'state'    => $this->arg(
					array(
						'description' => __( 'open: on at least one page; dismissed: dismissed everywhere it is; resolved: on no page.', 'accessus' ),
						'type'        => 'string',
						'enum'        => array( 'open', 'dismissed', 'resolved' ),
					)
				),
				'scope'    => $this->arg(
					array(
						'description' => __( 'Group scope.', 'accessus' ),
						'type'        => 'string',
						'enum'        => array( 'page', 'template' ),
					)
				),
				'rule_id'  => $this->arg(
					array(
						'description' => __( 'Rule ID.', 'accessus' ),
						'type'        => 'string',
						'pattern'     => '^[a-z0-9_-]{1,64}$',
					)
				),
				'landmark' => $this->arg(
					array(
						'description' => __( 'Landmark role the issue is in, e.g. contentinfo for the footer.', 'accessus' ),
						'type'        => 'string',
						'pattern'     => '^[a-z]{0,32}$',
					)
				),
				'orderby'  => $this->arg(
					array(
						'description' => __( 'Sort field.', 'accessus' ),
						'type'        => 'string',
						'enum'        => array( 'id', 'page_count', 'last_seen', 'first_seen', 'rule_id' ),
						'default'     => 'page_count',
					)
				),
				'order'    => $this->arg(
					array(
						'description' => __( 'Sort direction.', 'accessus' ),
						'type'        => 'string',
						'enum'        => array( 'asc', 'desc' ),
						'default'     => 'desc',
					)
				),
			)
		);
	}

	/**
	 * GET /groups.
	 *
	 * @param \WP_REST_Request $request Request.
	 * @return \WP_REST_Response
	 */
	public function get_items( \WP_REST_Request $request ): \WP_REST_Response {
		$filters = array();
		foreach ( array( 'state', 'scope', 'rule_id', 'landmark' ) as $filter ) {
			if ( null !== $request->get_param( $filter ) ) {
				$filters[ $filter ] = $request->get_param( $filter );
			}
		}

		$per_page = (int) $request->get_param( 'per_page' );
		$rows     = $this->groups->paginate(
			$filters,
			(int) $request->get_param( 'page' ),
			$per_page,
			(string) $request->get_param( 'orderby' ),
			(string) $request->get_param( 'order' )
		);

		return $this->collection_response(
			array_map( array( self::class, 'prepare_item' ), $rows ),
			$this->groups->count( $filters ),
			$per_page
		);
	}

	/**
	 * GET /groups/{id}.
	 *
	 * @param \WP_REST_Request $request Request.
	 * @return \WP_REST_Response|\WP_Error
	 */
	public function get_item( \WP_REST_Request $request ) {
		$row = $this->groups->find( (int) $request->get_param( 'id' ) );
		if ( null === $row ) {
			return $this->not_found();
		}
		return new \WP_REST_Response( self::prepare_item( $row ), 200 );
	}

	/**
	 * Shape a database row for the API.
	 *
	 * @param array<string, mixed> $row Group row.
	 * @return array<string, mixed>
	 */
	public static function prepare_item( array $row ): array {
		return array(
			'id'          => (int) $row['id'],
			'fingerprint' => (string) $row['fingerprint'],
			'rule_id'     => (string) $row['rule_id'],
			'scope'       => (string) $row['scope'],
			'state'       => (string) $row['state'],
			'severity'    => (int) ( $row['severity'] ?? 4 ),
			'type'        => (string) ( $row['type'] ?? 'violation' ),
			'page_count'  => (int) $row['page_count'],
			'landmark'    => (string) $row['landmark'],
			'snippet'     => (string) $row['snippet'],
			'first_seen'  => Dates::to_rfc3339( $row['first_seen'] ?? null ),
			'last_seen'   => Dates::to_rfc3339( $row['last_seen'] ?? null ),
		);
	}
}
