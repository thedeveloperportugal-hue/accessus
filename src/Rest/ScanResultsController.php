<?php
/**
 * REST: scan results.
 *
 * @package Accessus
 */

namespace Accessus\Rest;

use Accessus\Capabilities;
use Accessus\Scan\IngestException;
use Accessus\Scan\PreviewAccess;
use Accessus\Scan\ResultsIngestor;
use Accessus\Scan\ScanToken;
use Accessus\Scan\ScriptPolicy;

/**
 * POST /scan/results. Requires accessus_run_scans, the scan token the page was
 * loaded with (minted for that URL by the same user, and not expired; M2-01),
 * and for a draft preview URL permission to edit the post, as for its scan
 * token (M1-24). Stores one page scan and returns counts of new, still
 * present, reopened and resolved issues.
 */
final class ScanResultsController extends Controller {

	/** Maximum issues per payload. */
	public const MAX_ISSUES = ResultsIngestor::MAX_ISSUES;

	/**
	 * Ingestion service.
	 *
	 * @var ResultsIngestor
	 */
	private $ingestor;

	/**
	 * Token service.
	 *
	 * @var ScanToken
	 */
	private $tokens;

	/**
	 * Script policy, which remembers blocked script origins.
	 *
	 * @var ScriptPolicy
	 */
	private $scripts;

	/**
	 * Constructor.
	 *
	 * @param ResultsIngestor $ingestor Ingestion service.
	 * @param ScanToken       $tokens   Token service.
	 * @param ScriptPolicy    $scripts  Script policy.
	 */
	public function __construct( ResultsIngestor $ingestor, ScanToken $tokens, ScriptPolicy $scripts ) {
		$this->ingestor = $ingestor;
		$this->tokens   = $tokens;
		$this->scripts  = $scripts;
	}

	/**
	 * Hook route registration and the payload size limit.
	 *
	 * @return void
	 */
	public function register(): void {
		parent::register();
		add_filter( 'rest_pre_dispatch', array( $this, 'limit_payload' ), 10, 3 );
	}

	/**
	 * Register routes.
	 *
	 * @return void
	 */
	public function register_routes(): void {
		register_rest_route(
			self::NAMESPACE,
			'/scan/results',
			array(
				'methods'             => 'POST',
				'callback'            => $this->guard( array( $this, 'create_item' ) ),
				'permission_callback' => $this->require_capability( Capabilities::RUN_SCANS ),
				'args'                => $this->create_args(),
			)
		);
	}

	/**
	 * Arguments for POST /scan/results.
	 *
	 * @return array<string, array<string, mixed>>
	 */
	public function create_args(): array {
		$text = static function ( int $max_length ): array {
			return array(
				'type'      => 'string',
				'maxLength' => $max_length,
			);
		};

		return array(
			'url'              => $this->arg(
				array(
					'description' => __( 'URL that was scanned.', 'accessus' ),
					'type'        => 'string',
					'format'      => 'uri',
					'required'    => true,
				)
			),
			'token'            => $this->arg(
				array(
					'description' => __( 'Scan token the page was loaded with (the a11y_scan parameter of its scan URL).', 'accessus' ),
					'type'        => 'string',
					'maxLength'   => ScanToken::MAX_LENGTH,
					'required'    => true,
				)
			),
			'blocked_scripts'  => $this->arg(
				array(
					'description' => __( 'Origins whose scripts the scan script policy blocked on the page.', 'accessus' ),
					'type'        => 'array',
					'default'     => array(),
					'maxItems'    => ScriptPolicy::MAX_BLOCKED,
					'items'       => array(
						'type'      => 'string',
						'format'    => 'uri',
						'maxLength' => 300,
					),
				)
			),
			'run_id'           => $this->arg(
				array(
					'description' => __( 'Scan run ID, or 0 for a scan outside a run (editor, passive).', 'accessus' ),
					'type'        => 'integer',
					'minimum'     => 0,
					'default'     => 0,
				)
			),
			'viewport'         => $this->arg(
				array(
					'description' => __( 'Viewport scanned.', 'accessus' ),
					'type'        => 'string',
					'enum'        => array( 'desktop', 'mobile' ),
					'required'    => true,
				)
			),
			'content_fp'       => $this->arg(
				array(
					'description' => __( 'Fingerprint of the page content.', 'accessus' ),
					'type'        => 'string',
					'pattern'     => '^[a-f0-9]{64}$',
					'required'    => true,
				)
			),
			'applicable_rules' => $this->arg(
				array(
					'description' => __( 'Rules that applied to the page, for the passed-checks score. Unknown rules are ignored.', 'accessus' ),
					'type'        => 'array',
					'default'     => array(),
					'maxItems'    => 500,
					'items'       => array(
						'type'    => 'string',
						'pattern' => '^[a-z0-9_]{1,64}$',
					),
				)
			),
			'issues'           => $this->arg(
				array(
					'description' => __( 'Issues found on the page; empty when the page passed.', 'accessus' ),
					'type'        => 'array',
					'required'    => true,
					'maxItems'    => self::MAX_ISSUES,
					'items'       => array(
						'type'                 => 'object',
						'additionalProperties' => false,
						'properties'           => array(
							'rule_id'           => array(
								'type'     => 'string',
								'pattern'  => '^[a-z0-9_-]{1,64}$',
								'required' => true,
							),
							'fingerprint'       => array(
								'type'     => 'string',
								'pattern'  => '^[a-f0-9]{64}$',
								'required' => true,
							),
							'snippet_hash'      => array(
								'type'     => 'string',
								'pattern'  => '^[a-f0-9]{64}$',
								'required' => true,
							),
							'type'              => array(
								'type'     => 'string',
								'enum'     => array( 'violation', 'needs-review' ),
								'required' => true,
							),
							'severity'          => array(
								'type'     => 'integer',
								'minimum'  => 1,
								'maximum'  => 4,
								'required' => true,
							),
							'confidence'        => array(
								'type' => 'string',
								'enum' => array( 'definite', 'likely', 'manual' ),
							),
							'selector'          => $text( 2000 ),
							'ancestry'          => $text( 4000 ),
							'xpath'             => $text( 4000 ),
							'snippet'           => $text( 2048 ),
							'landmark'          => $text( 64 ),
							'landmark_selector' => $text( 2000 ),
							// The element's path, to match watchdog issues (M2-10).
							'path'              => $text( 2000 ),
							// The engine includes the viewport on each issue; the top-level value is used.
							'viewport'          => array(
								'type' => 'string',
								'enum' => array( 'desktop', 'mobile' ),
							),
							// Measured values, e.g. contrast ratio and colors. Sanitized by the ingestor.
							'details'           => array(
								'type'                 => 'object',
								'maxProperties'        => ResultsIngestor::MAX_DETAILS,
								'additionalProperties' => array(
									'type'      => array( 'string', 'number' ),
									'maxLength' => ResultsIngestor::MAX_DETAIL_LENGTH,
								),
							),
						),
					),
				)
			),
		);
	}

	/**
	 * Reject oversized payloads with 413 before WordPress parses and validates
	 * them. Runs on rest_pre_dispatch, before authentication, so it stays cheap.
	 *
	 * @param mixed $result  Response so far (null to continue).
	 * @param mixed $server  REST server.
	 * @param mixed $request Request (normally a WP_REST_Request; other filters may pass anything).
	 * @return mixed
	 */
	public function limit_payload( $result, $server, $request ) { // phpcs:ignore Generic.CodeAnalysis.UnusedFunctionParameter.FoundAfterLastUsed -- Filter signature.
		if (
			null !== $result
			|| ! $request instanceof \WP_REST_Request
			|| 'POST' !== $request->get_method()
			|| '/' . self::NAMESPACE . '/scan/results' !== untrailingslashit( $request->get_route() )
		) {
			return $result;
		}

		if ( strlen( (string) $request->get_body() ) > ResultsIngestor::MAX_BYTES ) {
			return new \WP_Error(
				'accessus_rest_payload_too_large',
				sprintf(
					/* translators: %d: maximum size in megabytes. */
					__( 'Scan results are larger than %d MB.', 'accessus' ),
					(int) ( ResultsIngestor::MAX_BYTES / 1048576 )
				),
				array( 'status' => 413 )
			);
		}

		// get_json_params() returns null for non-JSON bodies.
		$json = (array) $request->get_json_params();
		if ( is_array( $json['issues'] ?? null ) && count( $json['issues'] ) > ResultsIngestor::MAX_ISSUES ) {
			return new \WP_Error(
				'accessus_rest_payload_too_large',
				sprintf(
					/* translators: %d: maximum number of issues. */
					__( 'At most %d issues can be sent for one page.', 'accessus' ),
					ResultsIngestor::MAX_ISSUES
				),
				array( 'status' => 413 )
			);
		}

		return $result;
	}

	/**
	 * POST /scan/results: store the results and return what changed.
	 *
	 * @param \WP_REST_Request $request Request.
	 * @return \WP_REST_Response|\WP_Error
	 */
	public function create_item( \WP_REST_Request $request ) {
		$url    = (string) $request->get_param( 'url' );
		$claims = $this->tokens->verify( (string) $request->get_param( 'token' ), $url );
		if ( null === $claims || get_current_user_id() !== $claims['uid'] ) {
			return new \WP_Error(
				'accessus_rest_invalid_token',
				__( 'The scan token is missing, has expired, or is for another page or user. Scan the page again.', 'accessus' ),
				array( 'status' => 403 )
			);
		}

		$preview = PreviewAccess::post_id( $url );
		if ( $preview > 0 && ! current_user_can( 'edit_post', $preview ) ) {
			return new \WP_Error(
				'accessus_rest_cannot_preview',
				__( 'Sorry, you are not allowed to store results for a preview of this post.', 'accessus' ),
				array( 'status' => 403 )
			);
		}
		try {
			$summary = $this->ingestor->ingest( $request->get_params() );
		} catch ( IngestException $e ) {
			return new \WP_Error( $e->error_code(), $e->getMessage(), array( 'status' => $e->status() ) );
		}

		$blocked = (array) $request->get_param( 'blocked_scripts' );
		if ( $blocked ) {
			$this->scripts->record_blocked( $blocked, $url );
		}

		return new \WP_REST_Response( $summary, 200 );
	}
}
