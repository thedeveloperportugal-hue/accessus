<?php
/**
 * REST: general settings.
 *
 * @package Accessus
 */

namespace Accessus\Rest;

use Accessus\Capabilities;
use Accessus\Options;
use Accessus\Settings\GeneralSettings;

/**
 * For the Settings screen (M2-21). Requires accessus_manage_settings.
 *
 * - GET and POST /settings: the general settings.
 *
 * Giving the plugin's capabilities to other roles is Accessus Pro's.
 */
final class SettingsController extends Controller {

	/**
	 * Settings.
	 *
	 * @var GeneralSettings
	 */
	private $settings;

	/**
	 * Constructor.
	 *
	 * @param GeneralSettings $settings Settings.
	 */
	public function __construct( GeneralSettings $settings ) {
		$this->settings = $settings;
	}

	/**
	 * Register routes.
	 *
	 * @return void
	 */
	public function register_routes(): void {
		$permission = $this->require_capability( Capabilities::MANAGE_SETTINGS );
		register_rest_route(
			self::NAMESPACE,
			'/settings',
			array(
				'methods'             => 'GET',
				'callback'            => $this->guard( array( $this, 'get_settings' ) ),
				'permission_callback' => $permission,
				'args'                => array(),
			)
		);
		register_rest_route(
			self::NAMESPACE,
			'/settings',
			array(
				'methods'             => 'POST',
				'callback'            => $this->guard( array( $this, 'update_settings' ) ),
				'permission_callback' => $permission,
				'args'                => $this->settings_args(),
			)
		);
	}

	/**
	 * Arguments for POST /settings.
	 *
	 * @return array<string, array<string, mixed>>
	 */
	public function settings_args(): array {
		return array(
			'scan_speed'                => $this->arg(
				array(
					'description' => __( 'How fast scans load pages.', 'accessus' ),
					'type'        => 'string',
					'enum'        => array_keys( GeneralSettings::SPEEDS ),
				)
			),
			'reflow_checks'             => $this->arg(
				array(
					'description' => __( 'Also check each page at 320 px wide, with wider text spacing.', 'accessus' ),
					'type'        => 'boolean',
				)
			),
			'rescan_after_days'         => $this->arg(
				array(
					'description' => __( 'Days after which "Scan changed pages" scans a page anyway; 0 for never.', 'accessus' ),
					'type'        => 'integer',
					'minimum'     => 0,
					'maximum'     => Options::MAX_RESCAN_AFTER_DAYS,
				)
			),
			'feedback_retention_months' => $this->arg(
				array(
					'description' => __( 'Months feedback requests are kept.', 'accessus' ),
					'type'        => 'integer',
					'minimum'     => 1,
					'maximum'     => GeneralSettings::MAX_FEEDBACK_RETENTION_MONTHS,
				)
			),
			'feedback_acknowledge'      => $this->arg(
				array(
					'description' => __( 'Email an acknowledgement to people who give an email address.', 'accessus' ),
					'type'        => 'boolean',
				)
			),
			'feedback_notify'           => $this->arg(
				array(
					'description' => __( 'Email the people who manage feedback about each new request.', 'accessus' ),
					'type'        => 'boolean',
				)
			),
			'pro_mentions'              => $this->arg(
				array(
					'description' => __( 'Show previews of Accessus Pro\'s features on the plugin\'s screens.', 'accessus' ),
					'type'        => 'boolean',
				)
			),
			'delete_data_on_uninstall'  => $this->arg(
				array(
					'description' => __( 'Delete all the plugin\'s data when it is uninstalled.', 'accessus' ),
					'type'        => 'boolean',
				)
			),
		);
	}

	/**
	 * GET /settings.
	 *
	 * @return \WP_REST_Response
	 */
	public function get_settings(): \WP_REST_Response {
		return new \WP_REST_Response( $this->settings->get(), 200 );
	}

	/**
	 * POST /settings: change the fields given.
	 *
	 * @param \WP_REST_Request $request Request.
	 * @return \WP_REST_Response
	 */
	public function update_settings( \WP_REST_Request $request ): \WP_REST_Response {
		$changes = array();
		foreach ( array_keys( $this->settings_args() ) as $field ) {
			if ( null !== $request->get_param( $field ) ) {
				$changes[ $field ] = $request->get_param( $field );
			}
		}
		return new \WP_REST_Response( $this->settings->save( $changes ), 200 );
	}
}
