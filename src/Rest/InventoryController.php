<?php
/**
 * REST: URL inventory.
 *
 * @package Accessus
 */

namespace Accessus\Rest;

use Accessus\Capabilities;
use Accessus\Inventory\InventoryBuilder;
use Accessus\Inventory\InventorySettings;
use Accessus\Options;
use Accessus\Queue\Staleness;
use Accessus\Repository\UrlRepository;

/**
 * GET /inventory, POST /inventory/build, GET and POST /inventory/settings.
 *
 * A build runs one step per POST /inventory/build (about 1 s of work),
 * so the scan screen calls it until the stage is "done".
 */
final class InventoryController extends Controller {

	/**
	 * Builder.
	 *
	 * @var InventoryBuilder
	 */
	private $builder;

	/**
	 * URL storage, for counts.
	 *
	 * @var UrlRepository
	 */
	private $urls;

	/**
	 * Settings.
	 *
	 * @var InventorySettings
	 */
	private $settings;

	/**
	 * Which URLs an incremental run takes, for the stale counts.
	 *
	 * @var Staleness
	 */
	private $staleness;

	/**
	 * Constructor.
	 *
	 * @param InventoryBuilder  $builder  Builder.
	 * @param UrlRepository     $urls     URL storage.
	 * @param InventorySettings $settings  Settings.
	 * @param Staleness         $staleness Which URLs an incremental run takes.
	 */
	public function __construct( InventoryBuilder $builder, UrlRepository $urls, InventorySettings $settings, Staleness $staleness ) {
		$this->builder   = $builder;
		$this->urls      = $urls;
		$this->settings  = $settings;
		$this->staleness = $staleness;
	}

	/**
	 * Register routes.
	 *
	 * @return void
	 */
	public function register_routes(): void {
		register_rest_route(
			self::NAMESPACE,
			'/inventory',
			array(
				'methods'             => 'GET',
				'callback'            => $this->guard( array( $this, 'get_status' ) ),
				'permission_callback' => $this->require_capability( Capabilities::VIEW_REPORTS ),
				'args'                => array(),
			)
		);
		register_rest_route(
			self::NAMESPACE,
			'/inventory/build',
			array(
				'methods'             => 'POST',
				'callback'            => $this->guard( array( $this, 'build' ) ),
				'permission_callback' => $this->require_capability( Capabilities::RUN_SCANS ),
				'args'                => array(
					'restart' => $this->arg(
						array(
							'description' => __( 'Start a new build even if one is running.', 'accessus' ),
							'type'        => 'boolean',
							'default'     => false,
						)
					),
				),
			)
		);
		register_rest_route(
			self::NAMESPACE,
			'/inventory/settings',
			array(
				'methods'             => 'GET',
				'callback'            => $this->guard( array( $this, 'get_settings' ) ),
				'permission_callback' => $this->require_capability( Capabilities::MANAGE_SETTINGS ),
				'args'                => array(),
			)
		);
		register_rest_route(
			self::NAMESPACE,
			'/inventory/settings',
			array(
				'methods'             => 'POST',
				'callback'            => $this->guard( array( $this, 'update_settings' ) ),
				'permission_callback' => $this->require_capability( Capabilities::MANAGE_SETTINGS ),
				'args'                => $this->settings_args(),
			)
		);
	}

	/**
	 * Arguments for POST /inventory/settings.
	 *
	 * @return array<string, array<string, mixed>>
	 */
	public function settings_args(): array {
		return array(
			'custom_urls'      => $this->arg(
				array(
					'description' => __( 'Extra URLs on this site to scan.', 'accessus' ),
					'type'        => 'array',
					'maxItems'    => InventorySettings::MAX_CUSTOM_URLS,
					'items'       => array(
						'type'   => 'string',
						'format' => 'uri',
					),
					'required'    => true,
				)
			),
			'exclude_patterns' => $this->arg(
				array(
					'description' => __( 'URLs or paths to leave out; * matches anything, e.g. "/cart/" or "/shop/*?orderby=*".', 'accessus' ),
					'type'        => 'array',
					'maxItems'    => InventorySettings::MAX_PATTERNS,
					'items'       => array(
						'type'      => 'string',
						'maxLength' => InventorySettings::MAX_PATTERN_LENGTH,
					),
					'required'    => true,
				)
			),
		);
	}

	/**
	 * GET /inventory: the current or last build, and URL counts.
	 *
	 * @return \WP_REST_Response
	 */
	public function get_status(): \WP_REST_Response {
		$state = get_option( Options::INVENTORY_BUILD, null );
		return new \WP_REST_Response( $this->status( is_array( $state ) ? $state : null ), 200 );
	}

	/**
	 * POST /inventory/build: one step of the build, starting one if needed.
	 *
	 * @param \WP_REST_Request $request Request.
	 * @return \WP_REST_Response
	 */
	public function build( \WP_REST_Request $request ): \WP_REST_Response {
		$state = get_option( Options::INVENTORY_BUILD, null );
		if ( $request->get_param( 'restart' ) || ! InventoryBuilder::is_running( $state ) ) {
			$state = InventoryBuilder::start();
		}
		$state = $this->builder->step( $state );
		update_option( Options::INVENTORY_BUILD, $state, false );
		return new \WP_REST_Response( $this->status( $state ), 200 );
	}

	/**
	 * GET /inventory/settings.
	 *
	 * @return \WP_REST_Response
	 */
	public function get_settings(): \WP_REST_Response {
		return new \WP_REST_Response( $this->settings->get(), 200 );
	}

	/**
	 * POST /inventory/settings: replace custom URLs and exclude patterns. They
	 * apply from the next build.
	 *
	 * @param \WP_REST_Request $request Request.
	 * @return \WP_REST_Response|\WP_Error
	 */
	public function update_settings( \WP_REST_Request $request ) {
		$saved = $this->settings->save(
			array(
				'custom_urls'      => $request->get_param( 'custom_urls' ),
				'exclude_patterns' => $request->get_param( 'exclude_patterns' ),
			),
			home_url( '/' )
		);
		return is_wp_error( $saved ) ? $saved : new \WP_REST_Response( $saved, 200 );
	}

	/**
	 * Response body: the build (or null), URL counts and, once a build is
	 * done, how many URLs "Scan changed pages" would take (stale) and how many
	 * of those were scanned under another template signature
	 * (template_changed). rescan_after_days: when a scan is too old.
	 *
	 * @param array<string, mixed>|null $state Build state.
	 * @return array<string, mixed>
	 */
	private function status( ?array $state ): array {
		$stale = null !== $state && 'done' === $state['stage']
			? $this->urls->stale_counts( $this->staleness->criteria( microtime( true ) ) )
			: array(
				'stale'            => 0,
				'template_changed' => 0,
			);
		return array(
			'rescan_after_days' => $this->staleness->max_age_days(),
			'build'             => null === $state ? null : array(
				'stage'      => (string) $state['stage'],
				'done'       => 'done' === $state['stage'],
				'started_at' => Dates::to_rfc3339( (string) $state['started_at'] ),
				'listed'     => (int) $state['listed'],
				'excluded'   => (int) $state['excluded'],
				'gone'       => (int) $state['gone'],
			),
			'counts'            => $this->urls->inventory_counts() + $stale,
		);
	}
}
