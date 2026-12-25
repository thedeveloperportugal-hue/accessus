<?php
/**
 * REST: scan settings.
 *
 * @package Accessus
 */

namespace Accessus\Rest;

use Accessus\Capabilities;
use Accessus\Options;
use Accessus\Scan\ScriptPolicy;

/**
 * GET and POST /scan/settings: the hosts whose scripts run during scans
 * besides the site's own (ScriptPolicy), and the script origins scans have
 * blocked, to choose from. Reading requires accessus_manage_settings; changing
 * the hosts requires Capabilities::can_trust_script_hosts() (M2-28).
 */
final class ScanSettingsController extends Controller {

	/**
	 * Script policy.
	 *
	 * @var ScriptPolicy
	 */
	private $scripts;

	/**
	 * Constructor.
	 *
	 * @param ScriptPolicy $scripts Script policy.
	 */
	public function __construct( ScriptPolicy $scripts ) {
		$this->scripts = $scripts;
	}

	/**
	 * Register routes.
	 *
	 * @return void
	 */
	public function register_routes(): void {
		register_rest_route(
			self::NAMESPACE,
			'/scan/settings',
			array(
				'methods'             => 'GET',
				'callback'            => $this->guard( array( $this, 'get_settings' ) ),
				'permission_callback' => $this->require_capability( Capabilities::MANAGE_SETTINGS ),
				'args'                => array(),
			)
		);
		register_rest_route(
			self::NAMESPACE,
			'/scan/settings',
			array(
				'methods'             => 'POST',
				'callback'            => $this->guard( array( $this, 'update_settings' ) ),
				'permission_callback' => static function () {
					return Capabilities::can_trust_script_hosts() ? true : self::denied();
				},
				'args'                => array(
					'trusted_script_hosts' => $this->arg(
						array(
							'description' => __( 'Hosts whose scripts run when pages are scanned, besides the site\'s own, e.g. "cdn.example.com" or "*.example.com".', 'accessus' ),
							'type'        => 'array',
							'maxItems'    => ScriptPolicy::MAX_HOSTS,
							'items'       => array(
								'type'      => 'string',
								'maxLength' => ScriptPolicy::MAX_HOST_LENGTH,
							),
							'required'    => true,
						)
					),
				),
			)
		);
	}

	/**
	 * GET /scan/settings.
	 *
	 * @return \WP_REST_Response
	 */
	public function get_settings(): \WP_REST_Response {
		return new \WP_REST_Response( $this->body(), 200 );
	}

	/**
	 * POST /scan/settings: replace the trusted hosts. They apply from the next
	 * page scanned.
	 *
	 * @param \WP_REST_Request $request Request.
	 * @return \WP_REST_Response|\WP_Error
	 */
	public function update_settings( \WP_REST_Request $request ) {
		$saved = $this->scripts->save( $request->get_param( 'trusted_script_hosts' ) );
		return is_wp_error( $saved ) ? $saved : new \WP_REST_Response( $this->body(), 200 );
	}

	/**
	 * Response body.
	 *
	 * The trusted_script_hosts field is what's saved; script_sources is what
	 * scans allow, including the site's own origins and hosts added by the filter.
	 *
	 * @return array<string, mixed>
	 */
	private function body(): array {
		$stored = get_option( Options::SCAN_SCRIPT_HOSTS, array() );
		return array(
			'trusted_script_hosts' => array_values( array_filter( is_array( $stored ) ? $stored : array(), 'is_string' ) ),
			'script_policy'        => null !== $this->scripts->header_value(),
			'script_sources'       => array_values( array_unique( array_merge( ScriptPolicy::site_sources(), $this->scripts->trusted_hosts() ) ) ),
			'blocked_script_hosts' => array_map(
				static function ( array $entry ): array {
					$entry['last_seen'] = gmdate( DATE_RFC3339, $entry['last_seen'] );
					return $entry;
				},
				$this->scripts->blocked()
			),
		);
	}
}
