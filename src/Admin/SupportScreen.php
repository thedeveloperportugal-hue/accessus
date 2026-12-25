<?php
/**
 * "Report a problem" screen.
 *
 * @package Accessus
 */

namespace Accessus\Admin;

use Accessus\Capabilities;
use Accessus\Contracts\Registrable;
use Accessus\Support\ProblemReport;
use Accessus\Support\SentReports;

/**
 * Accessus > Report a problem: the site's owner tells the plugin's makers
 * what went wrong, or what could be better, and chooses what to add about
 * their site (Support\ProblemReport). Server-rendered, no JavaScript.
 *
 * - **Nothing leaves the site until "Send" is pressed,** and only what the
 *   screen shows: each part's full text is on the screen beside its checkbox.
 * - **Sent by the site's own email** (wp_mail) to accessus@thedeveloper.pt
 *   (`accessus_support_email`), with the reply address the owner gives as
 *   Reply-To. No other service is involved.
 * - **When the site can't send email,** the report is shown to copy, and can
 *   be downloaded as a text file, to send another way.
 * - At most 5 reports an hour per person, sent again ones included.
 * - **Help > Sent reports** (self::SENT_PAGE) keeps the last 30 on the site
 *   (Support\SentReports): read, send again, copy or delete each.
 */
final class SupportScreen implements Registrable {

	/** Menu slug. */
	public const PAGE = 'accessus-support';

	/** Action of the form (admin-post.php). */
	public const SEND = 'accessus_support_send';

	/** Menu slug of Help > Sent reports. */
	public const SENT_PAGE = 'accessus-support-sent';

	/** Action of the Sent reports' buttons (admin-post.php). */
	public const HISTORY = 'accessus_support_history';

	/** Action of the text download (admin-post.php). */
	public const DOWNLOAD = 'accessus_support_download';

	/** Where reports go. */
	public const TO = 'accessus@thedeveloper.pt';

	/** Reports per person per hour. */
	public const PER_HOUR = 5;

	/** How long a result is kept for the screen, in seconds. */
	private const KEEP = 15 * MINUTE_IN_SECONDS;

	/**
	 * Report builder.
	 *
	 * @var ProblemReport
	 */
	private $report;

	/**
	 * Mail sender (wp_mail's signature).
	 *
	 * @var callable
	 */
	private $mail;

	/**
	 * The reports sent from this site, or null to keep none.
	 *
	 * @var SentReports|null
	 */
	private $sent;

	/**
	 * Constructor.
	 *
	 * @param ProblemReport    $report Report builder.
	 * @param callable|null    $mail   Mail sender; defaults to wp_mail.
	 * @param SentReports|null $sent   Where sent reports are kept; null keeps none.
	 */
	public function __construct( ProblemReport $report, ?callable $mail = null, ?SentReports $sent = null ) {
		$this->report = $report;
		$this->mail   = $mail ?? 'wp_mail';
		$this->sent   = $sent;
	}

	/**
	 * Hook the menu, the form and the download.
	 *
	 * @return void
	 */
	public function register(): void {
		// After Settings.
		add_action( 'admin_menu', array( $this, 'add_page' ), 29 );
		add_action( 'admin_post_' . self::SEND, array( $this, 'send' ) );
		add_action( 'admin_post_' . self::DOWNLOAD, array( $this, 'download' ) );
		add_action( 'admin_post_' . self::HISTORY, array( $this, 'history' ) );
	}

	/**
	 * Add the page under Accessibility.
	 *
	 * @return void
	 */
	public function add_page(): void {
		add_submenu_page( DashboardScreen::PAGE, __( 'Report a problem', 'accessus' ), __( 'Report a problem', 'accessus' ), Capabilities::MANAGE_SETTINGS, self::PAGE, array( $this, 'render' ) );
		if ( null !== $this->sent ) {
			add_submenu_page( DashboardScreen::PAGE, __( 'Sent reports', 'accessus' ), __( 'Sent reports', 'accessus' ), Capabilities::MANAGE_SETTINGS, self::SENT_PAGE, array( $this, 'render_sent' ) );
		}
	}

	/**
	 * Where reports go.
	 *
	 * @return string
	 */
	public static function recipient(): string {
		/**
		 * Where problem reports go.
		 *
		 * @param string $email Address.
		 */
		$email = (string) apply_filters( 'accessus_support_email', self::TO );
		return is_email( $email ) ? $email : self::TO;
	}

	/**
	 * The screen's address.
	 *
	 * @param array<string, string> $args Query arguments.
	 * @return string
	 */
	public static function url( array $args = array() ): string {
		return add_query_arg( array( 'page' => self::PAGE ) + $args, admin_url( 'admin.php' ) );
	}

	/**
	 * Sent reports' address.
	 *
	 * @param array<string, string> $args Query arguments.
	 * @return string
	 */
	public static function sent_url( array $args = array() ): string {
		return add_query_arg( array( 'page' => self::SENT_PAGE ) + $args, admin_url( 'admin.php' ) );
	}

	/**
	 * Handle the form: check, build, send, and go back to the screen.
	 *
	 * @return void
	 */
	public function send(): void {
		if ( ! Capabilities::can( Capabilities::MANAGE_SETTINGS ) ) {
			wp_die( esc_html__( 'Sorry, you are not allowed to send problem reports.', 'accessus' ), 403 );
		}
		check_admin_referer( self::SEND );
		wp_safe_redirect( self::url( array( 'sent' => $this->process( wp_unslash( $_POST ), get_current_user_id() ) ) ) ); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- ProblemReport::message() cleans each field it reads.
		exit;
	}

	/**
	 * Send a report from submitted fields.
	 *
	 * @param array<string, mixed> $input Submitted fields.
	 * @param int                  $user  Who sends it.
	 * @return string 'yes', 'failed' (the site couldn't send it), 'missing' (no summary or details) or 'limit'.
	 */
	public function process( array $input, int $user ): string {
		$message = ProblemReport::message( $input );
		$chosen  = array_values( array_intersect( ProblemReport::PARTS, array_map( 'strval', (array) ( $input['parts'] ?? array() ) ) ) );
		set_transient(
			self::key( 'form', $user ),
			array(
				'message' => $message,
				'parts'   => $chosen,
			),
			self::KEEP
		);
		if ( '' === $message['summary'] || '' === $message['details'] ) {
			return 'missing';
		}
		if ( ! self::take_turn( $user ) ) {
			return 'limit';
		}

		$text    = $this->report->text( $message, $chosen );
		$subject = ProblemReport::subject( $message );
		$sent    = $this->mail( $subject, $text, $message['contact'] );
		if ( null !== $this->sent ) {
			$this->sent->add( $subject, self::recipient(), $message['contact'], $text, $sent, $user );
		}
		if ( $sent ) {
			delete_transient( self::key( 'form', $user ) );
			delete_transient( self::key( 'text', $user ) );
			return 'yes';
		}
		set_transient( self::key( 'text', $user ), $text, self::KEEP );
		return 'failed';
	}

	/**
	 * Count a send against the hourly limit.
	 *
	 * @param int $user Who sends.
	 * @return bool False when the limit is reached.
	 */
	private static function take_turn( int $user ): bool {
		$count = (int) get_transient( self::key( 'count', $user ) );
		if ( $count >= self::PER_HOUR ) {
			return false;
		}
		set_transient( self::key( 'count', $user ), $count + 1, HOUR_IN_SECONDS );
		return true;
	}

	/**
	 * Email a report to the plugin's makers.
	 *
	 * @param string $subject  Subject.
	 * @param string $text     Text.
	 * @param string $reply_to Reply address, or ''.
	 * @return bool Whether the site's email accepted it.
	 */
	private function mail( string $subject, string $text, string $reply_to ): bool {
		$headers = array( 'Content-Type: text/plain; charset=UTF-8' );
		if ( '' !== $reply_to && is_email( $reply_to ) ) {
			$headers[] = 'Reply-To: ' . $reply_to;
		}
		return (bool) call_user_func( $this->mail, self::recipient(), $subject, $text, $headers );
	}

	/**
	 * Handle Sent reports' buttons: send again, or delete.
	 *
	 * @return void
	 */
	public function history(): void {
		if ( ! Capabilities::can( Capabilities::MANAGE_SETTINGS ) ) {
			wp_die( esc_html__( 'Sorry, you are not allowed to send problem reports.', 'accessus' ), 403 );
		}
		check_admin_referer( self::HISTORY );
		$op = isset( $_POST['op'] ) ? sanitize_key( wp_unslash( (string) $_POST['op'] ) ) : '';
		$id = isset( $_POST['id'] ) ? sanitize_key( wp_unslash( (string) $_POST['id'] ) ) : '';
		wp_safe_redirect( self::sent_url( array( 'done' => $this->act( $op, $id, get_current_user_id() ) ) ) );
		exit;
	}

	/**
	 * Send a kept report again, or delete it.
	 *
	 * @param string $op   'resend' or 'delete'.
	 * @param string $id   Report id.
	 * @param int    $user Who asks.
	 * @return string 'sent', 'failed', 'limit', 'deleted' or 'missing'.
	 */
	public function act( string $op, string $id, int $user ): string {
		$report = null === $this->sent ? null : $this->sent->get( $id );
		if ( null === $report || null === $this->sent ) {
			return 'missing';
		}
		if ( 'delete' === $op ) {
			$this->sent->delete( $id );
			return 'deleted';
		}
		if ( 'resend' !== $op ) {
			return 'missing';
		}
		if ( ! self::take_turn( $user ) ) {
			return 'limit';
		}
		$sent = $this->mail( $report['subject'], $report['text'], $report['reply_to'] );
		$this->sent->mark( $id, $sent );
		return $sent ? 'sent' : 'failed';
	}

	/**
	 * Download the report that couldn't be sent, as a text file.
	 *
	 * @return void
	 */
	public function download(): void {
		if ( ! Capabilities::can( Capabilities::MANAGE_SETTINGS ) ) {
			wp_die( esc_html__( 'Sorry, you are not allowed to send problem reports.', 'accessus' ), 403 );
		}
		check_admin_referer( self::DOWNLOAD );
		$text = get_transient( self::key( 'text', get_current_user_id() ) );
		if ( ! is_string( $text ) ) {
			wp_safe_redirect( self::url() );
			exit;
		}
		nocache_headers();
		send_nosniff_header();
		header( 'Content-Type: text/plain; charset=utf-8' );
		header( 'Content-Disposition: attachment; filename="accessus-problem-report-' . gmdate( 'Y-m-d' ) . '.txt"' );
		echo $text; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- A plain text download, not HTML.
		exit;
	}

	/**
	 * A transient's name for one person.
	 *
	 * @param string $what What it holds.
	 * @param int    $user Who.
	 * @return string
	 */
	private static function key( string $what, int $user ): string {
		return 'accessus_support_' . $what . '_' . $user;
	}

	/**
	 * The screen.
	 *
	 * @return void
	 */
	public function render(): void {
		if ( ! Capabilities::can( Capabilities::MANAGE_SETTINGS ) ) {
			wp_die( esc_html__( 'Sorry, you are not allowed to send problem reports.', 'accessus' ), 403 );
		}
		$user   = get_current_user_id();
		$sent   = isset( $_GET['sent'] ) ? sanitize_key( wp_unslash( (string) $_GET['sent'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Which result to show.
		$kept   = get_transient( self::key( 'form', $user ) );
		$kept   = is_array( $kept ) ? $kept : array();
		$fields = ( $kept['message'] ?? array() ) + array(
			'type'    => 'bug',
			'summary' => '',
			'details' => '',
			'steps'   => '',
			'page'    => '',
			'contact' => (string) wp_get_current_user()->user_email,
		);
		$chosen = 'yes' === $sent || ! isset( $kept['parts'] ) ? ProblemReport::PARTS : (array) $kept['parts'];
		if ( 'yes' === $sent ) {
			$fields = array_merge(
				$fields,
				array(
					'summary' => '',
					'details' => '',
					'steps'   => '',
					'page'    => '',
				)
			);
		}
		?>
		<div class="wrap" id="accessus-support-screen">
			<?php Navigation::title( __( 'Report a problem', 'accessus' ) ); ?>
			<p class="accessus-support-intro">
				<?php
				printf(
					/* translators: %s: email address. */
					esc_html__( 'Tell us what went wrong, or what could be better. Your report goes by your site’s own email to %s, with the parts you choose below. You see all of it before sending, and nothing is sent until you press “Send the report”.', 'accessus' ),
					'<strong>' . esc_html( self::recipient() ) . '</strong>'
				);
				?>
			</p>
			<?php $this->render_result( $sent ); ?>
			<div class="accessus-support-layout">
			<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" class="accessus-support">
				<input type="hidden" name="action" value="<?php echo esc_attr( self::SEND ); ?>">
				<?php wp_nonce_field( self::SEND ); ?>
				<section class="accessus-support-message" aria-labelledby="accessus-support-message-title">
					<h2 id="accessus-support-message-title"><?php esc_html_e( 'Your message', 'accessus' ); ?></h2>
					<div class="accessus-support-field">
						<label for="accessus-support-type"><?php esc_html_e( 'What is it about?', 'accessus' ); ?></label>
						<select id="accessus-support-type" name="type">
							<?php foreach ( ProblemReport::types() as $value => $label ) : ?>
								<option value="<?php echo esc_attr( $value ); ?>" <?php selected( $fields['type'], $value ); ?>><?php echo esc_html( $label ); ?></option>
							<?php endforeach; ?>
						</select>
					</div>
					<div class="accessus-support-field">
						<label for="accessus-support-summary"><?php esc_html_e( 'In one line', 'accessus' ); ?> <span class="accessus-support-required"><?php esc_html_e( '(required)', 'accessus' ); ?></span></label>
						<input type="text" id="accessus-support-summary" name="summary" required maxlength="200" value="<?php echo esc_attr( $fields['summary'] ); ?>" aria-describedby="accessus-support-summary-help">
						<p class="description" id="accessus-support-summary-help"><?php esc_html_e( 'For example: “The scan stops at 40% on my shop pages”.', 'accessus' ); ?></p>
					</div>
					<div class="accessus-support-field">
						<label for="accessus-support-details"><?php esc_html_e( 'What happened?', 'accessus' ); ?> <span class="accessus-support-required"><?php esc_html_e( '(required)', 'accessus' ); ?></span></label>
						<textarea id="accessus-support-details" name="details" rows="6" required maxlength="<?php echo esc_attr( (string) ProblemReport::MAX_TEXT ); ?>" aria-describedby="accessus-support-details-help"><?php echo esc_textarea( $fields['details'] ); ?></textarea>
						<p class="description" id="accessus-support-details-help"><?php esc_html_e( 'What you expected, and what you saw instead. For an issue you think is wrong, say which one, and why.', 'accessus' ); ?></p>
					</div>
					<div class="accessus-support-field">
						<label for="accessus-support-steps"><?php esc_html_e( 'How can we see it? (optional)', 'accessus' ); ?></label>
						<textarea id="accessus-support-steps" name="steps" rows="4" maxlength="<?php echo esc_attr( (string) ProblemReport::MAX_TEXT ); ?>"><?php echo esc_textarea( $fields['steps'] ); ?></textarea>
					</div>
					<div class="accessus-support-field">
						<label for="accessus-support-page"><?php esc_html_e( 'The page it’s on (optional)', 'accessus' ); ?></label>
						<input type="url" id="accessus-support-page" name="page" value="<?php echo esc_attr( $fields['page'] ); ?>" placeholder="<?php echo esc_attr( home_url( '/' ) ); ?>">
					</div>
					<div class="accessus-support-field">
						<label for="accessus-support-contact"><?php esc_html_e( 'Where we can reply (optional)', 'accessus' ); ?></label>
						<input type="email" id="accessus-support-contact" name="contact" value="<?php echo esc_attr( $fields['contact'] ); ?>" autocomplete="email" aria-describedby="accessus-support-contact-help">
						<p class="description" id="accessus-support-contact-help"><?php esc_html_e( 'Leave it empty if you don’t need an answer.', 'accessus' ); ?></p>
					</div>
				</section>
				<section class="accessus-support-parts" aria-labelledby="accessus-support-parts-title">
					<h2 id="accessus-support-parts-title"><?php esc_html_e( 'What to add about your site', 'accessus' ); ?></h2>
					<p><?php esc_html_e( 'It helps us find the cause. Each part is shown in full: open it to read exactly what is sent. Untick anything you’d rather keep.', 'accessus' ); ?></p>
					<?php foreach ( ProblemReport::titles() as $id => $title ) : ?>
						<div class="accessus-support-part">
							<input type="checkbox" id="accessus-support-part-<?php echo esc_attr( $id ); ?>" name="parts[]" value="<?php echo esc_attr( $id ); ?>" <?php checked( in_array( $id, $chosen, true ) ); ?>>
							<div>
								<label for="accessus-support-part-<?php echo esc_attr( $id ); ?>"><?php echo esc_html( $title ); ?></label>
								<details>
									<summary><?php esc_html_e( 'See what’s sent', 'accessus' ); ?></summary>
									<pre class="accessus-support-preview" tabindex="0"><?php echo esc_html( $this->report->part( $id ) ); ?></pre>
								</details>
							</div>
						</div>
					<?php endforeach; ?>
				</section>
				<p class="accessus-support-actions">
					<button type="submit" class="button button-primary"><?php esc_html_e( 'Send the report', 'accessus' ); ?></button>
				</p>
			</form>
			<?php $this->render_aside(); ?>
			</div>
		</div>
		<?php
	}

	/**
	 * Beside the form: who reads the report, and what helps most.
	 *
	 * @return void
	 */
	private function render_aside(): void {
		?>
		<aside class="accessus-support-aside">
			<section class="accessus-support-about" aria-labelledby="accessus-support-about-title">
				<h2 id="accessus-support-about-title"><?php esc_html_e( 'Who reads it', 'accessus' ); ?></h2>
				<?php if ( Design::credit() ) : ?>
					<p><?php esc_html_e( 'Accessus is made by theDeveloper.pt. Your report goes straight to the people who build it.', 'accessus' ); ?></p>
				<?php else : ?>
					<p><?php esc_html_e( 'Your report goes straight to the people who build Accessus.', 'accessus' ); ?></p>
				<?php endif; ?>
				<dl>
					<dt><?php esc_html_e( 'Email', 'accessus' ); ?></dt>
					<dd><a href="<?php echo esc_url( 'mailto:' . self::recipient() ); ?>"><?php echo esc_html( self::recipient() ); ?></a></dd>
					<?php if ( Design::credit() ) : ?>
						<dt><?php esc_html_e( 'Website', 'accessus' ); ?></dt>
						<dd><a href="<?php echo esc_url( Design::CREDIT_URL ); ?>"><?php esc_html_e( 'Visit theDeveloper.pt', 'accessus' ); ?></a></dd>
					<?php endif; ?>
				</dl>
				<?php if ( null !== $this->sent ) : ?>
					<p><a href="<?php echo esc_url( self::sent_url() ); ?>"><?php esc_html_e( 'See the reports you sent', 'accessus' ); ?></a></p>
				<?php endif; ?>
			</section>
			<section class="accessus-support-tips" aria-labelledby="accessus-support-tips-title">
				<h2 id="accessus-support-tips-title"><?php esc_html_e( 'What helps us most', 'accessus' ); ?></h2>
				<ul>
					<li><?php esc_html_e( 'The address of the page where it happens.', 'accessus' ); ?></li>
					<li><?php esc_html_e( 'What you clicked or typed just before.', 'accessus' ); ?></li>
					<li><?php esc_html_e( 'What you expected, and what happened instead.', 'accessus' ); ?></li>
					<li><?php esc_html_e( 'The exact words of any error message.', 'accessus' ); ?></li>
					<li><?php esc_html_e( 'Whether it happens every time, or only sometimes.', 'accessus' ); ?></li>
				</ul>
			</section>
		</aside>
		<?php
	}

	/**
	 * Help > Sent reports.
	 *
	 * @return void
	 */
	public function render_sent(): void {
		if ( ! Capabilities::can( Capabilities::MANAGE_SETTINGS ) ) {
			wp_die( esc_html__( 'Sorry, you are not allowed to send problem reports.', 'accessus' ), 403 );
		}
		$done    = isset( $_GET['done'] ) ? sanitize_key( wp_unslash( (string) $_GET['done'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Which result to show.
		$reports = null === $this->sent ? array() : $this->sent->all();
		?>
		<div class="wrap" id="accessus-sent-screen">
			<?php Navigation::title( __( 'Sent reports', 'accessus' ) ); ?>
			<p class="accessus-support-intro">
				<?php
				printf(
					/* translators: 1: number of reports kept, 2: email address. */
					esc_html__( 'The last %1$d reports sent from this site to %2$s, newest first. Deleting one here doesn’t delete it from our inbox.', 'accessus' ),
					(int) SentReports::KEEP,
					'<strong>' . esc_html( self::recipient() ) . '</strong>'
				);
				?>
			</p>
			<?php $this->render_done( $done ); ?>
			<?php if ( ! $reports ) : ?>
				<div class="accessus-empty">
					<p><?php esc_html_e( 'No reports sent yet.', 'accessus' ); ?></p>
					<p><a class="button" href="<?php echo esc_url( self::url() ); ?>"><?php esc_html_e( 'Report a problem', 'accessus' ); ?></a></p>
				</div>
			<?php else : ?>
				<ul class="accessus-sent-list">
					<?php foreach ( $reports as $report ) : ?>
						<li class="accessus-sent">
							<div class="accessus-sent__head">
								<h2><?php echo esc_html( self::short_subject( $report['subject'] ) ); ?></h2>
								<span class="accessus-chip <?php echo $report['sent'] ? 'accessus-chip--ok' : 'accessus-chip--bad'; ?>"><?php echo $report['sent'] ? esc_html__( 'Sent', 'accessus' ) : esc_html__( 'Not sent', 'accessus' ); ?></span>
							</div>
							<p class="accessus-sent__meta">
								<?php
								echo esc_html(
									sprintf(
										/* translators: 1: date and time, 2: email address. */
										__( '%1$s · to %2$s', 'accessus' ),
										self::when( $report['time'] ),
										$report['to']
									)
								);
								?>
							</p>
							<details>
								<summary><?php esc_html_e( 'Read the report', 'accessus' ); ?></summary>
								<label class="screen-reader-text" for="accessus-sent-<?php echo esc_attr( $report['id'] ); ?>"><?php esc_html_e( 'The report', 'accessus' ); ?></label>
								<textarea id="accessus-sent-<?php echo esc_attr( $report['id'] ); ?>" class="accessus-support-copy" rows="12" readonly><?php echo esc_textarea( $report['text'] ); ?></textarea>
							</details>
							<div class="accessus-sent__actions">
								<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
									<input type="hidden" name="action" value="<?php echo esc_attr( self::HISTORY ); ?>">
									<input type="hidden" name="id" value="<?php echo esc_attr( $report['id'] ); ?>">
									<?php wp_nonce_field( self::HISTORY ); ?>
									<button type="submit" name="op" value="resend" class="button<?php echo $report['sent'] ? '' : ' button-primary'; ?>"><?php esc_html_e( 'Send again', 'accessus' ); ?></button>
									<button type="button" class="button accessus-copy" data-copy="accessus-sent-<?php echo esc_attr( $report['id'] ); ?>" data-copied="<?php esc_attr_e( 'Copied', 'accessus' ); ?>" hidden><?php esc_html_e( 'Copy the text', 'accessus' ); ?></button>
									<button type="submit" name="op" value="delete" class="button-link accessus-danger-link" data-confirm="<?php esc_attr_e( 'Delete this report from the site? It isn’t deleted from our inbox.', 'accessus' ); ?>"><?php esc_html_e( 'Delete', 'accessus' ); ?></button>
								</form>
							</div>
						</li>
					<?php endforeach; ?>
				</ul>
			<?php endif; ?>
		</div>
		<?php
	}

	/**
	 * A subject without the plugin's prefix.
	 *
	 * @param string $subject Subject.
	 * @return string
	 */
	private static function short_subject( string $subject ): string {
		return (string) preg_replace( '/^\[Accessus problem report\]\s*/', '', $subject );
	}

	/**
	 * A stored UTC time in the site's format and time zone.
	 *
	 * @param string $time 'Y-m-d H:i:s', UTC.
	 * @return string
	 */
	private static function when( string $time ): string {
		$stamp = strtotime( $time . ' UTC' );
		return false === $stamp ? $time : wp_date( get_option( 'date_format' ) . ' ' . get_option( 'time_format' ), $stamp );
	}

	/**
	 * The result of a Sent reports button.
	 *
	 * @param string $done Result.
	 * @return void
	 */
	private function render_done( string $done ): void {
		$messages = array(
			'sent'    => array( 'success', __( 'The report was sent again.', 'accessus' ) ),
			'deleted' => array( 'success', __( 'The report was deleted from this site.', 'accessus' ) ),
			'failed'  => array( 'error', __( 'Your site still couldn’t send the email. Copy the report into an email instead.', 'accessus' ) ),
			'limit'   => array( 'error', __( 'You’ve sent 5 reports in the last hour. Please try again later.', 'accessus' ) ),
			'missing' => array( 'error', __( 'That report is no longer on this site.', 'accessus' ) ),
		);
		if ( isset( $messages[ $done ] ) ) {
			printf(
				'<div class="notice notice-%1$s" role="%2$s"><p>%3$s</p></div>',
				esc_attr( $messages[ $done ][0] ),
				'success' === $messages[ $done ][0] ? 'status' : 'alert',
				esc_html( $messages[ $done ][1] )
			);
		}
	}

	/**
	 * The result of the last send.
	 *
	 * @param string $sent Result.
	 * @return void
	 */
	private function render_result( string $sent ): void {
		switch ( $sent ) {
			case 'yes':
				printf( '<div class="notice notice-success" role="status"><p>%s</p></div>', esc_html__( 'Thank you: your report was sent.', 'accessus' ) );
				return;
			case 'missing':
				printf( '<div class="notice notice-error" role="alert"><p>%s</p></div>', esc_html__( 'Please fill in “In one line” and “What happened?”.', 'accessus' ) );
				return;
			case 'limit':
				printf( '<div class="notice notice-error" role="alert"><p>%s</p></div>', esc_html__( 'You’ve sent 5 reports in the last hour. Please try again later.', 'accessus' ) );
				return;
			case 'failed':
				$text = get_transient( self::key( 'text', get_current_user_id() ) );
				?>
				<div class="notice notice-error accessus-support-failed" role="alert">
					<p><strong><?php esc_html_e( 'Your site couldn’t send the email.', 'accessus' ); ?></strong>
					<?php
					printf(
						/* translators: %s: email address. */
						esc_html__( 'Your report is below: download it, or copy it into an email to %s.', 'accessus' ),
						'<a href="' . esc_url( 'mailto:' . self::recipient() ) . '">' . esc_html( self::recipient() ) . '</a>'
					);
					?>
					</p>
					<?php if ( is_string( $text ) ) : ?>
						<p><a class="button" href="<?php echo esc_url( wp_nonce_url( admin_url( 'admin-post.php?action=' . self::DOWNLOAD ), self::DOWNLOAD ) ); ?>"><?php esc_html_e( 'Download the report', 'accessus' ); ?></a></p>
						<label for="accessus-support-copy"><?php esc_html_e( 'The report', 'accessus' ); ?></label>
						<textarea id="accessus-support-copy" class="accessus-support-copy" rows="10" readonly><?php echo esc_textarea( $text ); ?></textarea>
					<?php endif; ?>
				</div>
				<?php
				return;
		}
	}
}
