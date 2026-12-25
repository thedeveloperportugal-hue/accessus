<?php
/**
 * Feedback requests in WordPress's privacy tools.
 *
 * @package Accessus
 */

namespace Accessus\Feedback;

use Accessus\Contracts\Registrable;
use Accessus\Repository\FeedbackRepository;

/**
 * Tools > Export Personal Data and Erase Personal Data (M3-09) find a
 * person's feedback requests by the email address they gave as their
 * contact. The export includes the inbox's notes on the request, since
 * they're about the person; erasing deletes the whole request.
 */
final class PersonalData implements Registrable {

	/** Exporter and eraser ID. */
	public const ID = 'accessus-feedback';

	/** Requests per page of the export or erasure. */
	public const PAGE = 50;

	/**
	 * Requests.
	 *
	 * @var FeedbackRepository
	 */
	private $feedback;

	/**
	 * Constructor.
	 *
	 * @param FeedbackRepository $feedback Requests.
	 */
	public function __construct( FeedbackRepository $feedback ) {
		$this->feedback = $feedback;
	}

	/**
	 * Add the exporter and the eraser.
	 *
	 * @return void
	 */
	public function register(): void {
		add_filter( 'wp_privacy_personal_data_exporters', array( $this, 'exporters' ) );
		add_filter( 'wp_privacy_personal_data_erasers', array( $this, 'erasers' ) );
	}

	/**
	 * On wp_privacy_personal_data_exporters.
	 *
	 * @param mixed $exporters Exporters.
	 * @return mixed
	 */
	public function exporters( $exporters ) {
		if ( is_array( $exporters ) ) {
			$exporters[ self::ID ] = array(
				'exporter_friendly_name' => __( 'Accessibility feedback', 'accessus' ),
				'callback'               => array( $this, 'export' ),
			);
		}
		return $exporters;
	}

	/**
	 * On wp_privacy_personal_data_erasers.
	 *
	 * @param mixed $erasers Erasers.
	 * @return mixed
	 */
	public function erasers( $erasers ) {
		if ( is_array( $erasers ) ) {
			$erasers[ self::ID ] = array(
				'eraser_friendly_name' => __( 'Accessibility feedback', 'accessus' ),
				'callback'             => array( $this, 'erase' ),
			);
		}
		return $erasers;
	}

	/**
	 * One page of a person's requests.
	 *
	 * @param string $email Email address.
	 * @param int    $page  Page, from 1.
	 * @return array{data: array<int, array<string, mixed>>, done: bool}
	 */
	public function export( $email, $page = 1 ): array {
		$rows  = $this->feedback->by_email( (string) $email, self::PAGE, ( max( 1, (int) $page ) - 1 ) * self::PAGE );
		$items = array();
		foreach ( $rows as $row ) {
			$fields = array(
				__( 'Reference', 'accessus' )        => Labels::reference( (int) $row['id'] ),
				__( 'Sent', 'accessus' )             => Labels::when( (string) $row['created_at'] ),
				__( 'Page', 'accessus' )             => (string) $row['page_url'],
				__( 'Name', 'accessus' )             => (string) $row['name'],
				__( 'Contact', 'accessus' )          => (string) $row['contact'],
				__( 'Message', 'accessus' )          => (string) $row['message'],
				__( 'Preferred format', 'accessus' ) => Labels::format( (string) $row['preferred_format'] ),
				__( 'Status', 'accessus' )           => Labels::status( (string) $row['status'] ),
				__( 'Reply due', 'accessus' )        => Labels::when( $row['due_at'] ?? null, false ),
				__( 'Resolved', 'accessus' )         => Labels::when( $row['resolved_at'] ?? null ),
				__( 'Notes', 'accessus' )            => (string) $row['notes'],
			);
			$data   = array();
			foreach ( $fields as $name => $value ) {
				if ( '' !== $value ) {
					$data[] = array(
						'name'  => $name,
						'value' => $value,
					);
				}
			}
			$items[] = array(
				'group_id'          => self::ID,
				'group_label'       => __( 'Accessibility feedback', 'accessus' ),
				'group_description' => __( 'Requests sent through the site’s accessibility feedback form.', 'accessus' ),
				'item_id'           => 'accessus-feedback-' . (int) $row['id'],
				'data'              => $data,
			);
		}
		return array(
			'data' => $items,
			'done' => count( $rows ) < self::PAGE,
		);
	}

	/**
	 * Delete one page of a person's requests.
	 *
	 * @param string $email Email address.
	 * @param int    $page  Page, from 1 (each page deletes from the start).
	 * @return array{items_removed: int, items_retained: bool, messages: string[], done: bool}
	 */
	public function erase( $email, $page = 1 ): array { // phpcs:ignore Generic.CodeAnalysis.UnusedFunctionParameter.FoundAfterLastUsed -- WordPress's signature.
		$removed = $this->feedback->delete_by_email( (string) $email, self::PAGE );
		return array(
			'items_removed'  => $removed,
			'items_retained' => false,
			'messages'       => array(),
			'done'           => $removed < self::PAGE,
		);
	}
}
