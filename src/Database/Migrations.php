<?php
/**
 * Registry of migrations and plugin tables.
 *
 * @package Accessus
 */

namespace Accessus\Database;

use Accessus\Database\Migrations\AddDismissalTracking;
use Accessus\Database\Migrations\AddFalsePositiveReports;
use Accessus\Database\Migrations\AddFeedback;
use Accessus\Database\Migrations\AddFixLog;
use Accessus\Database\Migrations\AddGroupSeverity;
use Accessus\Database\Migrations\AddInventoryColumns;
use Accessus\Database\Migrations\AddIssueDetails;
use Accessus\Database\Migrations\AddIssueListIndex;
use Accessus\Database\Migrations\AddPreviewUrls;
use Accessus\Database\Migrations\AddPageTiming;
use Accessus\Database\Migrations\AddPreliminaryIssues;
use Accessus\Database\Migrations\AddQueueControls;
use Accessus\Database\Migrations\AddSnapshots;
use Accessus\Database\Migrations\AddSpeed;
use Accessus\Database\Migrations\AddStatementBaseline;
use Accessus\Database\Migrations\AddStatements;
use Accessus\Database\Migrations\AddUrlChecks;
use Accessus\Database\Migrations\AddWatchColumns;
use Accessus\Database\Migrations\CreateTables;

/**
 * Lists every migration and every table the plugin creates.
 *
 * Add new migrations to all() and new tables to Schema::tables(); uninstall
 * drops exactly the tables listed there.
 */
final class Migrations {

	/**
	 * All migrations, in any order (the runner sorts by version).
	 *
	 * @return Migration[]
	 */
	public static function all(): array {
		return array(
			new CreateTables(),
			new AddIssueDetails(),
			new AddUrlChecks(),
			new AddPreviewUrls(),
			new AddInventoryColumns(),
			new AddQueueControls(),
			new AddPageTiming(),
			new AddDismissalTracking(),
			new AddGroupSeverity(),
			new AddFalsePositiveReports(),
			new AddWatchColumns(),
			new AddPreliminaryIssues(),
			new AddSnapshots(),
			new AddIssueListIndex(),
			new AddFixLog(),
			new AddFeedback(),
			new AddStatements(),
			new AddStatementBaseline(),
			new AddSpeed(),
		);
	}

	/**
	 * Base names of the plugin's tables, without the site prefix.
	 *
	 * @return string[]
	 */
	public static function tables(): array {
		return Schema::tables();
	}
}
