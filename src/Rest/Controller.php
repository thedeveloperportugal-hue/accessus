<?php
/**
 * Base REST controller.
 *
 * @package Accessus
 */

namespace Accessus\Rest;

use Accessus\Capabilities;
use Accessus\Contracts\Registrable;

/**
 * Shared behavior for the plugin's REST routes under NAMESPACE.
 *
 * - Permissions: Capabilities::can(); 401 when logged out, 403 when logged in
 *   without the capability.
 * - Arguments: every arg declares a type and explicit validate/sanitize
 *   callbacks (see arg()), and requests with undeclared parameters are rejected
 *   with 400 (see guard()), because WordPress silently ignores unknown ones.
 * - Errors: WP_Error with an accessus_rest_* code and data.status.
 * - Authentication: WordPress cookie + X-WP-Nonce, or application passwords.
 */
abstract class Controller implements Registrable {

	public const NAMESPACE = 'accessus/v1';

	/** Default and maximum page sizes for collections. */
	public const PER_PAGE_DEFAULT = 20;
	public const PER_PAGE_MAX     = 100;

	/**
	 * Parameters WordPress itself accepts on any route; never treated as unknown.
	 */
	private const GLOBAL_PARAMS = array( '_wpnonce', '_envelope', '_fields', '_embed', '_method', '_locale', 'rest_route' );

	/**
	 * Hook route registration.
	 *
	 * @return void
	 */
	public function register(): void {
		add_action( 'rest_api_init', array( $this, 'register_routes' ) );
	}

	/**
	 * Register this controller's routes.
	 *
	 * @return void
	 */
	abstract public function register_routes(): void;

	/**
	 * Permission callback requiring a plugin capability.
	 *
	 * @param string $capability One of the Capabilities constants.
	 * @return callable(\WP_REST_Request): (true|\WP_Error)
	 */
	protected function require_capability( string $capability ): callable {
		return static function () use ( $capability ) {
			return Capabilities::can( $capability ) ? true : self::denied();
		};
	}

	/**
	 * The error for a request without permission: 401 when logged out, 403
	 * when logged in.
	 *
	 * @return \WP_Error
	 */
	protected static function denied(): \WP_Error {
		if ( ! is_user_logged_in() ) {
			return new \WP_Error(
				'accessus_rest_unauthorized',
				__( 'You must be logged in to do that.', 'accessus' ),
				array( 'status' => 401 )
			);
		}

		return new \WP_Error(
			'accessus_rest_forbidden',
			__( 'Sorry, you are not allowed to do that.', 'accessus' ),
			array( 'status' => 403 )
		);
	}

	/**
	 * Wrap a route callback so requests with undeclared parameters get a 400.
	 *
	 * @param callable(\WP_REST_Request): (\WP_REST_Response|\WP_Error) $callback Route callback.
	 * @return callable(\WP_REST_Request): (\WP_REST_Response|\WP_Error)
	 */
	protected function guard( callable $callback ): callable {
		return static function ( \WP_REST_Request $request ) use ( $callback ) {
			$unknown = self::unknown_params( $request );
			if ( ! empty( $unknown ) ) {
				return new \WP_Error(
					'accessus_rest_unknown_param',
					sprintf(
						/* translators: %s: comma-separated parameter names. */
						__( 'Unknown parameter(s): %s', 'accessus' ),
						implode( ', ', $unknown )
					),
					array(
						'status' => 400,
						'params' => $unknown,
					)
				);
			}
			return $callback( $request );
		};
	}

	/**
	 * Parameters in the request that the matched route does not declare.
	 *
	 * @param \WP_REST_Request $request Request.
	 * @return string[]
	 */
	public static function unknown_params( \WP_REST_Request $request ): array {
		$attributes = $request->get_attributes();
		$declared   = array_keys( is_array( $attributes['args'] ?? null ) ? $attributes['args'] : array() );
		$allowed    = array_merge( $declared, array_keys( $request->get_url_params() ), self::GLOBAL_PARAMS );

		$supplied = array_merge(
			array_keys( (array) $request->get_query_params() ),
			array_keys( (array) $request->get_body_params() ),
			array_keys( (array) $request->get_json_params() )
		);

		return array_values( array_unique( array_diff( $supplied, $allowed ) ) );
	}

	/**
	 * Build an argument definition with a type and explicit validation and sanitization.
	 *
	 * @param array<string, mixed> $schema JSON Schema for the argument; must include 'type'.
	 * @throws \InvalidArgumentException When no type is given.
	 * @return array<string, mixed>
	 */
	protected function arg( array $schema ): array {
		if ( empty( $schema['type'] ) ) {
			throw new \InvalidArgumentException( 'REST arguments must declare a type.' );
		}

		return array_merge(
			$schema,
			array(
				'validate_callback' => 'rest_validate_request_arg',
				'sanitize_callback' => 'rest_sanitize_request_arg',
			)
		);
	}

	/**
	 * Standard page and per_page arguments for collections.
	 *
	 * @return array<string, array<string, mixed>>
	 */
	protected function pagination_args(): array {
		return array(
			'page'     => $this->arg(
				array(
					'description' => __( 'Page of results.', 'accessus' ),
					'type'        => 'integer',
					'default'     => 1,
					'minimum'     => 1,
				)
			),
			'per_page' => $this->arg(
				array(
					'description' => __( 'Results per page.', 'accessus' ),
					'type'        => 'integer',
					'default'     => self::PER_PAGE_DEFAULT,
					'minimum'     => 1,
					'maximum'     => self::PER_PAGE_MAX,
				)
			),
		);
	}

	/**
	 * Collection response with X-WP-Total and X-WP-TotalPages headers.
	 *
	 * @param array<int, mixed> $items    Items on this page.
	 * @param int               $total    Total matching items.
	 * @param int               $per_page Page size.
	 * @return \WP_REST_Response
	 */
	protected function collection_response( array $items, int $total, int $per_page ): \WP_REST_Response {
		$response = new \WP_REST_Response( $items, 200 );
		$response->header( 'X-WP-Total', (string) $total );
		$response->header( 'X-WP-TotalPages', (string) (int) ceil( $total / max( 1, $per_page ) ) );
		return $response;
	}

	/**
	 * 404 error for a missing item.
	 *
	 * @return \WP_Error
	 */
	protected function not_found(): \WP_Error {
		return new \WP_Error(
			'accessus_rest_not_found',
			__( 'Not found.', 'accessus' ),
			array( 'status' => 404 )
		);
	}
}
