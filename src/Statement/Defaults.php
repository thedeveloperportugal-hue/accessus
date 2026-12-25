<?php
/**
 * What a new statement starts with.
 *
 * @package Accessus
 */

namespace Accessus\Statement;

use Accessus\Feedback\Form;

/**
 * Fills in a draft's empty fields from what the site already knows (M3-05):
 * the site's name and address, EN 301 549, an assessment with automated
 * tools, today's date, and the page with the feedback form. A field someone
 * filled in is never changed.
 */
final class Defaults {

	/**
	 * Database handle.
	 *
	 * @var \wpdb
	 */
	private $wpdb;

	/**
	 * Constructor.
	 *
	 * @param \wpdb $wpdb Database handle.
	 */
	public function __construct( \wpdb $wpdb ) {
		$this->wpdb = $wpdb;
	}

	/**
	 * The defaults, by field.
	 *
	 * @param int $now Unix time.
	 * @return array<string, string>
	 */
	public function values( int $now ): array {
		$values   = array(
			'organisation' => wp_specialchars_decode( (string) get_bloginfo( 'name' ), ENT_QUOTES ),
			'scope'        => home_url( '/' ),
			'standard'     => 'en301549',
			'method'       => 'tool_assisted',
			'prepared_on'  => (string) wp_date( 'Y-m-d', $now ),
		);
		$feedback = $this->feedback_page();
		if ( '' !== $feedback ) {
			$values['feedback'] = $feedback;
		}
		return array_filter(
			$values,
			static function ( string $value ): bool {
				return '' !== $value;
			}
		);
	}

	/**
	 * A draft's data with its empty fields filled in.
	 *
	 * @param array<string, mixed> $data Data.
	 * @param int                  $now  Unix time.
	 * @return array{data: array<string, mixed>, filled: string[]}
	 */
	public function apply( array $data, int $now ): array {
		$filled = array();
		foreach ( $this->values( $now ) as $id => $value ) {
			if ( '' === trim( (string) ( $data[ $id ] ?? '' ) ) ) {
				$data[ $id ] = $value;
				$filled[]    = $id;
			}
		}
		return array(
			'data'   => $data,
			'filled' => $filled,
		);
	}

	/**
	 * The address of a published page with the feedback form, or ''.
	 *
	 * @return string
	 */
	public function feedback_page(): string {
		$wpdb = $this->wpdb;
		$sql  = $wpdb->prepare(
			"SELECT ID FROM %i WHERE post_status = 'publish' AND post_type IN ('page', 'post') AND post_password = '' AND (post_content LIKE %s OR post_content LIKE %s) ORDER BY CASE WHEN post_type = 'page' THEN 0 ELSE 1 END, ID ASC LIMIT 1",
			$wpdb->posts,
			'%' . $wpdb->esc_like( '<!-- wp:' . Form::BLOCK ) . '%',
			'%' . $wpdb->esc_like( '[' . Form::SHORTCODE ) . '%'
		);
		// phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared, WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Prepared above; one query when a statement is prefilled.
		$id = (int) $wpdb->get_var( $sql );
		if ( $id < 1 ) {
			return '';
		}
		$link = get_permalink( $id );
		return is_string( $link ) ? $link : '';
	}
}
