<?php
/**
 * REST: the fixes.
 *
 * @package Accessus
 */

namespace Accessus\Rest;

use Accessus\Capabilities;
use Accessus\Fixes\Conflicts;
use Accessus\Fixes\Registry;
use Accessus\Fixes\Settings;

/**
 * For the Fixes screen (M2-18). Requires accessus_manage_fixes.
 *
 * - GET /fixes: every fix, with its state, options and how much it was used in
 *   the last 30 days, and the conflict notices for this site.
 * - POST /fixes/{id}: turn it on or off, or change its options.
 */
final class FixesController extends Controller {

	/** Days of the log the screen shows. */
	public const LOG_DAYS = 30;

	/**
	 * Settings.
	 *
	 * @var Settings
	 */
	private $settings;

	/**
	 * Constructor.
	 *
	 * @param Settings $settings Settings.
	 */
	public function __construct( Settings $settings ) {
		$this->settings = $settings;
	}

	/**
	 * Register routes.
	 *
	 * @return void
	 */
	public function register_routes(): void {
		$permission = $this->require_capability( Capabilities::MANAGE_FIXES );
		register_rest_route(
			self::NAMESPACE,
			'/fixes',
			array(
				'methods'             => 'GET',
				'callback'            => $this->guard( array( $this, 'get_items' ) ),
				'permission_callback' => $permission,
				'args'                => array(),
			)
		);
		register_rest_route(
			self::NAMESPACE,
			'/fixes/(?P<id>[a-z0-9_]+)',
			array(
				'methods'             => 'POST',
				'callback'            => $this->guard( array( $this, 'update_item' ) ),
				'permission_callback' => $permission,
				'args'                => array(
					'enabled' => $this->arg(
						array(
							'description' => __( 'Whether the fix is on.', 'accessus' ),
							'type'        => 'boolean',
						)
					),
					'options' => $this->arg(
						array(
							'description' => __( 'The fix\'s options to change.', 'accessus' ),
							'type'        => 'object',
						)
					),
				),
			)
		);
	}

	/**
	 * GET /fixes.
	 *
	 * @return \WP_REST_Response
	 */
	public function get_items(): \WP_REST_Response {
		return new \WP_REST_Response( $this->body(), 200 );
	}

	/**
	 * POST /fixes/{id}.
	 *
	 * @param \WP_REST_Request $request Request.
	 * @return \WP_REST_Response|\WP_Error
	 */
	public function update_item( \WP_REST_Request $request ) {
		$fix = Registry::get( (string) $request->get_param( 'id' ) );
		if ( null === $fix ) {
			return $this->not_found();
		}
		$enabled = $request->get_param( 'enabled' );
		$options = $request->get_param( 'options' );
		$this->settings->save( $fix, null === $enabled ? null : (bool) $enabled, is_array( $options ) ? $options : array() );
		return new \WP_REST_Response( $this->body(), 200 );
	}

	/**
	 * The fixes, for the screen.
	 *
	 * @return array{fixes: array<int, array<string, mixed>>, conflicts: string[]}
	 */
	private function body(): array {
		/**
		 * Filters how many pages each fix changed in the last LOG_DAYS days,
		 * from an add-on's record (Accessus Pro's fix log). Accessus keeps none.
		 *
		 * @param array<string, array{pages: int}> $used  By fix ID.
		 * @param string                           $since The first day, Y-m-d.
		 */
		$used  = (array) apply_filters( 'accessus_fixes_used', array(), (string) wp_date( 'Y-m-d', time() - self::LOG_DAYS * DAY_IN_SECONDS ) );
		$fixes = array();
		foreach ( Registry::all() as $fix ) {
			$values  = $this->settings->options( $fix );
			$options = array();
			foreach ( $fix->options() as $name => $option ) {
				$options[] = array(
					'name'    => $name,
					'type'    => $option['type'],
					'label'   => $option['label'],
					'help'    => $option['help'] ?? '',
					'value'   => $values[ $name ],
					'choices' => (object) ( $option['choices'] ?? array() ),
				);
			}
			$fixes[] = array(
				'id'          => $fix->id(),
				'title'       => $fix->title(),
				'description' => $fix->description(),
				'rules'       => $fix->rules(),
				'enabled'     => $this->settings->enabled( $fix->id() ),
				'options'     => $options,
				'pages'       => (int) ( $used[ $fix->id() ]['pages'] ?? 0 ),
			);
		}
		return array(
			'fixes'     => $fixes,
			'conflicts' => Conflicts::notices(),
		);
	}
}
