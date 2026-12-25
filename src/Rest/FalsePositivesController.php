<?php
/**
 * REST: false-positive reports.
 *
 * @package Accessus
 */

namespace Accessus\Rest;

use Accessus\Capabilities;
use Accessus\Dogfood\Reports;
use Accessus\Support\DevTools;

/**
 * POST /false-positives (M1-21): report an issue as a false positive, with an
 * optional plain-text note. Only with the developer tools on (a debug build),
 * for accessus_view_reports.
 */
final class FalsePositivesController extends Controller {

	/**
	 * Reports.
	 *
	 * @var Reports
	 */
	private $reports;

	/**
	 * Constructor.
	 *
	 * @param Reports $reports Reports.
	 */
	public function __construct( Reports $reports ) {
		$this->reports = $reports;
	}

	/**
	 * Register the route when the developer tools are on.
	 *
	 * @return void
	 */
	public function register_routes(): void {
		if ( ! DevTools::enabled() ) {
			return;
		}
		register_rest_route(
			self::NAMESPACE,
			'/false-positives',
			array(
				'methods'             => 'POST',
				'callback'            => $this->guard( array( $this, 'create_item' ) ),
				'permission_callback' => $this->require_capability( Capabilities::VIEW_REPORTS ),
				'args'                => array(
					'issue_id' => $this->arg(
						array(
							'description' => __( 'Issue ID.', 'accessus' ),
							'type'        => 'integer',
							'minimum'     => 1,
							'required'    => true,
						)
					),
					'note'     => $this->arg(
						array(
							'description' => __( 'What is wrong with the issue, in plain text.', 'accessus' ),
							'type'        => 'string',
							'maxLength'   => Reports::MAX_NOTE,
							'default'     => '',
						)
					),
				),
			)
		);
	}

	/**
	 * POST /false-positives.
	 *
	 * @param \WP_REST_Request $request Request.
	 * @return \WP_REST_Response|\WP_Error
	 */
	public function create_item( \WP_REST_Request $request ) {
		$report = $this->reports->report(
			(int) $request->get_param( 'issue_id' ),
			sanitize_textarea_field( (string) $request->get_param( 'note' ) ),
			get_current_user_id()
		);
		if ( is_wp_error( $report ) ) {
			return $report;
		}
		return new \WP_REST_Response(
			array(
				'id'         => (int) $report['id'],
				'issue_id'   => (int) $report['issue_id'],
				'rule_id'    => (string) $report['rule_id'],
				'note'       => (string) $report['note'],
				'created_at' => Dates::to_rfc3339( $report['created_at'] ?? null ),
			),
			201
		);
	}
}
