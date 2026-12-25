<?php
/**
 * REST: issues.
 *
 * @package Accessus
 */

namespace Accessus\Rest;

use Accessus\Capabilities;
use Accessus\Fixes\Registry;
use Accessus\Repository\IssueRepository;
use Accessus\Repository\UrlRepository;
use Accessus\Scan\PreviewAccess;

/**
 * GET /issues and GET /issues/{id}. Requires accessus_view_reports.
 *
 * The snippet field is the raw HTML found on the page. Clients must render it
 * as text, never as HTML. A draft preview's issues are unpublished content:
 * only people who can edit the post see them (M1-24); for others the URL
 * has no issues and its issues are 404.
 */
final class IssuesController extends Controller {

	/**
	 * Issue storage.
	 *
	 * @var IssueRepository
	 */
	private $issues;

	/**
	 * URL storage, to tell draft previews apart.
	 *
	 * @var UrlRepository
	 */
	private $urls;

	/**
	 * Constructor.
	 *
	 * @param IssueRepository $issues Issue storage.
	 * @param UrlRepository   $urls   URL storage.
	 */
	public function __construct( IssueRepository $issues, UrlRepository $urls ) {
		$this->issues = $issues;
		$this->urls   = $urls;
	}

	/**
	 * Whether the current user may see the issues of a URL: a draft preview's
	 * only with permission to edit the post (Scan\PreviewAccess::can_view()).
	 *
	 * @param int $url_id URL ID.
	 * @return bool
	 */
	private function may_see_url( int $url_id ): bool {
		$url = $this->urls->find( $url_id );
		return null === $url || PreviewAccess::can_view( $url );
	}

	/**
	 * Register routes.
	 *
	 * @return void
	 */
	public function register_routes(): void {
		register_rest_route(
			self::NAMESPACE,
			'/issues',
			array(
				'methods'             => 'GET',
				'callback'            => $this->guard( array( $this, 'get_items' ) ),
				'permission_callback' => $this->require_capability( Capabilities::VIEW_REPORTS ),
				'args'                => $this->collection_args(),
			)
		);

		register_rest_route(
			self::NAMESPACE,
			'/issues/(?P<id>\d+)',
			array(
				'methods'             => 'GET',
				'callback'            => $this->guard( array( $this, 'get_item' ) ),
				'permission_callback' => $this->require_capability( Capabilities::VIEW_REPORTS ),
				'args'                => array(
					'id' => $this->arg(
						array(
							'description' => __( 'Issue ID.', 'accessus' ),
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
	 * Arguments for GET /issues.
	 *
	 * @return array<string, array<string, mixed>>
	 */
	public function collection_args(): array {
		return array_merge(
			$this->pagination_args(),
			array(
				'url_id'     => $this->arg(
					array(
						'description' => __( 'Only issues on this URL.', 'accessus' ),
						'type'        => 'integer',
						'minimum'     => 1,
					)
				),
				'group_id'   => $this->arg(
					array(
						'description' => __( 'Only issues in this template-level group (GET /groups).', 'accessus' ),
						'type'        => 'integer',
						'minimum'     => 1,
					)
				),
				'state'      => $this->arg(
					array(
						'description' => __( 'Issue state. Preliminary issues (found by Accessus Pro’s background checks, not yet confirmed by a scan) are only listed when asked for.', 'accessus' ),
						'type'        => 'string',
						'enum'        => array( 'open', 'dismissed', 'resolved', 'preliminary' ),
					)
				),
				'rule_id'    => $this->arg(
					array(
						'description' => __( 'Rule ID.', 'accessus' ),
						'type'        => 'string',
						'pattern'     => '^[a-z0-9_-]{1,64}$',
					)
				),
				'severity'   => $this->arg(
					array(
						'description' => __( 'Severity: 1 critical, 2 high, 3 medium, 4 low.', 'accessus' ),
						'type'        => 'integer',
						'minimum'     => 1,
						'maximum'     => 4,
					)
				),
				'viewport'   => $this->arg(
					array(
						'description' => __( 'Viewport the issue was found in.', 'accessus' ),
						'type'        => 'string',
						'enum'        => array( 'desktop', 'mobile' ),
					)
				),
				'type'       => $this->arg(
					array(
						'description' => __( 'Issue type: a violation, or something a person needs to review.', 'accessus' ),
						'type'        => 'string',
						'enum'        => array( 'violation', 'needs-review' ),
					)
				),
				'confidence' => $this->arg(
					array(
						'description' => __( 'How sure the check is: definite, likely, or manual (a person must decide).', 'accessus' ),
						'type'        => 'string',
						'enum'        => array( 'definite', 'likely', 'manual' ),
					)
				),
				'orderby'    => $this->arg(
					array(
						'description' => __( 'Sort field.', 'accessus' ),
						'type'        => 'string',
						'enum'        => array( 'id', 'severity', 'last_seen', 'first_seen', 'rule_id' ),
						'default'     => 'id',
					)
				),
				'order'      => $this->arg(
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
	 * GET /issues.
	 *
	 * @param \WP_REST_Request $request Request.
	 * @return \WP_REST_Response
	 */
	public function get_items( \WP_REST_Request $request ): \WP_REST_Response {
		$filters = array();
		foreach ( array( 'url_id', 'group_id', 'state', 'rule_id', 'severity', 'viewport', 'type', 'confidence' ) as $filter ) {
			if ( null !== $request->get_param( $filter ) ) {
				$filters[ $filter ] = $request->get_param( $filter );
			}
		}
		// Site-wide lists leave out draft previews; one URL's issues are all
		// shown, a preview's to people who can edit the post.
		if ( ! isset( $filters['url_id'] ) ) {
			$filters[ IssueRepository::PUBLIC_ONLY ] = true;
		} elseif ( ! $this->may_see_url( (int) $filters['url_id'] ) ) {
			return $this->collection_response( array(), 0, (int) $request->get_param( 'per_page' ) );
		}

		$per_page = (int) $request->get_param( 'per_page' );
		$rows     = $this->issues->paginate(
			$filters,
			(int) $request->get_param( 'page' ),
			$per_page,
			(string) $request->get_param( 'orderby' ),
			(string) $request->get_param( 'order' )
		);

		return $this->collection_response(
			array_map( array( self::class, 'prepare_item' ), $rows ),
			$this->issues->count( $filters ),
			$per_page
		);
	}

	/**
	 * GET /issues/{id}.
	 *
	 * @param \WP_REST_Request $request Request.
	 * @return \WP_REST_Response|\WP_Error
	 */
	public function get_item( \WP_REST_Request $request ) {
		$row = $this->issues->find( (int) $request->get_param( 'id' ) );
		if ( null === $row || ! $this->may_see_url( (int) $row['url_id'] ) ) {
			return $this->not_found();
		}
		return new \WP_REST_Response( self::prepare_item( $row ), 200 );
	}

	/**
	 * Shape a database row for the API.
	 *
	 * @param array<string, mixed> $row Issue row.
	 * @return array<string, mixed>
	 */
	public static function prepare_item( array $row ): array {
		return array(
			'id'                => (int) $row['id'],
			'url_id'            => (int) $row['url_id'],
			'rule_id'           => (string) $row['rule_id'],
			'fingerprint'       => (string) $row['fingerprint'],
			'group_id'          => (int) $row['group_id'],
			'dismissal_id'      => (int) ( $row['dismissal_id'] ?? 0 ),
			'reopen_reason'     => (string) ( $row['reopen_reason'] ?? '' ),
			'viewport'          => (string) $row['viewport'],
			'type'              => (string) $row['type'],
			'severity'          => (int) $row['severity'],
			'confidence'        => (string) $row['confidence'],
			'source'            => (string) $row['source'],
			'state'             => (string) $row['state'],
			'selector'          => (string) $row['selector'],
			'ancestry'          => (string) $row['ancestry'],
			'xpath'             => (string) ( $row['xpath'] ?? '' ),
			'snippet'           => (string) $row['snippet'],
			'landmark'          => (string) $row['landmark'],
			'landmark_selector' => (string) $row['landmark_selector'],
			'path'              => (string) ( $row['path'] ?? '' ),
			'details'           => self::details( (string) ( $row['details'] ?? '' ) ),
			'first_seen'        => Dates::to_rfc3339( $row['first_seen'] ?? null ),
			'last_seen'         => Dates::to_rfc3339( $row['last_seen'] ?? null ),
			'resolved_at'       => Dates::to_rfc3339( $row['resolved_at'] ?? null ),
			'fix_available'     => Registry::available_for( (string) $row['rule_id'] ),
		);
	}

	/**
	 * Stored details as an object (an empty one when there are none).
	 *
	 * @param string $json Stored JSON.
	 * @return object
	 */
	private static function details( string $json ): object {
		$details = '' === $json ? null : json_decode( $json, true );
		return (object) ( is_array( $details ) ? $details : array() );
	}
}
