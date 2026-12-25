<?php
/**
 * Main plugin class.
 *
 * @package Accessus
 */

namespace Accessus;

use Accessus\Admin\AboutScreen;
use Accessus\Admin\DashboardScreen;
use Accessus\Api\Adapters\Feedback as ApiFeedback;
use Accessus\Api\Adapters\Groups as ApiGroups;
use Accessus\Api\Adapters\Issues as ApiIssues;
use Accessus\Api\Adapters\Runs as ApiRuns;
use Accessus\Api\Adapters\Statements as ApiStatements;
use Accessus\Api\Adapters\Urls as ApiUrls;
use Accessus\Api\Api;
use Accessus\Admin\Design;
use Accessus\Admin\DogfoodScreen;
use Accessus\Admin\EaaScreen;
use Accessus\Admin\FeedbackScreen;
use Accessus\Admin\FixesScreen;
use Accessus\Admin\IssuesScreen;
use Accessus\Admin\ProMention;
use Accessus\Admin\MigrationNotice;
use Accessus\Admin\Navigation;
use Accessus\Admin\ScanHarness;
use Accessus\Admin\ScanScreen;
use Accessus\Admin\SettingsScreen;
use Accessus\Admin\SpeedScreen;
use Accessus\Admin\SupportScreen;
use Accessus\Admin\Theme;
use Accessus\Support\ProblemReport;
use Accessus\Support\SentReports;
use Accessus\Dashboard\Summary as DashboardSummary;
use Accessus\Dismissals\Policy;
use Accessus\Dogfood\BetaChannel;
use Accessus\Dogfood\Reports as DogfoodReports;
use Accessus\Dismissals\Service as DismissalService;
use Accessus\Editor\ClassicMetabox;
use Accessus\Editor\EditorScan;
use Accessus\Editor\ElementorLink;
use Accessus\Feedback\Form as FeedbackForm;
use Accessus\Feedback\Notifier as FeedbackNotifier;
use Accessus\Feedback\PersonalData as FeedbackPersonalData;
use Accessus\Feedback\RateLimit as FeedbackRateLimit;
use Accessus\Feedback\Submission as FeedbackSubmission;
use Accessus\Feedback\RetentionJob as FeedbackRetention;
use Accessus\Fixes\Runner as FixRunner;
use Accessus\Fixes\Settings as FixSettings;
use Accessus\Frontend\Highlighter;
use Accessus\Health\SiteHealth;
use Accessus\Inventory\InventoryBuilder;
use Accessus\Inventory\InventoryHooks;
use Accessus\Inventory\InventorySettings;
use Accessus\Inventory\InventoryStore;
use Accessus\Inventory\Multilingual;
use Accessus\Inventory\Sources;
use Accessus\Contracts\Registrable;
use Accessus\Database\Migrations;
use Accessus\Database\Migrator;
use Accessus\Lifecycle\Activator;
use Accessus\Lifecycle\SiteDeletion;
use Accessus\Database\Transaction;
use Accessus\Privacy\PolicyText;
use Accessus\Repository\CheckRepository;
use Accessus\Repository\DashboardRepository;
use Accessus\Repository\DismissalRepository;
use Accessus\Repository\FalsePositiveRepository;
use Accessus\Repository\FeedbackRepository;
use Accessus\Repository\FixLogRepository;
use Accessus\Repository\IssueGroupRepository;
use Accessus\Repository\IssueListRepository;
use Accessus\Repository\IssueRepository;
use Accessus\Repository\ScanRunRepository;
use Accessus\Repository\SnapshotRepository;
use Accessus\Repository\UrlRepository;
use Accessus\Scan\AnimatedImageCheck;
use Accessus\Scan\GroupRecount;
use Accessus\Scan\PreviewPromotion;
use Accessus\Scan\ResultsIngestor;
use Accessus\Scan\UrlResolver;
use Accessus\Queue\RunService;
use Accessus\Queue\Staleness;
use Accessus\Repository\ScanQueueRepository;
use Accessus\Rest\InventoryController;
use Accessus\Rest\RunsController;
use Accessus\Rest\DismissalsController;
use Accessus\Rest\FalsePositivesController;
use Accessus\Rest\FixesController;
use Accessus\Rest\DashboardController;
use Accessus\Rest\GroupsController;
use Accessus\Rest\IssueListController;
use Accessus\Rest\IssuesController;
use Accessus\Jobs\JobStatus;
use Accessus\Jobs\Scheduler;
use Accessus\Repository\PreliminaryRepository;
use Accessus\Scan\Fetcher;
use Accessus\Rest\ScanResultsController;
use Accessus\Rest\ScanSettingsController;
use Accessus\Rest\ScanTokenController;
use Accessus\Rest\ScopingController;
use Accessus\Rest\StatementsController;
use Accessus\Repository\StatementRepository;
use Accessus\Statement\Defaults as StatementDefaults;
use Accessus\Statement\Link as StatementLink;
use Accessus\Statement\NonAccessible;
use Accessus\Statement\Publisher as StatementPublisher;
use Accessus\Statement\Renderer as StatementRenderer;
use Accessus\Statement\LegalContent;
use Accessus\Rest\SettingsController;
use Accessus\Rest\SpeedController;
use Accessus\Repository\SpeedRepository;
use Accessus\Speed\Policy as SpeedPolicy;
use Accessus\Rest\SiteHealthController;
use Accessus\Scan\ScanToken;
use Accessus\Scan\ScriptPolicy;
use Accessus\Scan\TemplateSignature;
use Accessus\Settings\GeneralSettings;
use Accessus\Rest\UrlsController;

/**
 * Plugin entry point. init() runs on `plugins_loaded`: it brings the database up
 * to date and registers each service's hooks.
 */
final class Plugin {

	/**
	 * Shared instance.
	 *
	 * @var Plugin|null
	 */
	private static $instance = null;

	/**
	 * Whether init() has already run.
	 *
	 * @var bool
	 */
	private $initialized = false;

	/**
	 * Asset loader, created on first use.
	 *
	 * @var Assets|null
	 */
	private $assets = null;

	/**
	 * The statement's publisher, created on first use.
	 *
	 * @var StatementPublisher|null
	 */
	private $statement_publisher = null;

	/**
	 * Migration runner, created on first use.
	 *
	 * @var Migrator|null
	 */
	private $migrator = null;

	/**
	 * The extension API, made on first use.
	 *
	 * @var Api|null
	 */
	private $api = null;

	/**
	 * The dashboard summary, shared with the API.
	 *
	 * @var DashboardSummary|null
	 */
	private $summary = null;

	/**
	 * Get the shared instance.
	 *
	 * @return Plugin
	 */
	public static function instance(): Plugin {
		if ( null === self::$instance ) {
			self::$instance = new self();
		}
		return self::$instance;
	}

	/**
	 * Initialize the plugin. Safe to call more than once.
	 *
	 * @return void
	 */
	public function init(): void {
		if ( $this->initialized ) {
			return;
		}
		$this->initialized = true;

		// Grants capabilities added by a plugin update, and sets up sites on a
		// network-activated install. One autoloaded option read when up to date.
		Capabilities::register();
		Capabilities::maybe_grant_defaults();
		$this->maybe_update_database();

		foreach ( $this->services() as $service ) {
			$service->register();
		}

		/**
		 * The plugin is ready: its database is up to date and its services are
		 * hooked. Add-ons start here (docs/dev/extending.md).
		 *
		 * @param Api $api The extension API.
		 */
		do_action( 'accessus_loaded', $this->api() );
	}

	/**
	 * The extension API, for add-ons (docs/dev/extending.md).
	 *
	 * @return Api
	 */
	public function api(): Api {
		if ( null === $this->api ) {
			global $wpdb;
			$summary   = $this->summary;
			$this->api = new Api(
				new ApiIssues( new IssueRepository( $wpdb ), new IssueListRepository( $wpdb ) ),
				new ApiGroups( new IssueGroupRepository( $wpdb ) ),
				new ApiUrls( new UrlRepository( $wpdb ) ),
				new ApiRuns( new ScanRunRepository( $wpdb ) ),
				new ApiStatements( new StatementRepository( $wpdb ) ),
				new ApiFeedback( new FeedbackRepository( $wpdb ) ),
				static function () use ( $summary ): array {
					return null === $summary ? array() : $summary->get();
				}
			);
		}
		return $this->api;
	}

	/**
	 * Set up the site and run pending migrations when the code is newer than the
	 * database. Covers plugin updates and sites on a network-activated install.
	 *
	 * @return void
	 */
	private function maybe_update_database(): void {
		$migrator = $this->migrator();
		if ( $migrator->needs_update() && $migrator->may_attempt() ) {
			Activator::install_site( $migrator );
		}
	}

	/**
	 * Services whose hooks are registered on init.
	 *
	 * @return Registrable[]
	 */
	private function services(): array {
		global $wpdb;

		// One signature per request, read only when a scan or count needs it.
		$signature     = new TemplateSignature( $wpdb, ACCESSUS_PLUGIN_FILE );
		$staleness     = new Staleness( array( $signature, 'hash' ), Options::rescan_after_days() );
		$runs          = new RunService( new ScanRunRepository( $wpdb ), new ScanQueueRepository( $wpdb ), new UrlRepository( $wpdb ), null, $staleness );
		$dashboard     = new DashboardSummary(
			new SnapshotRepository( $wpdb ),
			new PreliminaryRepository( $wpdb ),
			new DashboardRepository( $wpdb ),
			static function () use ( $wpdb, $runs ): ?array {
				$last = ( new ScanRunRepository( $wpdb ) )->paginate( array(), 1, 1, 'id', 'DESC' );
				return $last ? $runs->stats( (int) $last[0]['id'] ) : null;
			}
		);
		$this->summary = $dashboard;
		// Background jobs on Action Scheduler (M2-07).
		$scheduler = new Scheduler( $this->jobs(), new JobStatus() );

		// Site Health (M2-23), which WordPress also runs from cron.
		$site_health = new SiteHealth( array( $scheduler, 'health' ), new Fetcher( ScanToken::from_options() ) );

		// REST routes register on rest_api_init; REST requests are not is_admin().
		$services = array(
			new UrlsController( new UrlRepository( $wpdb ), new CheckRepository( $wpdb ) ),
			new IssuesController( new IssueRepository( $wpdb ), new UrlRepository( $wpdb ) ),
			new GroupsController( new IssueGroupRepository( $wpdb ) ),
			new IssueListController( new IssueListRepository( $wpdb ) ),
			new DashboardController( $dashboard ),
			new SpeedController( new SpeedRepository( $wpdb ), new SpeedPolicy() ),
			$dashboard,
			new SiteHealthController( $site_health ),
			new SettingsController( new GeneralSettings() ),
			// The EAA Center's wizard (M3-02).
			new ScopingController( new LegalContent() ),
			// Statement drafts and versions (M3-03).
			new StatementsController( new StatementRepository( $wpdb ), new LegalContent(), new NonAccessible( new SnapshotRepository( $wpdb ) ), new StatementDefaults( $wpdb ), $this->statement_publisher() ),
			// The statement page's language on the front end, and the link to it (M3-06).
			$this->statement_publisher(),
			new StatementLink( $this->assets(), $this->statement_publisher() ),
			new FixesController( new FixSettings() ),
			new FixRunner( new FixSettings() ),
			$site_health,
			// Registers its route only with the developer tools on (a debug build).
			new FalsePositivesController( $this->dogfood_reports() ),
			new GroupRecount( new IssueGroupRepository( $wpdb ) ),
			new DismissalsController(
				new DismissalService(
					new DismissalRepository( $wpdb ),
					new IssueRepository( $wpdb ),
					new IssueGroupRepository( $wpdb ),
					new UrlRepository( $wpdb ),
					new Policy(),
					new Transaction( $wpdb )
				),
				new DismissalRepository( $wpdb ),
				new Policy()
			),
			new ScanResultsController(
				new ResultsIngestor(
					new UrlRepository( $wpdb ),
					new IssueRepository( $wpdb ),
					new ScanRunRepository( $wpdb ),
					home_url( '/' ),
					new UrlResolver(),
					new Transaction( $wpdb ),
					new AnimatedImageCheck(),
					new CheckRepository( $wpdb ),
					array( $signature, 'hash' ),
					new IssueGroupRepository( $wpdb ),
					new DismissalRepository( $wpdb )
				),
				ScanToken::from_options(),
				new ScriptPolicy()
			),
			new ScanTokenController( ScanToken::from_options() ),
			new ScanSettingsController( new ScriptPolicy() ),
			new RunsController(
				$runs,
				new ScanRunRepository( $wpdb ),
				ScanToken::from_options()
			),
			new InventoryController( $this->inventory_builder(), new UrlRepository( $wpdb ), new InventorySettings(), $staleness ),
			new InventoryHooks( $this->inventory_sources(), new InventoryStore( new UrlRepository( $wpdb ) ), new UrlRepository( $wpdb ), new InventorySettings() ),
			// Publishing happens in the editor, over REST and from cron.
			new PreviewPromotion(
				new UrlRepository( $wpdb ),
				new IssueRepository( $wpdb ),
				new CheckRepository( $wpdb ),
				new Transaction( $wpdb )
			),
		);

		$services[] = $scheduler;

		// Front end and toolbar; it checks the user itself.
		$services[] = new Highlighter( $this->assets() );

		// WordPress only runs this filter on multisite.
		$services[] = new SiteDeletion();

		// The feedback form (M3-10), and its requests in Tools > Export and
		// Erase Personal Data (M3-09).
		$services[] = new FeedbackForm(
			$this->assets(),
			static function () use ( $wpdb ): FeedbackSubmission {
				return new FeedbackSubmission( new FeedbackRepository( $wpdb ), new FeedbackRateLimit() );
			}
		);
		$services[] = new FeedbackPersonalData( new FeedbackRepository( $wpdb ) );
		// The acknowledgement and the notice of a new request (M3-12).
		$services[] = new FeedbackNotifier( new FeedbackRepository( $wpdb ), new GeneralSettings() );

		if ( is_admin() ) {
			$services[] = new PolicyText();
			$services[] = new MigrationNotice();
			$services[] = new Design( $this->assets() );
			// Dark or light, per person (the top bar's switch).
			$services[] = new Theme();
			// The sections, their tabs, the top bar and the menu.
			$services[] = new Navigation();
			$services[] = new ScanHarness( $this->assets() );
			$services[] = new EditorScan( $this->assets() );
			$services[] = new ClassicMetabox( $this->assets() );
			$services[] = new ElementorLink();
			$services[] = new DashboardScreen( $this->assets() );
			$services[] = new ScanScreen( $this->assets() );
			$services[] = new SpeedScreen( $this->assets() );
			$services[] = new FixesScreen( $this->assets() );
			$services[] = new EaaScreen( $this->assets() );
			$services[] = new FeedbackScreen( new FeedbackRepository( $wpdb ) );
			$services[] = new SettingsScreen( $this->assets() );
			$services[] = new ProMention();
			$services[] = new IssuesScreen( $this->assets() );
			$services[] = new DogfoodScreen( $this->dogfood_reports() );
			// Report a problem: the owner's message and what they add, to the makers.
			$services[] = new SupportScreen( new ProblemReport( array( $dashboard, 'get' ), array( $this->dogfood_reports(), 'rates' ) ), null, new SentReports() );
			$services[] = new AboutScreen();
			$services[] = new BetaChannel();
		}

		return $services;
	}

	/**
	 * Background jobs (Jobs\Job), run by Jobs\Scheduler: the feedback
	 * retention (M3-09). Accessus Pro adds its own jobs (the history, the
	 * digest, the background checks) to its own scheduler, in the same group.
	 *
	 * @return \Accessus\Jobs\Job[]
	 */
	private function jobs(): array {
		global $wpdb;
		return array(
			new FeedbackRetention( new FeedbackRepository( $wpdb ), new GeneralSettings() ),
		);
	}

	/**
	 * Publishes the statement's pages (M3-06), one per request.
	 *
	 * @return StatementPublisher
	 */
	private function statement_publisher(): StatementPublisher {
		global $wpdb;
		if ( null === $this->statement_publisher ) {
			$this->statement_publisher = new StatementPublisher( new StatementRepository( $wpdb ), new StatementRenderer( new LegalContent() ) );
		}
		return $this->statement_publisher;
	}

	/**
	 * Dogfooding reports (M1-21).
	 *
	 * @return DogfoodReports
	 */
	private function dogfood_reports(): DogfoodReports {
		global $wpdb;
		$signature = new TemplateSignature( $wpdb, ACCESSUS_PLUGIN_FILE );
		return new DogfoodReports(
			new FalsePositiveRepository( $wpdb ),
			new IssueRepository( $wpdb ),
			new UrlRepository( $wpdb ),
			array( $signature, 'parts' )
		);
	}

	/**
	 * URL inventory sources.
	 *
	 * @return Sources
	 */
	private function inventory_sources(): Sources {
		global $wpdb;
		return new Sources( $wpdb, new Multilingual() );
	}

	/**
	 * URL inventory builder.
	 *
	 * @return InventoryBuilder
	 */
	private function inventory_builder(): InventoryBuilder {
		global $wpdb;
		return new InventoryBuilder(
			$this->inventory_sources(),
			new InventoryStore( new UrlRepository( $wpdb ) ),
			new UrlRepository( $wpdb ),
			new InventorySettings()
		);
	}

	/**
	 * Migration runner for this site.
	 *
	 * @return Migrator
	 */
	public function migrator(): Migrator {
		if ( null === $this->migrator ) {
			$this->migrator = new Migrator( Migrations::all() );
		}
		return $this->migrator;
	}

	/**
	 * Asset loader for the plugin's built bundles.
	 *
	 * @return Assets
	 */
	public function assets(): Assets {
		if ( null === $this->assets ) {
			$this->assets = new Assets(
				ACCESSUS_PLUGIN_DIR . 'build',
				ACCESSUS_PLUGIN_URL . 'build',
				ACCESSUS_PLUGIN_DIR . 'languages'
			);
		}
		return $this->assets;
	}

	/**
	 * Whether init() has run.
	 *
	 * @return bool
	 */
	public function is_initialized(): bool {
		return $this->initialized;
	}
}
