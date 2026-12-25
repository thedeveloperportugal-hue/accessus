<?php
/**
 * "Feedback" screen.
 *
 * @package Accessus
 */

namespace Accessus\Admin;

use Accessus\Capabilities;
use Accessus\Contracts\Registrable;
use Accessus\Feedback\Labels;
use Accessus\Repository\FeedbackRepository;

/**
 * Accessus > Feedback (M3-11), for people who can manage feedback: the
 * requests sent through the feedback form, newest first, and each one's
 * page, where it can be read and deleted. Server-rendered; the delete form
 * posts to admin-post.php.
 *
 * Handling requests (status, assignee, reply-by date, notes, CSV) is
 * Accessus Pro's (spec 06, PRO-28): with it, `accessus_feedback_screen`
 * gives the screen to render instead.
 *
 * Everything a visitor typed is shown as text, never as HTML.
 */
final class FeedbackScreen implements Registrable {

	/** Menu slug. */
	public const PAGE = 'accessus-feedback';

	/** The admin-post.php actions. */
	public const DELETE = 'accessus_feedback_delete';

	/** Requests per page of the list. */
	public const PER_PAGE = 20;

	/** Characters of a message shown in the list. */
	public const EXCERPT = 140;

	/** Transient prefix for the last error, per user. */
	private const ERROR = 'accessus_feedback_error_';

	/**
	 * The requests.
	 *
	 * @var FeedbackRepository
	 */
	private $requests;

	/**
	 * Constructor.
	 *
	 * @param FeedbackRepository $requests The requests.
	 */
	public function __construct( FeedbackRepository $requests ) {
		$this->requests = $requests;
	}

	/**
	 * Hook the menu and the form handlers.
	 *
	 * @return void
	 */
	public function register(): void {
		// Before Settings.
		add_action( 'admin_menu', array( $this, 'add_page' ), 27 );
		add_action( 'admin_post_' . self::DELETE, array( $this, 'handle_delete' ) );
	}

	/**
	 * The screen's address.
	 *
	 * @param array<string, string|int> $args Query arguments.
	 * @return string
	 */
	public static function url( array $args = array() ): string {
		return add_query_arg( $args, admin_url( 'admin.php?page=' . self::PAGE ) );
	}

	/**
	 * Add the page under Accessibility, with the number of new requests.
	 *
	 * @return void
	 */
	public function add_page(): void {
		$label = __( 'Feedback', 'accessus' );
		if ( Capabilities::can( Capabilities::MANAGE_FEEDBACK ) ) {
			$new = $this->requests->counts( gmdate( 'Y-m-d H:i:s' ) )['new'];
			if ( $new > 0 ) {
				$label .= sprintf(
					' <span class="awaiting-mod count-%1$d"><span class="pending-count" aria-hidden="true">%2$s</span><span class="screen-reader-text">%3$s</span></span>',
					$new,
					esc_html( number_format_i18n( $new ) ),
					/* translators: %s: number of requests. */
					esc_html( sprintf( _n( '%s new request', '%s new requests', $new, 'accessus' ), number_format_i18n( $new ) ) )
				);
			}
		}
		add_submenu_page( DashboardScreen::PAGE, __( 'Accessibility feedback', 'accessus' ), $label, Capabilities::MANAGE_FEEDBACK, self::PAGE, array( $this, 'render' ) );
	}

	/**
	 * Stop unless the user can manage feedback.
	 *
	 * @return void
	 */
	private static function require_capability(): void {
		if ( ! Capabilities::can( Capabilities::MANAGE_FEEDBACK ) ) {
			wp_die( esc_html__( 'Sorry, you are not allowed to manage accessibility feedback.', 'accessus' ), 403 );
		}
	}

	/**
	 * On admin-post: delete a request, once it's confirmed.
	 *
	 * @return void
	 */
	public function handle_delete(): void {
		self::require_capability();
		$id = isset( $_POST['request'] ) ? absint( $_POST['request'] ) : 0;
		check_admin_referer( self::DELETE . '_' . $id );
		if ( empty( $_POST['confirm'] ) ) {
			set_transient( self::ERROR . get_current_user_id(), __( 'To delete the request, check the box that says you’re sure.', 'accessus' ), MINUTE_IN_SECONDS );
			wp_safe_redirect(
				self::url(
					array(
						'request' => $id,
						'failed'  => 1,
					)
				)
			);
			exit;
		}
		$this->requests->delete( $id );
		wp_safe_redirect( self::url( array( 'deleted' => $id ) ) );
		exit;
	}

	/**
	 * Print the screen: one request, or the list.
	 *
	 * @return void
	 */
	public function render(): void {
		self::require_capability();
		/**
		 * Filters the screen to render instead of this one: Accessus Pro's
		 * inbox, with its workflow (spec 06, PRO-28).
		 *
		 * @param callable|null $screen Renders the whole screen; null for Accessus's.
		 */
		$screen = apply_filters( 'accessus_feedback_screen', null );
		if ( is_callable( $screen ) ) {
			$screen();
			return;
		}
		// phpcs:disable WordPress.Security.NonceVerification.Recommended -- Reading which page to show.
		$id = isset( $_GET['request'] ) ? absint( $_GET['request'] ) : 0;
		?>
		<div class="wrap" id="accessus-feedback-screen">
			<style>.accessus-table-scroll{overflow-x:auto;max-width:100%}.accessus-table-scroll:focus-visible{outline:2px solid var(--wp-admin-theme-color,#2271b1);outline-offset:2px}.accessus-feedback-message{white-space:pre-wrap;overflow-wrap:anywhere;max-width:45em}.accessus-feedback-details{display:grid;grid-template-columns:max-content 1fr;gap:.5em 1.5em;margin:1em 0 2em}.accessus-feedback-details dt{font-weight:600}.accessus-feedback-details dd{margin:0;overflow-wrap:anywhere}.accessus-feedback-filters{display:flex;flex-wrap:wrap;gap:.5em 1em;align-items:end;margin:1em 0}.accessus-feedback-filters label{display:block}.accessus-feedback-field{margin:0 0 1em}.accessus-feedback-field label{display:block;font-weight:600;margin-bottom:.25em}.accessus-feedback-field textarea{width:100%;max-width:45em}.accessus-feedback-field textarea,.accessus-feedback-field input,.accessus-feedback-filters select,.accessus-feedback-field select{border-color:#757575}@media (max-width:600px){.accessus-feedback-details{grid-template-columns:1fr}}</style>
			<?php
			if ( $id > 0 ) {
				$this->render_request( $id );
			} else {
				$this->render_list( max( 1, isset( $_GET['paged'] ) ? absint( $_GET['paged'] ) : 1 ) );
			}
			// phpcs:enable
			?>
		</div>
		<?php
	}

	/**
	 * A notice after a change.
	 *
	 * @param string $type    success or error.
	 * @param string $message Message.
	 * @return void
	 */
	private static function notice( string $type, string $message ): void {
		printf( '<div class="notice notice-%1$s"><p>%2$s</p></div>', esc_attr( $type ), esc_html( $message ) );
	}

	/**
	 * The list of requests, newest first.
	 *
	 * @param int $page Page, from 1.
	 * @return void
	 */
	private function render_list( int $page ): void {
		$now   = gmdate( 'Y-m-d H:i:s' );
		$total = $this->requests->total( array(), $now );
		$pages = max( 1, (int) ceil( $total / self::PER_PAGE ) );
		$page  = min( $page, $pages );
		$rows  = $this->requests->search( array(), $now, self::PER_PAGE, ( $page - 1 ) * self::PER_PAGE );
		?>
		<?php Navigation::title( __( 'Accessibility feedback', 'accessus' ) ); ?>
		<?php
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Showing the result of a change.
		if ( isset( $_GET['deleted'] ) ) {
			self::notice( 'success', __( 'Request deleted.', 'accessus' ) );
		}
		?>
		<?php ProMention::render_inbox(); ?>
		<p><?php esc_html_e( 'Requests sent through the accessibility feedback form. Add the form to a page with the “Accessibility feedback form” block or the [accessus_feedback] shortcode.', 'accessus' ); ?></p>
		<?php if ( has_action( 'accessus_feedback_list_filters' ) ) : ?>
			<form method="get" class="accessus-feedback-filters" aria-label="<?php esc_attr_e( 'Filter requests', 'accessus' ); ?>">
				<input type="hidden" name="page" value="<?php echo esc_attr( self::PAGE ); ?>">
				<?php
				/**
				 * Inside the inbox's filter bar, before its button: an add-on's
				 * own filters, as fields of this GET form (docs/dev/extending.md).
				 *
				 * @param array<string, mixed> $filters The filters in use: none of Accessus's own.
				 */
				do_action( 'accessus_feedback_list_filters', array() );
				?>
				<div><button type="submit" class="button"><?php esc_html_e( 'Filter', 'accessus' ); ?></button></div>
			</form>
		<?php endif; ?>

		<h2 id="accessus-feedback-list-title">
			<?php
			/* translators: %s: number of requests. */
			echo esc_html( sprintf( _n( '%s request', '%s requests', $total, 'accessus' ), number_format_i18n( $total ) ) );
			?>
		</h2>
		<?php if ( ! $rows ) : ?>
			<p class="accessus-empty"><?php esc_html_e( 'No requests yet.', 'accessus' ); ?></p>
		<?php else : ?>
			<div class="accessus-table-scroll" role="region" tabindex="0" aria-labelledby="accessus-feedback-list-title">
			<table class="widefat striped">
				<caption class="screen-reader-text"><?php esc_html_e( 'Feedback requests, newest first', 'accessus' ); ?></caption>
				<thead>
					<tr>
						<th scope="col"><?php esc_html_e( 'Request', 'accessus' ); ?></th>
						<th scope="col"><?php esc_html_e( 'Message', 'accessus' ); ?></th>
						<th scope="col"><?php esc_html_e( 'From', 'accessus' ); ?></th>
						<th scope="col"><?php esc_html_e( 'Sent', 'accessus' ); ?></th>
					</tr>
				</thead>
				<tbody>
					<?php foreach ( $rows as $row ) : ?>
						<tr>
							<th scope="row"><a href="<?php echo esc_url( self::url( array( 'request' => (int) $row['id'] ) ) ); ?>"><?php echo esc_html( Labels::reference( (int) $row['id'] ) ); ?></a></th>
							<td><?php echo esc_html( self::excerpt( (string) $row['message'] ) ); ?></td>
							<td><?php echo esc_html( trim( (string) $row['name'] . ( '' !== (string) $row['name'] ? ', ' : '' ) . (string) $row['contact'] ) ); ?></td>
							<td><?php echo esc_html( Labels::when( (string) $row['created_at'] ) ); ?></td>
						</tr>
					<?php endforeach; ?>
				</tbody>
			</table>
			</div>
			<?php if ( $pages > 1 ) : ?>
				<nav class="tablenav" aria-label="<?php esc_attr_e( 'Pages of requests', 'accessus' ); ?>"><p>
					<?php if ( $page > 1 ) : ?>
						<a class="button" href="<?php echo esc_url( self::url( array( 'paged' => $page - 1 ) ) ); ?>"><?php esc_html_e( 'Previous page', 'accessus' ); ?></a>
					<?php endif; ?>
					<?php
					/* translators: 1: page number, 2: number of pages. */
					echo esc_html( sprintf( __( 'Page %1$s of %2$s', 'accessus' ), number_format_i18n( $page ), number_format_i18n( $pages ) ) );
					?>
					<?php if ( $page < $pages ) : ?>
						<a class="button" href="<?php echo esc_url( self::url( array( 'paged' => $page + 1 ) ) ); ?>"><?php esc_html_e( 'Next page', 'accessus' ); ?></a>
					<?php endif; ?>
				</p></nav>
			<?php endif; ?>
		<?php endif; ?>
		<?php
	}

	/**
	 * One request, to read and delete.
	 *
	 * @param int $id Request ID.
	 * @return void
	 */
	private function render_request( int $id ): void {
		$row  = $this->requests->find( $id );
		$back = '<p><a href="' . esc_url( self::url() ) . '">' . esc_html__( 'Back to all requests', 'accessus' ) . '</a></p>';
		if ( null === $row ) {
			echo '<h1>' . esc_html__( 'Accessibility feedback', 'accessus' ) . '</h1>';
			self::notice( 'error', __( 'That request doesn’t exist. It may have been deleted.', 'accessus' ) );
			echo $back; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped above.
			return;
		}
		$email = (string) $row['contact_email'];
		$error = (string) get_transient( self::ERROR . get_current_user_id() );
		?>
		<h1><?php echo esc_html( Labels::reference( $id ) ); ?></h1>
		<?php
		echo $back; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped above.
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Showing the result of a change.
		if ( isset( $_GET['failed'] ) && '' !== $error ) {
			delete_transient( self::ERROR . get_current_user_id() );
			self::notice( 'error', $error );
		}
		?>
		<dl class="accessus-feedback-details">
			<dt><?php esc_html_e( 'Sent', 'accessus' ); ?></dt>
			<dd><?php echo esc_html( Labels::when( (string) $row['created_at'] ) ); ?></dd>
			<dt><?php esc_html_e( 'Name', 'accessus' ); ?></dt>
			<dd><?php echo esc_html( '' === (string) $row['name'] ? __( 'Not given', 'accessus' ) : (string) $row['name'] ); ?></dd>
			<dt><?php esc_html_e( 'Contact', 'accessus' ); ?></dt>
			<dd>
				<?php if ( '' !== $email ) : ?>
					<a href="<?php echo esc_url( 'mailto:' . rawurlencode( $email ) . '?subject=' . rawurlencode( Labels::reference( $id ) ) ); ?>"><?php echo esc_html( (string) $row['contact'] ); ?></a>
				<?php else : ?>
					<?php echo esc_html( (string) $row['contact'] ); ?>
				<?php endif; ?>
			</dd>
			<dt><?php esc_html_e( 'Page', 'accessus' ); ?></dt>
			<dd>
				<?php if ( '' !== (string) $row['page_url'] && 0 === strpos( (string) $row['page_url'], 'http' ) ) : ?>
					<a href="<?php echo esc_url( (string) $row['page_url'] ); ?>" rel="noreferrer"><?php echo esc_html( (string) $row['page_url'] ); ?></a>
				<?php else : ?>
					<?php esc_html_e( 'Not given', 'accessus' ); ?>
				<?php endif; ?>
			</dd>
			<dt><?php esc_html_e( 'Preferred format', 'accessus' ); ?></dt>
			<dd><?php echo esc_html( Labels::format( (string) $row['preferred_format'] ) ); ?></dd>
			<dt><?php esc_html_e( 'Message', 'accessus' ); ?></dt>
			<dd><div class="accessus-feedback-message"><?php echo esc_html( (string) $row['message'] ); ?></div></dd>
		</dl>

		<h2 id="accessus-feedback-delete"><?php esc_html_e( 'Delete this request', 'accessus' ); ?></h2>
		<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" aria-labelledby="accessus-feedback-delete">
			<input type="hidden" name="action" value="<?php echo esc_attr( self::DELETE ); ?>">
			<input type="hidden" name="request" value="<?php echo esc_attr( (string) $id ); ?>">
			<?php wp_nonce_field( self::DELETE . '_' . $id ); ?>
			<p>
				<input type="checkbox" id="accessus-feedback-confirm" name="confirm" value="1">
				<label for="accessus-feedback-confirm"><?php esc_html_e( 'I’m sure: delete this request. This can’t be undone.', 'accessus' ); ?></label>
			</p>
			<p><button type="submit" class="button"><?php esc_html_e( 'Delete request', 'accessus' ); ?></button></p>
		</form>
		<?php
		/**
		 * After a request on its own screen: an add-on's own sections
		 * (docs/dev/extending.md). The request's message is the person's own
		 * data: show it only to those who can manage feedback, as here.
		 *
		 * @param array<string, mixed> $request The request's row.
		 */
		do_action( 'accessus_feedback_request_after', $row );
	}

	/**
	 * The start of a message, on one line.
	 *
	 * @param string $message Message.
	 * @return string
	 */
	private static function excerpt( string $message ): string {
		$line = trim( (string) preg_replace( '/\s+/u', ' ', $message ) );
		if ( ( function_exists( 'mb_strlen' ) ? mb_strlen( $line, 'UTF-8' ) : strlen( $line ) ) <= self::EXCERPT ) {
			return $line;
		}
		return rtrim( function_exists( 'mb_substr' ) ? mb_substr( $line, 0, self::EXCERPT, 'UTF-8' ) : substr( $line, 0, self::EXCERPT ) ) . '…';
	}
}
