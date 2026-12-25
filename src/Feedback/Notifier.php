<?php
/**
 * Emails about a new feedback request.
 *
 * @package Accessus
 */

namespace Accessus\Feedback;

use Accessus\Admin\FeedbackScreen;
use Accessus\Capabilities;
use Accessus\Contracts\Registrable;
use Accessus\Jobs\Scheduler;
use Accessus\Mail\Template;
use Accessus\Repository\FeedbackRepository;
use Accessus\Settings\GeneralSettings;

/**
 * When a request arrives (Submission's accessus_feedback_received), M3-12:
 *
 * - **An acknowledgement** to the requester, when their contact is an email
 *   address: the reference and the due date, in the site's language. It
 *   holds nothing they typed, so the form can't be used to send someone
 *   else a message. An address gets at most ACKS_PER_DAY a day, however
 *   many connections send the form with it (S13); the requests are still
 *   kept and the notices still sent.
 * - **A notice** to each person who can manage feedback, with the request
 *   and a link to it, and Reply-To set to the requester's address. It's
 *   sent from Action Scheduler, so the visitor doesn't wait for it.
 *
 * Each can be turned off in the settings. Subjects hold only the site's name
 * and the reference; the only header from the form is the Reply-To address,
 * and only when it's a valid email address, which can't hold a line break.
 */
final class Notifier implements Registrable {

	/** Most acknowledgements an address gets in a day. */
	public const ACKS_PER_DAY = 3;

	/** Most people who get the notice. */
	public const MAX_RECIPIENTS = 50;

	/** Action Scheduler hook that sends the notices. */
	public const NOTIFY_HOOK = 'accessus_feedback_notify';

	/**
	 * Requests.
	 *
	 * @var FeedbackRepository
	 */
	private $feedback;

	/**
	 * Settings.
	 *
	 * @var GeneralSettings
	 */
	private $settings;

	/**
	 * Sends an email: to, subject, html, text, headers.
	 *
	 * @var callable(string, string, string, string, string[]): bool
	 */
	private $send;

	/**
	 * Constructor.
	 *
	 * @param FeedbackRepository                                              $feedback Requests.
	 * @param GeneralSettings                                                 $settings Settings.
	 * @param (callable(string, string, string, string, string[]): bool)|null $send     Sends an email; defaults to Template::send().
	 */
	public function __construct( FeedbackRepository $feedback, GeneralSettings $settings, ?callable $send = null ) {
		$this->feedback = $feedback;
		$this->settings = $settings;
		$this->send     = $send ?? array( Template::class, 'send' );
	}

	/**
	 * Listen for new requests.
	 *
	 * @return void
	 */
	public function register(): void {
		add_action( 'accessus_feedback_received', array( $this, 'received' ), 10, 1 );
		add_action( self::NOTIFY_HOOK, array( $this, 'notify_staff' ), 10, 1 );
	}

	/**
	 * On accessus_feedback_received: send the acknowledgement now, and queue the
	 * notices, so the visitor doesn't wait for them. Without Action
	 * Scheduler, they're sent now too.
	 *
	 * @param int $id Request ID.
	 * @return void
	 */
	public function received( $id ): void {
		$id      = (int) $id;
		$request = $this->feedback->find( $id );
		if ( null === $request ) {
			return;
		}
		$settings = $this->settings->get();
		if ( $settings['feedback_acknowledge'] && '' !== (string) $request['contact_email'] && $this->feedback->count_by_email_since( (string) $request['contact_email'], gmdate( 'Y-m-d H:i:s', time() - DAY_IN_SECONDS ) ) <= self::ACKS_PER_DAY ) {
			$this->in_site_language(
				function () use ( $request ): void {
					$this->acknowledge( $request );
				}
			);
		}
		if ( ! $settings['feedback_notify'] ) {
			return;
		}
		if ( function_exists( 'as_enqueue_async_action' ) ) {
			as_enqueue_async_action( self::NOTIFY_HOOK, array( $id ), Scheduler::GROUP );
			return;
		}
		$this->notify_staff( $id );
	}

	/**
	 * Send the notices of a request, unless they've been turned off since.
	 *
	 * @param int $id Request ID.
	 * @return void
	 */
	public function notify_staff( $id ): void {
		$request = $this->feedback->find( (int) $id );
		if ( null === $request || ! $this->settings->get()['feedback_notify'] ) {
			return;
		}
		$this->in_site_language(
			function () use ( $request ): void {
				$this->notify( $request );
			}
		);
	}

	/**
	 * Run something in the site's language.
	 *
	 * @param callable(): void $run What to run.
	 * @return void
	 */
	private function in_site_language( callable $run ): void {
		$switched = switch_to_locale( get_locale() );
		try {
			$run();
		} finally {
			if ( $switched ) {
				restore_previous_locale();
			}
		}
	}

	/**
	 * The site's name, as text.
	 *
	 * @return string
	 */
	private static function site(): string {
		return wp_specialchars_decode( (string) get_bloginfo( 'name' ), ENT_QUOTES );
	}

	/**
	 * The acknowledgement.
	 *
	 * @param array<string, mixed> $request Request.
	 * @return array{subject: string, text: string, html: string}
	 */
	public static function acknowledgement( array $request ): array {
		$site      = self::site();
		$reference = Labels::reference( (int) $request['id'] );
		$subject   = sprintf(
			/* translators: 1: site name, 2: the request's reference, e.g. "Request 12". */
			__( '[%1$s] We received your accessibility request (%2$s)', 'accessus' ),
			$site,
			$reference
		);
		$title = __( 'We received your request', 'accessus' );
		$lines = array(
			/* translators: %s: site name. */
			sprintf( __( 'Thank you for contacting %s about accessibility.', 'accessus' ), $site ),
			/* translators: %s: the request's reference, e.g. "Request 12". */
			sprintf( __( 'Your reference is %s. Please use it if you contact us about this request.', 'accessus' ), $reference ),
			'' === (string) ( $request['due_at'] ?? '' )
				? __( 'We’ll reply as soon as we can.', 'accessus' )
				/* translators: %s: a date. */
				: sprintf( __( 'We aim to reply by %s.', 'accessus' ), Labels::when( (string) $request['due_at'], false ) ),
		);
		$why   = sprintf(
			/* translators: %s: site name. */
			__( 'You get this email because this address was given in the accessibility feedback form of %s. If that wasn’t you, you can ignore it.', 'accessus' ),
			$site
		);

		$main = Template::h1( $title );
		foreach ( $lines as $line ) {
			$main .= '<p>' . esc_html( $line ) . '</p>';
		}
		return array(
			'subject' => $subject,
			'text'    => $title . "\n\n" . implode( "\n\n", $lines ) . "\n\n" . $why . "\n",
			'html'    => Template::html( $subject, $main, '<p>' . esc_html( $why ) . '</p>' ),
		);
	}

	/**
	 * The notice to the people who manage feedback.
	 *
	 * @param array<string, mixed> $request Request.
	 * @return array{subject: string, text: string, html: string}
	 */
	public static function notice( array $request ): array {
		$site      = self::site();
		$id        = (int) $request['id'];
		$reference = Labels::reference( $id );
		$subject   = sprintf(
			/* translators: 1: site name, 2: the request's reference, e.g. "Request 12". */
			__( '[%1$s] New accessibility feedback: %2$s', 'accessus' ),
			$site,
			$reference
		);
		$fields = array(
			__( 'Name', 'accessus' )             => '' === (string) $request['name'] ? __( 'Not given', 'accessus' ) : (string) $request['name'],
			__( 'Contact', 'accessus' )          => (string) $request['contact'],
			__( 'Page', 'accessus' )             => '' === (string) $request['page_url'] ? __( 'Not given', 'accessus' ) : (string) $request['page_url'],
			__( 'Preferred format', 'accessus' ) => Labels::format( (string) $request['preferred_format'] ),
		);
		if ( ! empty( $request['due_at'] ) ) {
			$fields[ __( 'Reply due', 'accessus' ) ] = Labels::when( (string) $request['due_at'], false );
		}
		$open = __( 'Open the request', 'accessus' );
		$url  = FeedbackScreen::url( array( 'request' => $id ) );
		$why  = sprintf(
			/* translators: %s: site name. */
			__( 'You get this email because you can manage accessibility feedback on %s. It can be turned off in Accessus > Settings.', 'accessus' ),
			$site
		);

		$text = $reference . "\n\n";
		$main = Template::h1( $reference ) . '<ul>';
		foreach ( $fields as $name => $value ) {
			$text .= $name . ': ' . $value . "\n";
			$main .= '<li>' . esc_html( $name . ': ' . $value ) . '</li>';
		}
		$main .= '</ul>' . Template::h2( __( 'Message', 'accessus' ) );
		$main .= '<p style="white-space:pre-wrap">' . esc_html( (string) $request['message'] ) . '</p>';
		$main .= '<p>' . Template::link( $url, $open ) . '</p>';
		$text .= "\n" . __( 'Message', 'accessus' ) . ":\n" . (string) $request['message'] . "\n\n" . $open . ': ' . $url . "\n\n" . $why . "\n";

		return array(
			'subject' => $subject,
			'text'    => $text,
			'html'    => Template::html( $subject, $main, '<p>' . esc_html( $why ) . '</p>' ),
		);
	}

	/**
	 * Send the acknowledgement.
	 *
	 * @param array<string, mixed> $request Request.
	 * @return void
	 */
	private function acknowledge( array $request ): void {
		$email = (string) $request['contact_email'];
		if ( ! self::safe_address( $email ) ) {
			return;
		}
		$message = self::acknowledgement( $request );
		( $this->send )( $email, $message['subject'], $message['html'], $message['text'], array() );
	}

	/**
	 * Send the notice to each person who can manage feedback.
	 *
	 * @param array<string, mixed> $request Request.
	 * @return void
	 */
	private function notify( array $request ): void {
		$reply   = (string) $request['contact_email'];
		$headers = self::safe_address( $reply ) ? array( 'Reply-To: ' . $reply ) : array();
		$message = self::notice( $request );
		foreach ( self::recipients() as $email ) {
			( $this->send )( $email, $message['subject'], $message['html'], $message['text'], $headers );
		}
	}

	/**
	 * The email addresses of the people who can manage feedback.
	 *
	 * @return string[]
	 */
	public static function recipients(): array {
		$emails = array();
		foreach ( get_users(
			array(
				'capability' => Capabilities::MANAGE_FEEDBACK,
				'fields'     => array( 'user_email' ),
				'number'     => self::MAX_RECIPIENTS,
			)
		) as $user ) {
			$email = (string) $user->user_email;
			if ( self::safe_address( $email ) ) {
				$emails[ strtolower( $email ) ] = $email;
			}
		}
		return array_values( $emails );
	}

	/**
	 * Whether an address can go in a header: a valid email with no line break.
	 *
	 * @param string $email Address.
	 * @return bool
	 */
	public static function safe_address( string $email ): bool {
		return '' !== $email && ! preg_match( '/[\r\n]/', $email ) && false !== is_email( $email );
	}
}
