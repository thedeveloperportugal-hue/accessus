<?php
/**
 * Checks and stores a feedback form request.
 *
 * @package Accessus
 */

namespace Accessus\Feedback;

use Accessus\Repository\FeedbackRepository;

/**
 * What happens when the feedback form is sent (M3-10):
 *
 * 1. **Honeypot:** a filled-in hidden field looks sent, and nothing is kept.
 * 2. **Same origin:** a form sent from another site is refused. It has no
 *    nonce, since page caches serve it.
 * 3. **Fields:** each error is kept with its field, and what was typed is
 *    shown again.
 * 4. **Rate limit** (RateLimit), counted only for valid requests.
 * 5. **Stored**, and announced with the accessus_feedback_received action.
 *    It has a reply-by date only when an add-on gives one
 *    (accessus_feedback_due_at: Accessus Pro's workflow). The same message
 *    from the same contact
 *    within an hour, such as a page reloaded after sending, isn't stored
 *    again.
 *
 * Text is kept as it was typed, without control characters, and is always
 * escaped when shown. Names and contacts are single lines, so they can't
 * add an email header.
 */
final class Submission {

	/** The hidden field that says the form was sent. */
	public const FLAG = 'accessus_feedback';

	/** The honeypot field. */
	public const HONEYPOT = 'accessus_website';

	/** Field names in the form, by key. */
	public const FIELDS = array(
		'name'    => 'accessus_name',
		'contact' => 'accessus_contact',
		'page'    => 'accessus_page',
		'message' => 'accessus_message',
		'format'  => 'accessus_format',
	);

	public const MAX_NAME    = 200;
	public const MAX_CONTACT = 190;
	public const MAX_PAGE    = 2000;
	public const MAX_MESSAGE = 5000;

	/** Action fired with a new request's ID. */
	public const RECEIVED = 'accessus_feedback_received';

	/**
	 * Requests.
	 *
	 * @var FeedbackRepository
	 */
	private $feedback;

	/**
	 * Rate limit.
	 *
	 * @var RateLimit
	 */
	private $limit;

	/**
	 * Constructor.
	 *
	 * @param FeedbackRepository $feedback Requests.
	 * @param RateLimit          $limit    Rate limit.
	 */
	public function __construct( FeedbackRepository $feedback, RateLimit $limit ) {
		$this->feedback = $feedback;
		$this->limit    = $limit;
	}

	/**
	 * Handle a sent form.
	 *
	 * @param array<string, mixed> $post   Form fields, unslashed.
	 * @param array<string, mixed> $server $_SERVER.
	 * @param int                  $now    Unix time.
	 * @return array{state: string, id: int, due_at: string, errors: array<string, string>, values: array<string, string>}
	 */
	public function handle( array $post, array $server, int $now ): array {
		$values = self::values( $post );
		$result = array(
			'state'  => 'invalid',
			'id'     => 0,
			'due_at' => '',
			'errors' => array(),
			'values' => $values,
		);

		if ( '' !== trim( self::text( $post[ self::HONEYPOT ] ?? '' ) ) ) {
			return array( 'state' => 'sent' ) + $result;
		}
		if ( ! self::same_origin( $server ) ) {
			$result['state']          = 'refused';
			$result['errors']['form'] = __( 'The form couldn’t be sent from there. Open this page again and send it from here.', 'accessus' );
			return $result;
		}

		$result['errors'] = self::errors( $values );
		if ( $result['errors'] ) {
			return $result;
		}

		$utc      = gmdate( 'Y-m-d H:i:s', $now );
		$existing = $this->feedback->recent_duplicate( $values['contact'], $values['message'], gmdate( 'Y-m-d H:i:s', $now - HOUR_IN_SECONDS ) );
		if ( null !== $existing ) {
			return array(
				'state'  => 'sent',
				'id'     => (int) $existing['id'],
				'due_at' => (string) $existing['due_at'],
			) + $result;
		}

		$ip       = RateLimit::client_ip( $server );
		$exceeded = $this->limit->exceeded( $ip, $now );
		if ( '' !== $exceeded ) {
			$result['state']          = 'refused';
			$result['errors']['form'] = 'hour' === $exceeded
				? __( 'Too many requests have been sent from your connection in the last hour. Please try again in an hour.', 'accessus' )
				: __( 'Too many requests have been sent today. Please try again tomorrow.', 'accessus' );
			return $result;
		}

		/**
		 * Filters a new request's reply-by date: null for none (Accessus's),
		 * or a UTC time, Y-m-d H:i:s (Accessus Pro's workflow).
		 *
		 * @param string|null $due The date.
		 * @param int         $now The current Unix time.
		 */
		$due = apply_filters( 'accessus_feedback_due_at', null, $now );
		$due = is_string( $due ) && '' !== $due ? $due : null;
		$id  = $this->feedback->insert(
			array(
				'page_url'         => $values['page'],
				'name'             => $values['name'],
				'contact'          => $values['contact'],
				'contact_email'    => FeedbackRepository::email_of( $values['contact'] ),
				'message'          => $values['message'],
				'preferred_format' => $values['format'],
				'status'           => FeedbackRepository::NEW,
				'assignee'         => 0,
				'due_at'           => $due,
				'notes'            => '',
				'resolved_at'      => null,
				'created_at'       => $utc,
				'updated_at'       => $utc,
			)
		);
		if ( $id < 1 ) {
			$result['state']          = 'refused';
			$result['errors']['form'] = __( 'Your request couldn’t be saved. Please try again later.', 'accessus' );
			return $result;
		}
		$this->limit->record( $ip, $now );

		/**
		 * Fires when a feedback request has been stored.
		 *
		 * @param int $id Request ID.
		 */
		do_action( 'accessus_feedback_received', $id );

		return array(
			'state'  => 'sent',
			'id'     => $id,
			'due_at' => (string) $due,
		) + $result;
	}

	/**
	 * The fields as typed, cleaned.
	 *
	 * @param array<string, mixed> $post Form fields, unslashed.
	 * @return array{name: string, contact: string, page: string, message: string, format: string}
	 */
	public static function values( array $post ): array {
		return array(
			'name'    => self::line( $post[ self::FIELDS['name'] ] ?? '' ),
			'contact' => self::line( $post[ self::FIELDS['contact'] ] ?? '' ),
			'page'    => self::line( $post[ self::FIELDS['page'] ] ?? '' ),
			'message' => trim( self::text( $post[ self::FIELDS['message'] ] ?? '' ) ),
			'format'  => self::line( $post[ self::FIELDS['format'] ] ?? '' ),
		);
	}

	/**
	 * What's wrong with each field, in the form's order.
	 *
	 * @param array{name: string, contact: string, page: string, message: string, format: string} $values Values.
	 * @return array<string, string> Field key => message.
	 */
	public static function errors( array $values ): array {
		$errors = array();
		if ( self::length( $values['name'] ) > self::MAX_NAME ) {
			/* translators: %s: number of characters. */
			$errors['name'] = sprintf( __( 'Enter a name of %s characters or fewer.', 'accessus' ), number_format_i18n( self::MAX_NAME ) );
		}
		if ( '' === $values['contact'] ) {
			$errors['contact'] = __( 'Enter an email address or a phone number, so that we can reply.', 'accessus' );
		} elseif ( self::length( $values['contact'] ) > self::MAX_CONTACT ) {
			/* translators: %s: number of characters. */
			$errors['contact'] = sprintf( __( 'Enter an email address or a phone number of %s characters or fewer.', 'accessus' ), number_format_i18n( self::MAX_CONTACT ) );
		} elseif ( false !== strpos( $values['contact'], '@' ) && ! is_email( $values['contact'] ) ) {
			$errors['contact'] = __( 'Enter the email address in the right form, like name@example.com.', 'accessus' );
		}
		if ( '' !== $values['page'] && ( self::length( $values['page'] ) > self::MAX_PAGE || ! preg_match( '#^https?://[^\s/?\#]+#i', $values['page'] ) ) ) {
			$errors['page'] = __( 'Enter the page’s full web address, as it shows in the browser, or leave it empty.', 'accessus' );
		}
		if ( '' === $values['message'] ) {
			$errors['message'] = __( 'Describe the problem, or what you need.', 'accessus' );
		} elseif ( self::length( $values['message'] ) > self::MAX_MESSAGE ) {
			$errors['message'] = sprintf(
				/* translators: 1: most characters allowed, 2: characters used. */
				__( 'Describe it in %1$s characters or fewer. You used %2$s.', 'accessus' ),
				number_format_i18n( self::MAX_MESSAGE ),
				number_format_i18n( self::length( $values['message'] ) )
			);
		}
		if ( ! array_key_exists( $values['format'], Labels::formats() ) ) {
			$errors['format'] = __( 'Choose a format from the list.', 'accessus' );
		}
		return $errors;
	}

	/**
	 * Whether the form was sent from this site's own pages: not when the
	 * browser says it came from another site, or when the Origin or, without
	 * it, the Referer names another host. Without either (some privacy
	 * settings remove them), it's allowed.
	 *
	 * @param array<string, mixed> $server $_SERVER.
	 * @return bool
	 */
	public static function same_origin( array $server ): bool {
		if ( 'cross-site' === strtolower( self::line( $server['HTTP_SEC_FETCH_SITE'] ?? '' ) ) ) {
			return false;
		}
		$hosts = array_filter(
			array(
				strtolower( (string) wp_parse_url( home_url( '/' ), PHP_URL_HOST ) ),
				strtolower( (string) wp_parse_url( site_url( '/' ), PHP_URL_HOST ) ),
				strtolower( (string) preg_replace( '/:\d+$/', '', self::line( $server['HTTP_HOST'] ?? '' ) ) ),
			)
		);
		foreach ( array( 'HTTP_ORIGIN', 'HTTP_REFERER' ) as $header ) {
			$value = self::line( $server[ $header ] ?? '' );
			if ( '' !== $value ) {
				return in_array( strtolower( (string) wp_parse_url( $value, PHP_URL_HOST ) ), $hosts, true );
			}
		}
		return true;
	}

	/**
	 * Text as typed: valid UTF-8, Unix line ends, no control characters but
	 * tabs and new lines.
	 *
	 * @param mixed $value Value.
	 * @return string
	 */
	private static function text( $value ): string {
		if ( ! is_string( $value ) ) {
			return '';
		}
		$value = wp_check_invalid_utf8( $value, true );
		$value = str_replace( array( "\r\n", "\r" ), "\n", $value );
		return (string) preg_replace( '/[^\P{Cc}\n\t]/u', '', $value );
	}

	/**
	 * One line of text: no line breaks or tabs, trimmed.
	 *
	 * @param mixed $value Value.
	 * @return string
	 */
	private static function line( $value ): string {
		return trim( (string) preg_replace( '/[\n\t]+/', ' ', self::text( $value ) ) );
	}

	/**
	 * Characters in a string.
	 *
	 * @param string $value Value.
	 * @return int
	 */
	private static function length( string $value ): int {
		return function_exists( 'mb_strlen' ) ? mb_strlen( $value, 'UTF-8' ) : strlen( $value );
	}
}
