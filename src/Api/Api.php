<?php
/**
 * The extension API.
 *
 * @package Accessus
 */

namespace Accessus\Api;

use Accessus\Admin\DashboardScreen;
use Accessus\Rest\Controller;

/**
 * What an add-on (Accessus Pro, or anyone's) gets from the plugin, handed to
 * it on `accessus_loaded` once the database is up to date. An example is in
 * docs/dev/extending.md.
 *
 * - **Read-only services** (IssueReader, GroupReader, UrlReader, RunReader,
 *   StatementReader, FeedbackReader) over the same queries the plugin's own
 *   screens use. Changes stay inside the plugin.
 * - **The version** follows semantic versioning: a method added is a minor
 *   change, a method changed or removed a major one. tests/php/Unit/
 *   ApiContractTest.php fails when an interface changes without it.
 * - **The rest is hooks,** documented in docs/dev/extending.md: events
 *   (accessus_group_opened, …), capabilities (accessus_register_capabilities),
 *   screens (accessus_admin_screens), REST routes (extend Rest\Controller in
 *   a namespace of the add-on's own), and the screens' slots in JavaScript
 *   (`accessus.issues.columns`, …).
 */
final class Api {

	/** The API's version: major.minor. */
	public const VERSION = '1.10';

	/**
	 * Issues.
	 *
	 * @var IssueReader
	 */
	private $issues;

	/**
	 * Groups.
	 *
	 * @var GroupReader
	 */
	private $groups;

	/**
	 * URLs.
	 *
	 * @var UrlReader
	 */
	private $urls;

	/**
	 * Runs.
	 *
	 * @var RunReader
	 */
	private $runs;

	/**
	 * Statements.
	 *
	 * @var StatementReader
	 */
	private $statements;

	/**
	 * Feedback counts.
	 *
	 * @var FeedbackReader
	 */
	private $feedback;

	/**
	 * The dashboard summary (Dashboard\Summary::get()).
	 *
	 * @var callable(): array<string, mixed>
	 */
	private $summary;

	/**
	 * Constructor.
	 *
	 * @param IssueReader     $issues     Issues.
	 * @param GroupReader     $groups     Groups.
	 * @param UrlReader       $urls       URLs.
	 * @param RunReader       $runs       Runs.
	 * @param StatementReader $statements Statements.
	 * @param FeedbackReader  $feedback   Feedback counts.
	 * @param callable        $summary    The dashboard summary.
	 */
	public function __construct( IssueReader $issues, GroupReader $groups, UrlReader $urls, RunReader $runs, StatementReader $statements, FeedbackReader $feedback, callable $summary ) {
		$this->issues     = $issues;
		$this->groups     = $groups;
		$this->urls       = $urls;
		$this->runs       = $runs;
		$this->statements = $statements;
		$this->feedback   = $feedback;
		$this->summary    = $summary;
	}

	/**
	 * The API's version.
	 *
	 * @return string major.minor
	 */
	public function version(): string {
		return self::VERSION;
	}

	/**
	 * The plugin's version.
	 *
	 * @return string
	 */
	public function plugin_version(): string {
		return defined( 'ACCESSUS_VERSION' ) ? (string) ACCESSUS_VERSION : '';
	}

	/**
	 * Issues.
	 *
	 * @return IssueReader
	 */
	public function issues(): IssueReader {
		return $this->issues;
	}

	/**
	 * Template-level groups.
	 *
	 * @return GroupReader
	 */
	public function groups(): GroupReader {
		return $this->groups;
	}

	/**
	 * Pages.
	 *
	 * @return UrlReader
	 */
	public function urls(): UrlReader {
		return $this->urls;
	}

	/**
	 * Whole-site scans.
	 *
	 * @return RunReader
	 */
	public function runs(): RunReader {
		return $this->runs;
	}

	/**
	 * Statements.
	 *
	 * @return StatementReader
	 */
	public function statements(): StatementReader {
		return $this->statements;
	}

	/**
	 * Feedback counts.
	 *
	 * @return FeedbackReader
	 */
	public function feedback(): FeedbackReader {
		return $this->feedback;
	}

	/**
	 * The dashboard's figures: totals, possible issues, the top issue types,
	 * the last scan and the background jobs, as the dashboard shows them.
	 *
	 * @return array<string, mixed>
	 */
	public function summary(): array {
		return (array) call_user_func( $this->summary );
	}

	/**
	 * The menu an add-on's screens go under (add_submenu_page()'s parent).
	 *
	 * @return string
	 */
	public function admin_parent(): string {
		return DashboardScreen::PAGE;
	}

	/**
	 * The plugin's own REST namespace. An add-on registers its routes in a
	 * namespace of its own, by extending Rest\Controller.
	 *
	 * @return string
	 */
	public function rest_namespace(): string {
		return Controller::NAMESPACE;
	}
}
