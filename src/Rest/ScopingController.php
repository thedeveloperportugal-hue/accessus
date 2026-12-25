<?php
/**
 * REST: the scoping wizard.
 *
 * @package Accessus
 */

namespace Accessus\Rest;

use Accessus\Capabilities;
use Accessus\Statement\LegalContent;
use Accessus\Statement\Scoping;

/**
 * For the EAA Center's wizard (M3-02). Requires accessus_manage_statement.
 *
 * - GET /scoping: the questions and their answers (from wizard.json), the
 *   stored answers, and the outcome: the result's title and text, the
 *   reasons in words, and the disclaimer.
 * - POST /scoping: store a complete set of answers. Errors are per question,
 *   in the error's data.
 */
final class ScopingController extends Controller {

	/**
	 * Legal content.
	 *
	 * @var LegalContent
	 */
	private $content;

	/**
	 * The decision table.
	 *
	 * @var Scoping
	 */
	private $scoping;

	/**
	 * Constructor.
	 *
	 * @param LegalContent $content Legal content.
	 */
	public function __construct( LegalContent $content ) {
		$this->content = $content;
		$this->scoping = new Scoping( $content );
	}

	/**
	 * Register routes.
	 *
	 * @return void
	 */
	public function register_routes(): void {
		$permission = $this->require_capability( Capabilities::MANAGE_STATEMENT );
		register_rest_route(
			self::NAMESPACE,
			'/scoping',
			array(
				array(
					'methods'             => 'GET',
					'callback'            => $this->guard( array( $this, 'get_scoping' ) ),
					'permission_callback' => $permission,
					'args'                => array(),
				),
				array(
					'methods'             => 'POST',
					'callback'            => $this->guard( array( $this, 'save_scoping' ) ),
					'permission_callback' => $permission,
					'args'                => array(
						'answers' => $this->arg(
							array(
								'description' => __( 'The answer to each question: an answer ID, or a list of them for a question with several.', 'accessus' ),
								'type'        => 'object',
								'required'    => true,
							)
						),
					),
				),
			)
		);
	}

	/**
	 * GET /scoping.
	 *
	 * @return \WP_REST_Response
	 */
	public function get_scoping(): \WP_REST_Response {
		return new \WP_REST_Response( $this->body(), 200 );
	}

	/**
	 * POST /scoping.
	 *
	 * @param \WP_REST_Request $request Request.
	 * @return \WP_REST_Response|\WP_Error
	 */
	public function save_scoping( \WP_REST_Request $request ) {
		$answers = (array) $request->get_param( 'answers' );
		$errors  = $this->scoping->errors( $answers );
		if ( $errors ) {
			return new \WP_Error(
				'accessus_rest_invalid_answers',
				__( 'Some questions need an answer.', 'accessus' ),
				array(
					'status' => 400,
					'errors' => $errors,
				)
			);
		}
		$this->scoping->save( $answers, get_current_user_id(), time() );
		return new \WP_REST_Response( $this->body(), 200 );
	}

	/**
	 * The questions, the stored answers and the outcome.
	 *
	 * @return array<string, mixed>
	 */
	public function body(): array {
		$questions = array();
		foreach ( $this->content->wizard( 'question' ) as $id => $question ) {
			$questions[] = array(
				'id'       => $id,
				'text'     => (string) $question['text'],
				'help'     => (string) ( $question['help'] ?? '' ),
				'multiple' => ! empty( $question['multiple'] ),
				'answers'  => array_map(
					static function ( array $answer ): array {
						return array(
							'id'   => (string) $answer['id'],
							'text' => (string) $answer['text'],
						);
					},
					(array) $question['answers']
				),
			);
		}
		$stored = Scoping::stored();
		return array(
			'questions'  => $questions,
			'answers'    => null === $stored ? null : (object) $stored['answers'],
			'outcome'    => null === $stored ? null : $this->outcome( $stored ),
			'disclaimer' => (string) ( $this->content->wizard( 'text' )['disclaimer']['text'] ?? '' ),
		);
	}

	/**
	 * A result in words.
	 *
	 * @param array<string, mixed> $stored As Scoping::stored() gives it.
	 * @return array{result: string, title: string, text: string, reasons: string[], updated_at: string|null}
	 */
	private function outcome( array $stored ): array {
		$results = $this->content->wizard( 'result' );
		$reasons = $this->content->wizard( 'reason' );
		$labels  = array_column( (array) ( $this->content->wizard( 'question' )['sector']['answers'] ?? array() ), 'text', 'id' );
		$sectors = array();
		foreach ( (array) $stored['sectors'] as $sector ) {
			$sectors[] = function_exists( 'mb_strtolower' ) ? mb_strtolower( (string) ( $labels[ $sector ] ?? $sector ), 'UTF-8' ) : strtolower( (string) ( $labels[ $sector ] ?? $sector ) );
		}
		$result = (string) $stored['result'];
		return array(
			'result'     => $result,
			'title'      => (string) ( $results[ $result ]['title'] ?? $result ),
			'text'       => (string) ( $results[ $result ]['text'] ?? '' ),
			'reasons'    => array_values(
				array_map(
					static function ( string $id ) use ( $reasons, $sectors ): string {
						return str_replace( '{sectors}', implode( '; ', $sectors ), (string) ( $reasons[ $id ]['text'] ?? $id ) );
					},
					(array) $stored['reasons']
				)
			),
			'updated_at' => Dates::to_rfc3339( '' === $stored['updated_at'] ? null : (string) $stored['updated_at'] ),
		);
	}
}
