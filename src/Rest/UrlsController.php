<?php
/**
 * REST: URLs.
 *
 * @package Accessus
 */

namespace Accessus\Rest;

use Accessus\Capabilities;
use Accessus\Repository\Contracts\CheckStore;
use Accessus\Repository\UrlRepository;
use Accessus\Scan\PreviewAccess;
use Accessus\Scan\Score;

/**
 * GET /urls and GET /urls/{id}/score. Requires accessus_view_reports. Draft
 * previews are shown only to people who can edit the post (M1-24).
 */
final class UrlsController extends Controller {

	/** Most draft previews filtered for one GET /urls?is_preview=1 request. */
	public const PREVIEWS_MAX = 1000;

	/**
	 * URL storage.
	 *
	 * @var UrlRepository
	 */
	private $urls;

	/**
	 * Applicable-rule storage.
	 *
	 * @var CheckStore
	 */
	private $checks;

	/**
	 * Constructor.
	 *
	 * @param UrlRepository $urls   URL storage.
	 * @param CheckStore    $checks Applicable-rule storage.
	 */
	public function __construct( UrlRepository $urls, CheckStore $checks ) {
		$this->urls   = $urls;
		$this->checks = $checks;
	}

	/**
	 * Register routes.
	 *
	 * @return void
	 */
	public function register_routes(): void {
		register_rest_route(
			self::NAMESPACE,
			'/urls',
			array(
				'methods'             => 'GET',
				'callback'            => $this->guard( array( $this, 'get_items' ) ),
				'permission_callback' => $this->require_capability( Capabilities::VIEW_REPORTS ),
				'args'                => $this->collection_args(),
			)
		);
		register_rest_route(
			self::NAMESPACE,
			'/urls/(?P<id>\d+)/score',
			array(
				'methods'             => 'GET',
				'callback'            => $this->guard( array( $this, 'get_score' ) ),
				'permission_callback' => $this->require_capability( Capabilities::VIEW_REPORTS ),
				'args'                => array(
					'id'       => $this->arg(
						array(
							'description' => __( 'URL ID.', 'accessus' ),
							'type'        => 'integer',
							'minimum'     => 1,
							'required'    => true,
						)
					),
					'viewport' => $this->arg(
						array(
							'description' => __( 'Viewport.', 'accessus' ),
							'type'        => 'string',
							'enum'        => array( 'desktop', 'mobile' ),
							'default'     => 'desktop',
						)
					),
				),
			)
		);
	}

	/**
	 * Arguments for GET /urls.
	 *
	 * @return array<string, array<string, mixed>>
	 */
	public function collection_args(): array {
		return array_merge(
			$this->pagination_args(),
			array(
				'status'      => $this->arg(
					array(
						'description' => __( 'URL status.', 'accessus' ),
						'type'        => 'string',
						'enum'        => array( 'active', 'excluded', 'gone' ),
					)
				),
				'url'         => $this->arg(
					array(
						'description' => __( 'Exact URL, e.g. a post permalink or a draft preview URL.', 'accessus' ),
						'type'        => 'string',
						'format'      => 'uri',
					)
				),
				'is_preview'  => $this->arg(
					array(
						'description' => __( '1 for draft preview URLs, 0 for public ones. Without url, only public URLs are listed unless this is set.', 'accessus' ),
						'type'        => 'integer',
						'enum'        => array( 0, 1 ),
					)
				),
				'object_type' => $this->arg(
					array(
						'description' => __( 'Kind of page, e.g. post, term, archive, home, search.', 'accessus' ),
						'type'        => 'string',
						'pattern'     => '^[a-z0-9_-]{1,32}$',
					)
				),
				'orderby'     => $this->arg(
					array(
						'description' => __( 'Sort field.', 'accessus' ),
						'type'        => 'string',
						'enum'        => array( 'id', 'last_scan_at', 'updated_at' ),
						'default'     => 'id',
					)
				),
				'order'       => $this->arg(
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
	 * GET /urls.
	 *
	 * @param \WP_REST_Request $request Request.
	 * @return \WP_REST_Response
	 */
	public function get_items( \WP_REST_Request $request ): \WP_REST_Response {
		$filters = array();
		foreach ( array( 'status', 'object_type' ) as $filter ) {
			if ( null !== $request->get_param( $filter ) ) {
				$filters[ $filter ] = $request->get_param( $filter );
			}
		}
		if ( null !== $request->get_param( 'url' ) ) {
			$filters['url_hash'] = UrlRepository::hash( (string) $request->get_param( 'url' ) );
		}
		if ( null !== $request->get_param( 'is_preview' ) ) {
			$filters['is_preview'] = (int) $request->get_param( 'is_preview' );
		} elseif ( ! isset( $filters['url_hash'] ) ) {
			// Site-wide lists leave out draft previews (M1-10).
			$filters['is_preview'] = 0;
		}

		$per_page = (int) $request->get_param( 'per_page' );
		$page     = (int) $request->get_param( 'page' );
		$orderby  = (string) $request->get_param( 'orderby' );
		$order    = (string) $request->get_param( 'order' );

		// Draft previews are listed only to people who can edit the post
		// (M1-24): all matching rows are filtered, then paged here.
		if ( isset( $filters['url_hash'] ) || 1 === ( $filters['is_preview'] ?? null ) ) {
			$visible = array_values(
				array_filter(
					$this->urls->paginate( $filters, 1, self::PREVIEWS_MAX, $orderby, $order ),
					array( PreviewAccess::class, 'can_view' )
				)
			);
			return $this->collection_response(
				array_map( array( self::class, 'prepare_item' ), array_slice( $visible, ( $page - 1 ) * $per_page, $per_page ) ),
				count( $visible ),
				$per_page
			);
		}

		$rows = $this->urls->paginate( $filters, $page, $per_page, $orderby, $order );
		return $this->collection_response(
			array_map( array( self::class, 'prepare_item' ), $rows ),
			$this->urls->count( $filters ),
			$per_page
		);
	}

	/**
	 * GET /urls/{id}/score: the passed-checks score of a URL's last scan
	 * (Scan\Score). scanned_at and score are null when it was never scanned.
	 *
	 * @param \WP_REST_Request $request Request.
	 * @return \WP_REST_Response|\WP_Error
	 */
	public function get_score( \WP_REST_Request $request ) {
		$id  = (int) $request->get_param( 'id' );
		$url = $this->urls->find( $id );
		if ( null === $url || ! PreviewAccess::can_view( $url ) ) {
			return $this->not_found();
		}
		$viewport = (string) $request->get_param( 'viewport' );
		$last     = $this->checks->find_for( $id, $viewport );
		$score    = Score::compute( $last['applicable'] ?? array(), $this->checks->failed_rules( $id, $viewport ) );
		if ( null === $last ) {
			$score['score'] = null;
		}

		return new \WP_REST_Response(
			array_merge(
				array(
					'url_id'     => $id,
					'viewport'   => $viewport,
					'scanned_at' => Dates::to_rfc3339( $last['scanned_at'] ?? null ),
				),
				$score
			),
			200
		);
	}

	/**
	 * Shape a database row for the API.
	 *
	 * @param array<string, mixed> $row URL row.
	 * @return array<string, mixed>
	 */
	public static function prepare_item( array $row ): array {
		return array(
			'id'               => (int) $row['id'],
			'url'              => (string) $row['url'],
			'object_type'      => (string) $row['object_type'],
			'object_subtype'   => (string) $row['object_subtype'],
			'object_id'        => (int) $row['object_id'],
			'lang'             => (string) $row['lang'],
			'status'           => (string) $row['status'],
			'last_scan_at'     => Dates::to_rfc3339( $row['last_scan_at'] ?? null ),
			'last_scan_status' => (string) $row['last_scan_status'],
			'last_scan_error'  => (string) $row['last_scan_error'],
			'is_preview'       => ! empty( $row['is_preview'] ),
			'source'           => (string) ( $row['source'] ?? '' ),
			'exclude_reason'   => (string) ( $row['exclude_reason'] ?? '' ),
			'inventoried_at'   => Dates::to_rfc3339( $row['inventoried_at'] ?? null ),
		);
	}
}
