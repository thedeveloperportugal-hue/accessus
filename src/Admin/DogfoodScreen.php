<?php
/**
 * "Dogfooding" screen.
 *
 * @package Accessus
 */

namespace Accessus\Admin;

use Accessus\Capabilities;
use Accessus\Contracts\Registrable;
use Accessus\Dogfood\BetaChannel;
use Accessus\Dogfood\Reports;
use Accessus\Rules\RuleRegistry;
use Accessus\Support\DevTools;

/**
 * Accessus > Dogfooding (M1-21, developer tools only): the false-positive
 * rate per rule on this site, the latest false-positive reports, and the
 * triage report as a JSON download for the weekly triage. Server-rendered,
 * no JavaScript.
 */
final class DogfoodScreen implements Registrable {

	/** Menu slug. */
	public const PAGE = 'accessus-dogfood';

	/** Action name of the download (admin-post.php). */
	public const DOWNLOAD = 'accessus_dogfood_report';

	/** Reports shown on the screen. */
	public const SHOWN = 50;

	/**
	 * Reports.
	 *
	 * @var Reports
	 */
	private $reports;

	/**
	 * Beta channel.
	 *
	 * @var BetaChannel
	 */
	private $beta;

	/**
	 * Constructor.
	 *
	 * @param Reports          $reports Reports.
	 * @param BetaChannel|null $beta    Beta channel.
	 */
	public function __construct( Reports $reports, ?BetaChannel $beta = null ) {
		$this->reports = $reports;
		$this->beta    = $beta ?? new BetaChannel();
	}

	/**
	 * Hook the menu and the download, with the developer tools on.
	 *
	 * @return void
	 */
	public function register(): void {
		if ( ! DevTools::enabled() ) {
			return;
		}
		add_action( 'admin_menu', array( $this, 'add_page' ), 30 );
		add_action( 'admin_post_' . self::DOWNLOAD, array( $this, 'download' ) );
	}

	/**
	 * Add the page under Accessibility.
	 *
	 * @return void
	 */
	public function add_page(): void {
		add_submenu_page( DashboardScreen::PAGE, __( 'Dogfooding', 'accessus' ), __( 'Dogfooding', 'accessus' ), Capabilities::VIEW_REPORTS, self::PAGE, array( $this, 'render' ) );
	}

	/**
	 * Send the triage report as a JSON file.
	 *
	 * @return void
	 */
	public function download(): void {
		if ( ! Capabilities::can( Capabilities::VIEW_REPORTS ) ) {
			wp_die( esc_html__( 'Sorry, you are not allowed to view accessibility reports.', 'accessus' ), 403 );
		}
		check_admin_referer( self::DOWNLOAD );
		$host = (string) wp_parse_url( home_url( '/' ), PHP_URL_HOST );
		nocache_headers();
		// The report holds raw HTML from the site (snippets): never sniffed as HTML.
		send_nosniff_header();
		header( 'Content-Type: application/json; charset=utf-8' );
		header( 'Content-Disposition: attachment; filename="accessus-triage-' . sanitize_file_name( $host ) . '-' . gmdate( 'Y-m-d' ) . '.json"' );
		echo wp_json_encode( $this->reports->triage(), JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- A JSON file download, not HTML.
		exit;
	}

	/**
	 * The beta build and the feedback form, in a beta build.
	 *
	 * @return void
	 */
	private function render_beta(): void {
		$config = BetaChannel::config();
		if ( BetaChannel::enabled() ) {
			$latest = $this->beta->check( time() );
			$newer  = BetaChannel::newer();
			echo '<h2>' . esc_html__( 'Beta builds', 'accessus' ) . '</h2>';
			if ( null !== $newer ) {
				printf(
					'<div class="notice notice-warning inline"><p>%s <a href="%s">%s</a></p></div>',
					/* translators: 1: newer version, 2: this version. */
					esc_html( sprintf( __( 'Beta %1$s is out. This site has %2$s.', 'accessus' ), $newer['version'], ACCESSUS_VERSION ) ),
					esc_url( $newer['url'] ),
					/* translators: %s: version number. */
					esc_html( sprintf( __( 'Download beta %s', 'accessus' ), $newer['version'] ) )
				);
			} elseif ( '' !== $latest['error'] ) {
				/* translators: %s: why the check failed. */
				echo '<p>' . esc_html( sprintf( __( 'The check for a newer beta failed: %s It’s tried again tomorrow.', 'accessus' ), $latest['error'] ) ) . '</p>';
			} else {
				/* translators: %s: version number. */
				echo '<p>' . esc_html( sprintf( __( 'This site has the latest beta, %s.', 'accessus' ), ACCESSUS_VERSION ) ) . '</p>';
			}
		}
		if ( '' !== $config['feedback'] ) {
			if ( ! BetaChannel::enabled() ) {
				echo '<h2>' . esc_html__( 'Beta builds', 'accessus' ) . '</h2>';
			}
			printf(
				'<p><a href="%s">%s</a></p>',
				esc_url( $config['feedback'] ),
				esc_html__( 'Send feedback on the beta', 'accessus' )
			);
		}
	}

	/**
	 * Print the screen.
	 *
	 * @return void
	 */
	public function render(): void {
		if ( ! Capabilities::can( Capabilities::VIEW_REPORTS ) ) {
			wp_die( esc_html__( 'Sorry, you are not allowed to view accessibility reports.', 'accessus' ), 403 );
		}
		$rates    = $this->reports->rates();
		$triage   = $this->reports->triage();
		$download = wp_nonce_url( admin_url( 'admin-post.php?action=' . self::DOWNLOAD ), self::DOWNLOAD );
		?>
		<div class="wrap" id="accessus-dogfood-screen">
			<?php Navigation::title( __( 'Dogfooding', 'accessus' ) ); ?>
			<?php // Wide tables scroll in their own box on narrow screens (WCAG 1.4.10), reachable by keyboard. ?>
			<style>.accessus-table-scroll{overflow-x:auto;max-width:100%}.accessus-table-scroll:empty{display:none}.accessus-table-scroll:focus-visible{outline:2px solid var(--wp-admin-theme-color,#2271b1);outline-offset:2px}.accessus-table-scroll code{word-break:break-all}</style>
			<p><?php esc_html_e( 'For the alpha and beta trials. When an issue is wrong, open it on the page (“View on page” in the editor, or “Accessibility issues” in the toolbar) and choose “Report a false positive”. Dismissing an issue with the reason “False positive” counts too. Each week, download the triage report and send it in.', 'accessus' ); ?></p>
			<p><a class="button button-primary" href="<?php echo esc_url( $download ); ?>"><?php esc_html_e( 'Download the triage report (JSON)', 'accessus' ); ?></a></p>
			<?php $this->render_beta(); ?>

			<h2 id="accessus-dogfood-rates"><?php esc_html_e( 'False positives by rule', 'accessus' ); ?></h2>
			<?php if ( empty( $rates ) ) : ?>
				<p><?php esc_html_e( 'No issues found yet. Scan the site from Accessus > Scan.', 'accessus' ); ?></p>
			<?php else : ?>
				<div class="accessus-table-scroll" role="region" tabindex="0" aria-labelledby="accessus-dogfood-rates">
				<table class="widefat striped">
					<caption class="screen-reader-text"><?php esc_html_e( 'False positives by rule, most flagged first', 'accessus' ); ?></caption>
					<thead>
						<tr>
							<th scope="col"><?php esc_html_e( 'Rule', 'accessus' ); ?></th>
							<th scope="col"><?php esc_html_e( 'WCAG', 'accessus' ); ?></th>
							<th scope="col"><?php esc_html_e( 'Issues found', 'accessus' ); ?></th>
							<th scope="col"><?php esc_html_e( 'Pages', 'accessus' ); ?></th>
							<th scope="col"><?php esc_html_e( 'Reported', 'accessus' ); ?></th>
							<th scope="col"><?php esc_html_e( 'Dismissed as false positive', 'accessus' ); ?></th>
							<th scope="col"><?php esc_html_e( 'False-positive rate', 'accessus' ); ?></th>
						</tr>
					</thead>
					<tbody>
						<?php foreach ( $rates as $rate ) : ?>
							<?php $rule = RuleRegistry::get( $rate['rule_id'] ); ?>
							<tr>
								<th scope="row"><code><?php echo esc_html( $rate['rule_id'] ); ?></code></th>
								<td><?php echo esc_html( implode( ', ', (array) ( $rule['wcag'] ?? array() ) ) ); ?></td>
								<td><?php echo esc_html( number_format_i18n( $rate['issues'] ) ); ?></td>
								<td><?php echo esc_html( number_format_i18n( $rate['pages'] ) ); ?></td>
								<td><?php echo esc_html( number_format_i18n( $rate['reported'] ) ); ?></td>
								<td><?php echo esc_html( number_format_i18n( $rate['dismissed'] ) ); ?></td>
								<td><?php echo esc_html( number_format_i18n( $rate['rate'] * 100, 1 ) . '%' ); ?></td>
							</tr>
						<?php endforeach; ?>
					</tbody>
				</table>
				</div>
			<?php endif; ?>

			<h2 id="accessus-dogfood-reports"><?php esc_html_e( 'Latest reports', 'accessus' ); ?></h2>
			<?php if ( empty( $triage['reports'] ) ) : ?>
				<p><?php esc_html_e( 'No false positives reported yet.', 'accessus' ); ?></p>
			<?php else : ?>
				<div class="accessus-table-scroll" role="region" tabindex="0" aria-labelledby="accessus-dogfood-reports">
				<table class="widefat striped">
					<caption class="screen-reader-text"><?php esc_html_e( 'Latest false-positive reports, newest first', 'accessus' ); ?></caption>
					<thead>
						<tr>
							<th scope="col"><?php esc_html_e( 'Rule', 'accessus' ); ?></th>
							<th scope="col"><?php esc_html_e( 'Page', 'accessus' ); ?></th>
							<th scope="col"><?php esc_html_e( 'Code', 'accessus' ); ?></th>
							<th scope="col"><?php esc_html_e( 'Note', 'accessus' ); ?></th>
							<th scope="col"><?php esc_html_e( 'Reported (UTC)', 'accessus' ); ?></th>
						</tr>
					</thead>
					<tbody>
						<?php foreach ( array_slice( $triage['reports'], 0, self::SHOWN ) as $report ) : ?>
							<tr>
								<th scope="row"><code><?php echo esc_html( $report['rule_id'] ); ?></code></th>
								<td><a href="<?php echo esc_url( $report['page_url'] ); ?>"><?php echo esc_html( (string) wp_parse_url( $report['page_url'], PHP_URL_PATH ) ); ?></a></td>
								<td><code><?php echo esc_html( $report['snippet'] ); ?></code></td>
								<td><?php echo esc_html( $report['note'] ); ?></td>
								<td><?php echo esc_html( $report['created_at'] ); ?></td>
							</tr>
						<?php endforeach; ?>
					</tbody>
				</table>
				</div>
			<?php endif; ?>
		</div>
		<?php
	}
}
