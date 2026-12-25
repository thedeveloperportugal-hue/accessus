<?php
/**
 * Names for feedback statuses and formats.
 *
 * @package Accessus
 */

namespace Accessus\Feedback;

use Accessus\Repository\FeedbackRepository;

/**
 * What the form, the inbox, the export and the privacy tools call a
 * request's status and its preferred format (M3-09 to M3-11).
 */
final class Labels {

	/** Formats a visitor can ask for, by stored value. */
	public const FORMATS = array( 'plain_text', 'large_print', 'audio', 'braille', 'easy_read', 'sign_language', 'other' );

	/**
	 * The formats a visitor can ask for, with no preference first.
	 *
	 * @return array<string, string> Stored value => label.
	 */
	public static function formats(): array {
		return array(
			''              => __( 'No preference', 'accessus' ),
			'plain_text'    => __( 'Plain text or an accessible document', 'accessus' ),
			'large_print'   => __( 'Large print', 'accessus' ),
			'audio'         => __( 'Audio', 'accessus' ),
			'braille'       => __( 'Braille', 'accessus' ),
			'easy_read'     => __( 'An easy-to-read version', 'accessus' ),
			'sign_language' => __( 'Sign language video', 'accessus' ),
			'other'         => __( 'Something else (say which in your message)', 'accessus' ),
		);
	}

	/**
	 * A format's label.
	 *
	 * @param string $format Stored value.
	 * @return string
	 */
	public static function format( string $format ): string {
		return self::formats()[ $format ] ?? $format;
	}

	/**
	 * Each status's label.
	 *
	 * @return array<string, string>
	 */
	public static function statuses(): array {
		return array(
			FeedbackRepository::NEW         => __( 'New', 'accessus' ),
			FeedbackRepository::IN_PROGRESS => __( 'In progress', 'accessus' ),
			FeedbackRepository::RESOLVED    => __( 'Resolved', 'accessus' ),
		);
	}

	/**
	 * A status's label.
	 *
	 * @param string $status Stored value.
	 * @return string
	 */
	public static function status( string $status ): string {
		return self::statuses()[ $status ] ?? $status;
	}

	/**
	 * A request's reference, as the requester and the inbox see it.
	 *
	 * @param int $id Request ID.
	 * @return string
	 */
	public static function reference( int $id ): string {
		/* translators: %d: request number. */
		return sprintf( __( 'Request %d', 'accessus' ), $id );
	}

	/**
	 * A UTC time in the site's date and time format and time zone.
	 *
	 * @param string|null $utc UTC, Y-m-d H:i:s.
	 * @param bool        $time Include the time.
	 * @return string Empty for none.
	 */
	public static function when( ?string $utc, bool $time = true ): string {
		if ( null === $utc || '' === $utc ) {
			return '';
		}
		$timestamp = strtotime( $utc . ' UTC' );
		if ( false === $timestamp ) {
			return '';
		}
		$format = (string) get_option( 'date_format', 'F j, Y' ) . ( $time ? ' ' . (string) get_option( 'time_format', 'g:i a' ) : '' );
		return (string) wp_date( $format, $timestamp );
	}
}
