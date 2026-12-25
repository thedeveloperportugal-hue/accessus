<?php
/**
 * REST: accessibility statements.
 *
 * @package Accessus
 */

namespace Accessus\Rest;

use Accessus\Capabilities;
use Accessus\Repository\Repository;
use Accessus\Repository\StatementRepository;
use Accessus\Statement\Defaults;
use Accessus\Statement\Languages;
use Accessus\Statement\LegalContent;
use Accessus\Statement\Renderer;
use Accessus\Statement\NonAccessible;
use Accessus\Statement\Publisher;
use Accessus\Statement\StatementData;

/**
 * The statement's draft and its published version (M3-03). Every route requires
 * accessus_manage_statement and takes `lang`, one of Statement\Languages.
 *
 * - GET /statements/draft: the draft, its revision, and what must be put
 *   right before publishing (`errors`).
 * - POST /statements/draft: save it. With `revision`, a save made to an
 *   older revision is refused with 409, so two people don't overwrite
 *   each other.
 * - POST /statements/publish: the draft becomes the next version, once
 *   nothing is wrong (else 400 with `errors`), and is written to its page
 *   (M3-06, Publisher). The draft stays. It also needs WordPress's
 *   publish_pages, and edit_post on the page, since it writes one. When the
 *   page was edited by hand, it answers 409 with what differs, until it's
 *   sent again with `replace_edited_page`. Only the latest version is kept
 *   (`accessus_statement_versions_kept`); earlier versions, their
 *   differences and freshness are Accessus Pro's (spec 06, PRO-27).
 * - GET /statements/suggestions: what the scans suggest (M3-04): the
 *   non-accessible content and the compliance status, with why, and what
 *   "Fully compliant" claims.
 * - POST /statements/draft/prefill: apply the suggestions to the draft,
 *   keeping what people wrote (NonAccessible::apply()), and fill in the
 *   empty fields the site knows (Defaults); `added` and `removed` say which
 *   items changed, `filled` which fields.
 * - GET /statements/form: what the editor shows (M3-05): the sections and
 *   their fields, with labels, help, sources and options, the member states
 *   and the languages.
 * - GET /statements/preview: the draft as it will be published.
 */
final class StatementsController extends Controller {

	/**
	 * Statements.
	 *
	 * @var StatementRepository
	 */
	private $statements;

	/**
	 * The fields' rules.
	 *
	 * @var StatementData
	 */
	private $data;

	/**
	 * Suggestions from the scans.
	 *
	 * @var NonAccessible
	 */
	private $suggestions;

	/**
	 * Legal content.
	 *
	 * @var LegalContent
	 */
	private $content;

	/**
	 * What a new statement starts with.
	 *
	 * @var Defaults
	 */
	private $defaults;

	/**
	 * Publishes pages.
	 *
	 * @var Publisher
	 */
	private $publisher;

	/**
	 * Writes the statement, in each language.
	 *
	 * @var Renderer
	 */
	private $renderer;

	/**
	 * Constructor.
	 *
	 * @param StatementRepository $statements  Statements.
	 * @param LegalContent        $content     Legal content.
	 * @param NonAccessible       $suggestions Suggestions from the scans.
	 * @param Defaults            $defaults    What a new statement starts with.
	 * @param Publisher|null      $publisher   Publishes pages.
	 */
	public function __construct( StatementRepository $statements, LegalContent $content, NonAccessible $suggestions, Defaults $defaults, ?Publisher $publisher = null ) {
		$this->statements  = $statements;
		$this->content     = $content;
		$this->data        = new StatementData( $content );
		$this->suggestions = $suggestions;
		$this->defaults    = $defaults;
		$this->renderer    = new Renderer( $content );
		$this->publisher   = $publisher ?? new Publisher( $statements, $this->renderer );
	}

	/**
	 * The lang argument.
	 *
	 * @return array<string, array<string, mixed>>
	 */
	private function lang_arg(): array {
		return array(
			'lang' => $this->arg(
				array(
					'description' => __( 'The statement’s language.', 'accessus' ),
					'type'        => 'string',
					'enum'        => Languages::CODES,
					'default'     => Languages::DEFAULT,
				)
			),
		);
	}

	/**
	 * Register routes.
	 *
	 * @return void
	 */
	public function register_routes(): void {
		$permission = $this->require_capability( Capabilities::MANAGE_STATEMENT );
		$version    = array(
			'type'    => 'integer',
			'minimum' => 0,
		);
		register_rest_route(
			self::NAMESPACE,
			'/statements/draft',
			array(
				array(
					'methods'             => 'GET',
					'callback'            => $this->guard( array( $this, 'get_draft' ) ),
					'permission_callback' => $permission,
					'args'                => $this->lang_arg(),
				),
				array(
					'methods'             => 'POST',
					'callback'            => $this->guard( array( $this, 'save_draft' ) ),
					'permission_callback' => $permission,
					'args'                => $this->lang_arg() + array(
						'data'     => $this->arg(
							array(
								'description' => __( 'The statement’s fields, by ID.', 'accessus' ),
								'type'        => 'object',
								'required'    => true,
							)
						),
						'revision' => $this->arg(
							array(
								'description' => __( 'The draft’s revision the change was made to.', 'accessus' ),
							) + $version
						),
					),
				),
			)
		);
		register_rest_route(
			self::NAMESPACE,
			'/statements/draft/prefill',
			array(
				'methods'             => 'POST',
				'callback'            => $this->guard( array( $this, 'prefill' ) ),
				'permission_callback' => $permission,
				'args'                => $this->lang_arg() + array(
					'revision' => $this->arg(
						array(
							'description' => __( 'The draft’s revision the change was made to.', 'accessus' ),
						) + $version
					),
				),
			)
		);
		register_rest_route(
			self::NAMESPACE,
			'/statements/form',
			array(
				'methods'             => 'GET',
				'callback'            => $this->guard( array( $this, 'get_form' ) ),
				'permission_callback' => $permission,
				'args'                => array(),
			)
		);
		register_rest_route(
			self::NAMESPACE,
			'/statements/preview',
			array(
				'methods'             => 'GET',
				'callback'            => $this->guard( array( $this, 'get_preview' ) ),
				'permission_callback' => $permission,
				'args'                => $this->lang_arg(),
			)
		);
		register_rest_route(
			self::NAMESPACE,
			'/statements/suggestions',
			array(
				'methods'             => 'GET',
				'callback'            => $this->guard( array( $this, 'get_suggestions' ) ),
				'permission_callback' => $permission,
				'args'                => $this->lang_arg(),
			)
		);
		register_rest_route(
			self::NAMESPACE,
			'/statements/publish',
			array(
				'methods'             => 'POST',
				'callback'            => $this->guard( array( $this, 'publish' ) ),
				'permission_callback' => $permission,
				'args'                => $this->lang_arg() + array(
					'replace_edited_page' => $this->arg(
						array(
							'description' => __( 'Replace the page even though it was edited by hand.', 'accessus' ),
							'type'        => 'boolean',
							'default'     => false,
						)
					),
				),
			)
		);
	}

	/**
	 * GET /statements/draft.
	 *
	 * @param \WP_REST_Request $request Request.
	 * @return \WP_REST_Response
	 */
	public function get_draft( \WP_REST_Request $request ): \WP_REST_Response {
		$lang = (string) $request->get_param( 'lang' );
		return new \WP_REST_Response( $this->draft_body( $lang ), 200 );
	}

	/**
	 * POST /statements/draft.
	 *
	 * @param \WP_REST_Request $request Request.
	 * @return \WP_REST_Response|\WP_Error
	 */
	public function save_draft( \WP_REST_Request $request ) {
		$lang     = (string) $request->get_param( 'lang' );
		$revision = $request->get_param( 'revision' );
		if ( ! Languages::is_available( $lang ) ) {
			return self::unavailable( $lang );
		}
		$saved = $this->statements->save_draft(
			$lang,
			$this->data->clean( (array) $request->get_param( 'data' ) ),
			null === $revision ? null : (int) $revision,
			get_current_user_id(),
			Repository::now()
		);
		if ( null === $saved ) {
			return new \WP_Error(
				'accessus_rest_draft_conflict',
				__( 'Someone else saved this statement since you opened it. Reload to see their changes.', 'accessus' ),
				array(
					'status'   => 409,
					'revision' => (int) ( $this->statements->draft( $lang )['revision'] ?? 0 ),
				)
			);
		}
		return new \WP_REST_Response( $this->draft_body( $lang ), 200 );
	}

	/**
	 * The error for a language a statement can't be written in yet.
	 *
	 * @param string $lang Language.
	 * @return \WP_Error
	 */
	private static function unavailable( string $lang ): \WP_Error {
		return new \WP_Error(
			'accessus_rest_language_unavailable',
			sprintf(
				/* translators: %s: a language, e.g. "German". */
				__( 'There’s no reviewed %s translation of the statement yet, so it can’t be written in that language. It can be written in English.', 'accessus' ),
				Languages::name( $lang )
			),
			array(
				'status'    => 409,
				'available' => Languages::available(),
			)
		);
	}

	/**
	 * GET /statements/form.
	 *
	 * @return \WP_REST_Response
	 */
	public function get_form(): \WP_REST_Response {
		$fields   = $this->content->fields();
		$sections = array();
		foreach ( $this->content->sections() as $section ) {
			$section['fields'] = array();
			foreach ( $fields as $id => $field ) {
				if ( $field['section'] !== $section['id'] ) {
					continue;
				}
				$section['fields'][] = array(
					'id'          => $id,
					'type'        => (string) $field['type'],
					'required'    => ! empty( $field['required'] ),
					'label'       => (string) $field['label'],
					'help'        => (string) $field['help'],
					'source'      => array_values( array_map( 'strval', (array) $field['source'] ) ),
					'options'     => array_map(
						static function ( array $option ): array {
							return array(
								'id'    => (string) $option['id'],
								'label' => (string) $option['label'],
							);
						},
						(array) ( $field['options'] ?? array() )
					),
					'item_fields' => array_map(
						static function ( array $item ): array {
							return array(
								'id'       => (string) $item['id'],
								'type'     => (string) $item['type'],
								'required' => ! empty( $item['required'] ),
								'label'    => (string) $item['label'],
								'options'  => array_map(
									static function ( array $option ): array {
										return array(
											'id'    => (string) $option['id'],
											'label' => (string) $option['label'],
										);
									},
									(array) ( $item['options'] ?? array() )
								),
							);
						},
						(array) ( $field['item_fields'] ?? array() )
					),
				);
			}
			$sections[] = $section;
		}
		$states = array();
		foreach ( $this->content->entries( 'authorities' ) as $id => $entry ) {
			$states[] = array(
				'id'    => (string) $id,
				'label' => (string) $entry['name'],
			);
		}
		usort(
			$states,
			static function ( array $a, array $b ): int {
				return strcmp( $a['label'], $b['label'] );
			}
		);
		return new \WP_REST_Response(
			array(
				'sections'  => $sections,
				'states'    => $states,
				'languages' => array_map(
					static function ( string $code ): array {
						return array(
							'code'      => $code,
							'available' => Languages::is_available( $code ),
						);
					},
					Languages::CODES
				),
			),
			200
		);
	}

	/**
	 * GET /statements/preview.
	 *
	 * @param \WP_REST_Request $request Request.
	 * @return \WP_REST_Response
	 */
	public function get_preview( \WP_REST_Request $request ): \WP_REST_Response {
		$lang  = (string) $request->get_param( 'lang' );
		$draft = $this->statements->draft( $lang );
		return new \WP_REST_Response(
			array(
				'title' => $this->renderer->title( $lang ),
				'html'  => $this->renderer->html( $this->data->clean( null === $draft ? array() : $draft['data'] ), $lang ),
			),
			200
		);
	}

	/**
	 * GET /statements/suggestions.
	 *
	 * @param \WP_REST_Request $request Request.
	 * @return \WP_REST_Response
	 */
	public function get_suggestions( \WP_REST_Request $request ): \WP_REST_Response {
		$suggestions = $this->suggestions->suggestions( $this->renderer->wording( (string) $request->get_param( 'lang' ) ) );
		return new \WP_REST_Response(
			array(
				'non_accessible'    => $suggestions['items'],
				'compliance'        => $suggestions['compliance'],
				'full_confirmation' => NonAccessible::full_confirmation(),
			),
			200
		);
	}

	/**
	 * POST /statements/draft/prefill.
	 *
	 * @param \WP_REST_Request $request Request.
	 * @return \WP_REST_Response|\WP_Error
	 */
	public function prefill( \WP_REST_Request $request ) {
		$lang = (string) $request->get_param( 'lang' );
		if ( ! Languages::is_available( $lang ) ) {
			return self::unavailable( $lang );
		}
		$draft    = $this->statements->draft( $lang );
		$revision = $request->get_param( 'revision' );
		$applied  = NonAccessible::apply( $this->data->clean( null === $draft ? array() : $draft['data'] ), $this->suggestions->suggestions( $this->renderer->wording( $lang ) ) );
		$defaults = $this->defaults->apply( $applied['data'], time() );
		$saved    = $this->statements->save_draft(
			$lang,
			$this->data->clean( $defaults['data'] ),
			null === $revision ? ( null === $draft ? 0 : (int) $draft['revision'] ) : (int) $revision,
			get_current_user_id(),
			Repository::now()
		);
		if ( null === $saved ) {
			return new \WP_Error(
				'accessus_rest_draft_conflict',
				__( 'Someone else saved this statement since you opened it. Reload to see their changes.', 'accessus' ),
				array(
					'status'   => 409,
					'revision' => (int) ( $this->statements->draft( $lang )['revision'] ?? 0 ),
				)
			);
		}
		return new \WP_REST_Response(
			$this->draft_body( $lang ) + array(
				'added'   => $applied['added'],
				'removed' => $applied['removed'],
				'filled'  => $defaults['filled'],
			),
			200
		);
	}

	/**
	 * POST /statements/publish.
	 *
	 * @param \WP_REST_Request $request Request.
	 * @return \WP_REST_Response|\WP_Error
	 */
	public function publish( \WP_REST_Request $request ) {
		$lang = (string) $request->get_param( 'lang' );
		if ( ! Languages::is_available( $lang ) ) {
			return self::unavailable( $lang );
		}
		$draft = $this->statements->draft( $lang );
		if ( null === $draft ) {
			return new \WP_Error( 'accessus_rest_no_draft', __( 'There’s no draft to publish yet.', 'accessus' ), array( 'status' => 400 ) );
		}
		$errors = $this->data->errors( $this->data->clean( $draft['data'] ) );
		if ( $errors ) {
			return new \WP_Error(
				'accessus_rest_statement_incomplete',
				__( 'Some fields need to be filled in or put right before publishing.', 'accessus' ),
				array(
					'status' => 400,
					'errors' => $errors,
				)
			);
		}
		$page = $this->publisher->page_for( $lang );
		if ( ! current_user_can( 'publish_pages' ) || ( $page > 0 && ! current_user_can( 'edit_post', $page ) ) ) {
			return new \WP_Error( 'accessus_rest_cannot_publish_page', __( 'Publishing the statement writes a page, and you aren’t allowed to publish pages. Ask an administrator to publish it.', 'accessus' ), array( 'status' => 403 ) );
		}
		$data = $this->data->clean( $draft['data'] );
		if ( $page > 0 && Publisher::edited( $page ) && ! $request->get_param( 'replace_edited_page' ) ) {
			return new \WP_Error(
				'accessus_rest_page_edited',
				__( 'The statement’s page was edited by hand since it was published. Publishing replaces those edits; the page keeps them as a revision.', 'accessus' ),
				array(
					'status' => 409,
					'page'   => self::page_body( $page ),
				) + $this->publisher->changes( $page, $data, $lang )
			);
		}
		$written = $this->publisher->write( $lang, $data );
		if ( is_wp_error( $written ) ) {
			return new \WP_Error( 'accessus_rest_publish_failed', __( 'The statement’s page couldn’t be written. Please try again.', 'accessus' ) . ' ' . $written->get_error_message(), array( 'status' => 500 ) );
		}
		/**
		 * Filters what's kept with a published version, for an add-on to
		 * tell later whether it went stale (Accessus Pro's freshness
		 * warnings, M3-07). Accessus keeps nothing.
		 *
		 * @param array<string, mixed>|null $baseline The baseline.
		 * @param string                    $lang     Language.
		 */
		$baseline = apply_filters( 'accessus_statement_baseline', null, $lang );
		$version  = $this->statements->publish( $lang, get_current_user_id(), Repository::now(), is_array( $baseline ) ? $baseline : null );
		if ( null === $version ) {
			return new \WP_Error( 'accessus_rest_publish_failed', __( 'The statement couldn’t be published. Please try again.', 'accessus' ), array( 'status' => 500 ) );
		}
		$this->statements->set_page( $lang, (int) $version['version'], (int) $written );
		/**
		 * Filters how many published versions of a language are kept: 1,
		 * the published statement, by default; 0 keeps every one (Accessus
		 * Pro's versions, M3-03).
		 *
		 * @param int    $keep How many.
		 * @param string $lang Language.
		 */
		$this->statements->prune_versions( $lang, max( 0, (int) apply_filters( 'accessus_statement_versions_kept', 1, $lang ) ) );
		$version['published_page_id'] = (int) $written;
		/**
		 * Fires when a statement version has been published, after its page was written.
		 *
		 * @param string $lang    Language.
		 * @param int    $version Version.
		 */
		do_action( 'accessus_statement_published', $lang, (int) $version['version'] );
		return new \WP_REST_Response( self::version_body( $version, true ) + array( 'page' => self::page_body( (int) $written ) ), 201 );
	}

	/**
	 * A statement page, as the API gives it.
	 *
	 * @param int $page_id Page.
	 * @return array{id: int, url: string, edited: bool}|null
	 */
	private static function page_body( int $page_id ): ?array {
		if ( $page_id < 1 ) {
			return null;
		}
		$url = get_permalink( $page_id );
		return array(
			'id'     => $page_id,
			'url'    => is_string( $url ) ? $url : '',
			'edited' => Publisher::edited( $page_id ),
		);
	}

	/**
	 * The draft as the editor gets it.
	 *
	 * @param string $lang Language.
	 * @return array<string, mixed>
	 */
	private function draft_body( string $lang ): array {
		$draft = $this->statements->draft( $lang );
		$data  = null === $draft ? array() : $this->data->clean( $draft['data'] );
		return array(
			'lang'       => $lang,
			'data'       => (object) $data,
			'revision'   => null === $draft ? 0 : (int) $draft['revision'],
			'updated_at' => null === $draft ? null : Dates::to_rfc3339( $draft['updated_at'] ),
			'errors'     => (object) $this->data->errors( $data ),
			'published'  => $this->statements->latest_version_number( $lang ),
			'page'       => self::page_body( $this->publisher->page_for( $lang ) ),
		);
	}

	/**
	 * A version as the API gives it.
	 *
	 * @param array<string, mixed> $version Version.
	 * @param bool                 $data    Include its data.
	 * @return array<string, mixed>
	 */
	private static function version_body( array $version, bool $data ): array {
		$body = array(
			'version'           => (int) $version['version'],
			'published_at'      => Dates::to_rfc3339( $version['published_at'] ?? null ),
			'published_by'      => (int) $version['created_by'],
			'published_page_id' => (int) $version['published_page_id'],
		);
		if ( $data ) {
			$body['lang'] = (string) $version['lang'];
			$body['data'] = (object) $version['data'];
		}
		return $body;
	}
}
