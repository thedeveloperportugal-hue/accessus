<?php
/**
 * REST: the issues list.
 *
 * @package Accessus
 */

namespace Accessus\Rest;

use Accessus\Capabilities;
use Accessus\Fixes\Registry;
use Accessus\Repository\IssueListRepository;
use Accessus\Rules\RuleRegistry;

/**
 * GET /issue-list: page issues and template-level groups in one paginated
 * table, for the alpha issues list (M1-18). Requires accessus_view_reports.
 *
 * Each row has a kind ("issue" or "group"); page issues carry their URL, and
 * groups the number of pages. The snippet is raw HTML from a page; clients
 * must render it as text.
 *
 * The same rows as a file (M2-16) are Accessus Pro's: its export uses
 * collection_args() and filters().
 *
 * WCAG criteria and confidence (M2-15) are worked out from the rule registry,
 * so they filter on the indexed rule ID, and apply to groups too. The
 * confidence `preliminary` means possible issues: page issues in that state.
 */
final class IssueListController extends Controller {

	/** The confidence and status of possible issues. */
	private const PRELIMINARY = 'preliminary';

	/**
	 * List query.
	 *
	 * @var IssueListRepository
	 */
	private $list;

	/**
	 * Constructor.
	 *
	 * @param IssueListRepository $rows List query.
	 */
	public function __construct( IssueListRepository $rows ) {
		$this->list = $rows;
	}

	/**
	 * Register routes.
	 *
	 * @return void
	 */
	public function register_routes(): void {
		register_rest_route(
			self::NAMESPACE,
			'/issue-list',
			array(
				'methods'             => 'GET',
				'callback'            => $this->guard( array( $this, 'get_items' ) ),
				'permission_callback' => $this->require_capability( Capabilities::VIEW_REPORTS ),
				'args'                => $this->collection_args(),
			)
		);
	}

	/**
	 * Arguments.
	 *
	 * @return array<string, array<string, mixed>>
	 */
	public function collection_args(): array {
		return array_merge(
			$this->pagination_args(),
			array(
				'rule_id'    => $this->arg(
					array(
						'description' => __( 'Rule ID.', 'accessus' ),
						'type'        => 'string',
						'enum'        => RuleRegistry::ids(),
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
				'type'       => $this->arg(
					array(
						'description' => __( 'A violation, or something a person needs to review.', 'accessus' ),
						'type'        => 'string',
						'enum'        => array( 'violation', 'needs-review' ),
					)
				),
				'scope'      => $this->arg(
					array(
						'description' => __( 'page: issues on one page; template: issues grouped across pages.', 'accessus' ),
						'type'        => 'string',
						'enum'        => array( 'page', 'template' ),
					)
				),
				'state'      => $this->arg(
					array(
						'description' => __( 'Status. Preliminary issues (found by Accessus Pro’s background checks, not yet confirmed by a scan) are only listed when asked for.', 'accessus' ),
						'type'        => 'string',
						'enum'        => array( 'open', 'dismissed', 'resolved', 'preliminary' ),
					)
				),
				'wcag'       => $this->arg(
					array(
						'description' => __( 'WCAG success criterion, e.g. 1.1.1.', 'accessus' ),
						'type'        => 'string',
						'enum'        => RuleRegistry::wcag_criteria(),
					)
				),
				'confidence' => $this->arg(
					array(
						'description' => __( 'How sure the rule is: definite, likely, manual, or preliminary for possible issues, not confirmed by a scan.', 'accessus' ),
						'type'        => 'string',
						'enum'        => array( 'definite', 'likely', 'manual', self::PRELIMINARY ),
					)
				),
				'group_id'   => $this->arg(
					array(
						'description' => __( 'List the issues of one template-level group, one per page.', 'accessus' ),
						'type'        => 'integer',
						'minimum'     => 1,
					)
				),
				'post_type'  => $this->arg(
					array(
						'description' => __( 'Post type of the page (for groups: of at least one page).', 'accessus' ),
						'type'        => 'string',
						'pattern'     => '^[a-z0-9_-]{1,20}$',
					)
				),
				'orderby'    => $this->arg(
					array(
						'description' => __( 'Sort field.', 'accessus' ),
						'type'        => 'string',
						'enum'        => IssueListRepository::SORTS,
						'default'     => 'severity',
					)
				),
				'order'      => $this->arg(
					array(
						'description' => __( 'Sort direction.', 'accessus' ),
						'type'        => 'string',
						'enum'        => array( 'asc', 'desc' ),
						'default'     => 'asc',
					)
				),
			)
		);
	}

	/**
	 * GET /issue-list.
	 *
	 * @param \WP_REST_Request $request Request.
	 * @return \WP_REST_Response
	 */
	public function get_items( \WP_REST_Request $request ): \WP_REST_Response {
		$per_page = (int) $request->get_param( 'per_page' );
		$result   = $this->list->page(
			self::filters( $request ),
			(string) $request->get_param( 'orderby' ),
			(string) $request->get_param( 'order' ),
			(int) $request->get_param( 'page' ),
			$per_page
		);
		return $this->collection_response( array_map( array( self::class, 'prepare_item' ), $result['rows'] ), $result['total'], $per_page );
	}

	/**
	 * A request's filters, as IssueListRepository takes them.
	 *
	 * @param \WP_REST_Request $request Request.
	 * @return array<string, mixed>
	 */
	public static function filters( \WP_REST_Request $request ): array {
		$filters = array();
		foreach ( array( 'rule_id', 'severity', 'type', 'scope', 'state', 'post_type', 'group_id' ) as $filter ) {
			if ( null !== $request->get_param( $filter ) ) {
				$filters[ $filter ] = $request->get_param( $filter );
			}
		}

		$rules      = null;
		$wcag       = $request->get_param( 'wcag' );
		$confidence = $request->get_param( 'confidence' );
		if ( null !== $wcag ) {
			$rules = RuleRegistry::matching( 'wcag', (string) $wcag );
		}
		if ( self::PRELIMINARY === $confidence ) {
			if ( ( $filters['state'] ?? self::PRELIMINARY ) !== self::PRELIMINARY ) {
				$rules = array();
			}
			$filters['state'] = self::PRELIMINARY;
			$filters['scope'] = 'page';
		} elseif ( null !== $confidence ) {
			$matching = RuleRegistry::matching( 'confidence', (string) $confidence );
			$rules    = null === $rules ? $matching : array_values( array_intersect( $rules, $matching ) );
		}
		if ( null !== $rules ) {
			$filters['rule_ids'] = $rules;
		}
		return $filters;
	}

	/**
	 * Shape a row for the API.
	 *
	 * @param array<string, mixed> $row Row.
	 * @return array<string, mixed>
	 */
	public static function prepare_item( array $row ): array {
		$group = 'group' === $row['kind'];
		return array(
			'kind'          => $group ? 'group' : 'issue',
			'id'            => (int) $row['id'],
			'rule_id'       => (string) $row['rule_id'],
			'severity'      => (int) $row['severity'],
			'type'          => (string) $row['type'],
			'scope'         => $group ? 'template' : 'page',
			'state'         => (string) $row['state'],
			'pages'         => (int) $row['pages'],
			'url_id'        => (int) $row['url_id'],
			'url'           => (string) $row['url'],
			'post_type'     => (string) $row['post_type'],
			'landmark'      => (string) $row['landmark'],
			'snippet'       => (string) $row['snippet'],
			'viewport'      => (string) $row['viewport'],
			'reopen_reason' => (string) $row['reopen_reason'],
			'last_seen'     => Dates::to_rfc3339( $row['last_seen'] ?? null ),
			'fix_available' => Registry::available_for( (string) $row['rule_id'] ),
			// The same across scans, unlike the ID: what an add-on keys its data on.
			'fingerprint'   => (string) ( $row['fingerprint'] ?? '' ),
		);
	}
}
