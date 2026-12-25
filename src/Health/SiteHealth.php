<?php
/**
 * Tests on the Tools > Site Health screen.
 *
 * @package Accessus
 */

namespace Accessus\Health;

use Accessus\Contracts\Registrable;
use Accessus\Jobs\JobStatus;
use Accessus\Jobs\Scheduler;
use Accessus\Rest\Controller;
use Accessus\Rest\SiteHealthController;
use Accessus\Scan\Isolation;
use Accessus\Scan\ScanHeaders;
use Accessus\Scan\Fetcher;

/**
 * What the plugin needs from the site (M2-23), as Site Health tests, each
 * with the steps to put it right.
 *
 * - **Over HTTP, so async** (the accessus/v1/site-health routes): whether
 *   the scan frame is allowed, and whether the isolation headers get through.
 * - **Direct:** how WP-Cron runs, and the Action Scheduler backlog.
 *
 * Results follow WordPress's format: `label`, `status` (good, recommended or
 * critical), `badge`, `description`, `actions` and `test`.
 */
final class SiteHealth implements Registrable {

	/** Actions counted in the backlog. */
	private const BACKLOG_LIMIT = 100;

	/**
	 * The scheduled jobs' health, by job ID (Jobs\Scheduler::health()).
	 *
	 * @var callable(): array<string, string>
	 */
	private $health;

	/**
	 * Loopback fetcher.
	 *
	 * @var Fetcher
	 */
	private $fetcher;

	/**
	 * The user tokens are minted for.
	 *
	 * @var callable(): int
	 */
	private $user;

	/**
	 * Actions due at or before a time, up to a limit (Jobs\Scheduler::overdue()).
	 *
	 * @var callable(int, int): int
	 */
	private $overdue;

	/**
	 * Current Unix time.
	 *
	 * @var callable(): int
	 */
	private $clock;

	/**
	 * Constructor.
	 *
	 * @param callable                     $health   The scheduled jobs' health (see the property).
	 * @param Fetcher                      $fetcher  Loopback fetcher.
	 * @param callable(): int|null         $user     The user scan tokens are for; defaults to Fetcher::watch_user().
	 * @param callable(int, int): int|null $overdue  Overdue actions; defaults to Scheduler::overdue().
	 * @param callable(): int|null         $clock    Current Unix time; defaults to time().
	 *
	 * @phpstan-param callable(): array<string, string> $health
	 */
	public function __construct( callable $health, Fetcher $fetcher, ?callable $user = null, ?callable $overdue = null, ?callable $clock = null ) {
		$this->health  = $health;
		$this->fetcher = $fetcher;
		$this->user    = $user ?? array( Fetcher::class, 'watch_user' );
		$this->overdue = $overdue ?? array( Scheduler::class, 'overdue' );
		$this->clock   = $clock ?? 'time';
	}

	/**
	 * Add the tests. WordPress also runs them weekly from cron, so this isn't
	 * only for the admin.
	 *
	 * @return void
	 */
	public function register(): void {
		add_filter( 'site_status_tests', array( $this, 'tests' ) );
	}

	/**
	 * On site_status_tests: the plugin's tests.
	 *
	 * @param mixed $tests Tests, by type.
	 * @return array<string, mixed>
	 */
	public function tests( $tests ): array {
		$tests = is_array( $tests ) ? $tests : array();

		foreach ( array(
			SiteHealthController::SCAN_FRAME => array( __( 'Scans can load pages in a frame', 'accessus' ), array( $this, 'scan_frame' ) ),
			SiteHealthController::ISOLATION  => array( __( 'Isolation headers reach the scan frame', 'accessus' ), array( $this, 'isolation' ) ),
		) as $route => list( $label, $test ) ) {
			$tests['async'][ 'accessus_' . str_replace( '-', '_', $route ) ] = array(
				'label'             => $label,
				'test'              => rest_url( Controller::NAMESPACE . '/site-health/' . $route ),
				'has_rest'          => true,
				'async_direct_test' => $test,
			);
		}

		$direct = array(
			'accessus_cron'    => array( __( 'Scheduled tasks for accessibility checks', 'accessus' ), array( $this, 'cron' ) ),
			'accessus_backlog' => array( __( 'Background job backlog', 'accessus' ), array( $this, 'backlog' ) ),
		);
		foreach ( $direct as $id => list( $label, $test ) ) {
			$tests['direct'][ $id ] = array(
				'label' => $label,
				'test'  => $test,
			);
		}
		return $tests;
	}

	/**
	 * Whether a scan response can be framed by the site.
	 *
	 * @return array<string, mixed>
	 */
	public function scan_frame(): array {
		$test    = 'accessus_scan_frame';
		$fetched = $this->home();
		if ( ! $fetched['ok'] ) {
			return $this->unknown( $test, __( 'Whether scans can load pages in a frame couldn’t be checked', 'accessus' ) );
		}

		$blocker = ScanHeaders::frame_blocker( $fetched['headers'], self::origin() );
		if ( null === $blocker ) {
			return $this->result( $test, 'good', __( 'Scans can load pages in a frame', 'accessus' ), array( __( 'Scans load each page in a frame on the site itself, and nothing blocks it.', 'accessus' ) ) );
		}
		return $this->result(
			$test,
			'critical',
			__( 'The site blocks the frame scans use', 'accessus' ),
			array(
				__( 'Scans load each page in a frame on the site itself. Something outside WordPress, such as the web server or a CDN, adds a header that doesn’t allow that, so scans of these pages will fail.', 'accessus' ),
				/* translators: %s: the HTTP header. */
				sprintf( __( 'The header is: %s', 'accessus' ), $blocker ),
				__( 'Change it to allow the site to frame itself: X-Frame-Options: SAMEORIGIN, or frame-ancestors \'self\' in the Content Security Policy.', 'accessus' ),
			)
		);
	}

	/**
	 * Whether scan responses keep the isolation headers they're given. The
	 * frame has to match the page that scans, such as the block editor.
	 *
	 * @return array<string, mixed>
	 */
	public function isolation(): array {
		$test  = 'accessus_isolation';
		$plain = $this->home();
		$both  = $this->home( Isolation::BOTH );
		if ( ! $plain['ok'] || ! $both['ok'] ) {
			return $this->unknown( $test, __( 'The isolation headers couldn’t be checked', 'accessus' ) );
		}

		$problems = array();
		if ( self::has_header( $plain['headers'], ScanHeaders::DIP ) ) {
			/* translators: %s: an HTTP header's name. */
			$problems[] = sprintf( __( 'The server adds %s to every page. Scans from a page without it can’t read the frame.', 'accessus' ), ScanHeaders::DIP );
		}
		foreach ( array( ScanHeaders::DIP, ScanHeaders::COEP ) as $header ) {
			if ( ! self::has_header( $both['headers'], $header ) ) {
				/* translators: %s: an HTTP header's name. */
				$problems[] = sprintf( __( 'The plugin sends %s, and it doesn’t reach the browser. Scans from the block editor may fail.', 'accessus' ), $header );
			}
		}
		if ( ! $problems ) {
			return $this->result( $test, 'good', __( 'Isolation headers reach the scan frame', 'accessus' ), array( __( 'Scans can match how the block editor is isolated.', 'accessus' ) ) );
		}
		$problems[] = __( 'Check the web server, proxy or CDN settings for these headers.', 'accessus' );
		return $this->result( $test, 'recommended', __( 'Isolation headers don’t reach the scan frame as they should', 'accessus' ), $problems );
	}

	/**
	 * How WP-Cron runs, and whether the jobs keep up with it.
	 *
	 * @return array<string, mixed>
	 */
	public function cron(): array {
		$test   = 'accessus_cron';
		$health = array_values( ( $this->health )() );
		$link   = array( array( 'https://developer.wordpress.org/plugins/cron/hooking-wp-cron-into-the-system-task-scheduler/', __( 'How to set up a real cron job', 'accessus' ) ) );

		if ( 'disabled' === JobStatus::cron_mode() ) {
			if ( in_array( 'stalled', $health, true ) ) {
				return $this->result(
					$test,
					'critical',
					__( 'WP-Cron is turned off and nothing is running it', 'accessus' ),
					array( __( 'DISABLE_WP_CRON is set, so a server cron job has to call wp-cron.php, and the plugin’s scheduled tasks haven’t run for over a day.', 'accessus' ) ),
					$link
				);
			}
			return $this->result( $test, 'good', __( 'A server cron job runs scheduled tasks', 'accessus' ), array( __( 'DISABLE_WP_CRON is set, and the plugin’s scheduled tasks are running.', 'accessus' ) ) );
		}

		if ( array_intersect( array( 'late', 'stalled' ), $health ) ) {
			return $this->result(
				$test,
				'recommended',
				__( 'Scheduled tasks run late on this site', 'accessus' ),
				array( __( 'WP-Cron only runs when someone visits the site, so on a quiet site scheduled tasks run late. A real cron job runs them on time.', 'accessus' ) ),
				$link
			);
		}
		return $this->result(
			$test,
			'good',
			__( 'Scheduled tasks run on time', 'accessus' ),
			array( __( 'WP-Cron runs when someone visits the site, which is enough here so far. If visits are rare, a real cron job keeps scheduled tasks on time.', 'accessus' ) ),
			$link
		);
	}

	/**
	 * Whether the plugin's actions wait to run on Action Scheduler.
	 *
	 * @return array<string, mixed>
	 */
	public function backlog(): array {
		$test = 'accessus_backlog';
		$now  = (int) ( $this->clock )();
		$late = (int) ( $this->overdue )( $now - JobStatus::MIN_GRACE, self::BACKLOG_LIMIT );
		if ( 0 === $late ) {
			return $this->result( $test, 'good', __( 'Background jobs aren’t waiting', 'accessus' ), array( __( 'No accessibility job has been waiting to run for over an hour.', 'accessus' ) ) );
		}

		$stuck = (int) ( $this->overdue )( $now - JobStatus::DAY, self::BACKLOG_LIMIT );
		return $this->result(
			$test,
			$stuck > 0 ? 'critical' : 'recommended',
			$stuck > 0 ? __( 'Background jobs have been waiting for over a day', 'accessus' ) : __( 'Background jobs are waiting to run', 'accessus' ),
			array(
				sprintf(
					/* translators: %s: number of jobs. */
					_n( '%s accessibility job is overdue by more than an hour.', '%s accessibility jobs are overdue by more than an hour.', $late, 'accessus' ),
					number_format_i18n( $late )
				),
				__( 'Jobs share one queue with other plugins that use Action Scheduler, so a long queue or a job that keeps failing can hold them up. Look for overdue or failed actions, and check that WP-Cron runs.', 'accessus' ),
			),
			array( array( admin_url( 'tools.php?page=action-scheduler&status=past-due' ), __( 'Open Scheduled Actions', 'accessus' ) ) )
		);
	}

	/**
	 * Fetch the home page as a scan does.
	 *
	 * @param string $isolation Isolation headers to ask for.
	 * @return array{ok: bool, status: int, html: string, error: string, ms: int, headers: string[]}
	 */
	private function home( string $isolation = Isolation::NONE ): array {
		return $this->fetcher->fetch( home_url( '/' ), (int) ( $this->user )(), $isolation );
	}

	/**
	 * The result when the page needed for a test couldn't be fetched.
	 *
	 * @param string $test  Test ID.
	 * @param string $label Label.
	 * @return array<string, mixed>
	 */
	private function unknown( string $test, string $label ): array {
		return $this->result( $test, 'recommended', $label, array( __( 'The test needs the site to fetch its home page, and that failed. Ask your host to allow the server to connect to its own address, and check that no firewall, security plugin or password protection blocks it.', 'accessus' ) ) );
	}

	/**
	 * A result in Site Health's format.
	 *
	 * @param string                                  $test       Test ID.
	 * @param string                                  $status     good, recommended or critical.
	 * @param string                                  $label      What was found.
	 * @param string[]                                $paragraphs Description, in plain text.
	 * @param array<int, array{0: string, 1: string}> $links      URLs and labels.
	 * @return array<string, mixed>
	 */
	private function result( string $test, string $status, string $label, array $paragraphs, array $links = array() ): array {
		$description = '';
		foreach ( $paragraphs as $paragraph ) {
			$description .= '<p>' . esc_html( $paragraph ) . '</p>';
		}
		$actions = '';
		foreach ( $links as list( $url, $text ) ) {
			$actions .= '<p><a href="' . esc_url( $url ) . '">' . esc_html( $text ) . '</a></p>';
		}
		return array(
			'label'       => $label,
			'status'      => $status,
			'badge'       => array(
				'label' => __( 'Accessibility', 'accessus' ),
				'color' => 'blue',
			),
			'description' => $description,
			'actions'     => $actions,
			'test'        => $test,
		);
	}

	/**
	 * Whether a response has a header.
	 *
	 * @param string[] $lines Header lines.
	 * @param string   $name  Header name.
	 * @return bool
	 */
	private static function has_header( array $lines, string $name ): bool {
		foreach ( $lines as $line ) {
			if ( 0 === stripos( $line, $name . ':' ) ) {
				return true;
			}
		}
		return false;
	}

	/**
	 * The site's origin.
	 *
	 * @return string
	 */
	private static function origin(): string {
		$parts = (array) wp_parse_url( home_url( '/' ) );
		return ( $parts['scheme'] ?? 'https' ) . '://' . ( $parts['host'] ?? '' ) . ( isset( $parts['port'] ) ? ':' . $parts['port'] : '' );
	}
}
