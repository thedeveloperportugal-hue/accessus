<?php
/**
 * Table definitions.
 *
 * @package Accessus
 */

namespace Accessus\Database;

/**
 * CREATE TABLE statements for every plugin table, in dbDelta format.
 *
 * Format rules for dbDelta: one column per line, two spaces after PRIMARY KEY, KEY (not INDEX),
 * no backticks around column names. All DATETIME columns are UTC.
 */
final class Schema {

	public const URLS         = 'accessus_urls';
	public const ISSUES       = 'accessus_issues';
	public const ISSUE_GROUPS = 'accessus_issue_groups';
	public const DISMISSALS   = 'accessus_dismissals';
	public const SCAN_RUNS    = 'accessus_scan_runs';
	public const SCAN_QUEUE   = 'accessus_scan_queue';
	public const URL_CHECKS   = 'accessus_url_checks';
	public const FP_REPORTS   = 'accessus_fp_reports';
	public const SNAPSHOTS    = 'accessus_snapshots';
	public const FIX_LOG      = 'accessus_fix_log';
	public const FEEDBACK     = 'accessus_feedback';
	public const STATEMENTS   = 'accessus_statements';
	public const SPEED        = 'accessus_speed';

	/**
	 * Base names of all tables, without the site prefix.
	 *
	 * @return string[]
	 */
	public static function tables(): array {
		return array(
			self::URLS,
			self::ISSUES,
			self::ISSUE_GROUPS,
			self::DISMISSALS,
			self::SCAN_RUNS,
			self::SCAN_QUEUE,
			self::URL_CHECKS,
			self::FP_REPORTS,
			self::SNAPSHOTS,
			self::FIX_LOG,
			self::FEEDBACK,
			self::STATEMENTS,
			self::SPEED,
		);
	}

	/**
	 * Full table name for the current site.
	 *
	 * @param string $table Base table name, e.g. Schema::ISSUES.
	 * @return string
	 */
	public static function name( string $table ): string {
		global $wpdb;
		return $wpdb->prefix . $table;
	}

	/**
	 * CREATE TABLE statement for one table.
	 *
	 * @param string $table           Base table name.
	 * @param string $prefix          Site table prefix, e.g. "wp_".
	 * @param string $charset_collate Result of $wpdb->get_charset_collate().
	 * @throws \InvalidArgumentException For an unknown table.
	 * @return string
	 */
	public static function create_table_sql( string $table, string $prefix, string $charset_collate ): string {
		$definitions = self::definitions();
		if ( ! isset( $definitions[ $table ] ) ) {
			throw new \InvalidArgumentException( 'Unknown table: ' . esc_html( $table ) );
		}

		return 'CREATE TABLE ' . $prefix . $table . " (\n" . $definitions[ $table ] . "\n) " . $charset_collate . ';';
	}

	/**
	 * Column and index definitions per table.
	 *
	 * @return array<string, string>
	 */
	private static function definitions(): array {
		return array(
			// One row per scannable URL. is_preview: a draft's preview URL, kept out
			// of site-wide lists until the post is published (M1-10). source,
			// exclude_reason, inventoried_at: set by the URL inventory (M1-11).
			// watch_due_at, watch_reason: marked for a watchdog check by change
			// detection (migration 11, M2-08); last_watchdog_at: when it last ran;
			// watch_error: why the last check failed (migration 12, M2-10).
			self::URLS         => 'id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
url text NOT NULL,
url_hash char(64) NOT NULL,
object_type varchar(32) NOT NULL DEFAULT \'\',
object_subtype varchar(64) NOT NULL DEFAULT \'\',
object_id bigint(20) unsigned NOT NULL DEFAULT 0,
lang varchar(20) NOT NULL DEFAULT \'\',
status varchar(20) NOT NULL DEFAULT \'active\',
content_fp char(64) DEFAULT NULL,
template_fp char(64) DEFAULT NULL,
last_scan_at datetime DEFAULT NULL,
last_scan_status varchar(20) NOT NULL DEFAULT \'\',
last_scan_error varchar(255) NOT NULL DEFAULT \'\',
last_watchdog_at datetime DEFAULT NULL,
watch_due_at datetime DEFAULT NULL,
watch_reason varchar(32) NOT NULL DEFAULT \'\',
watch_error varchar(64) NOT NULL DEFAULT \'\',
is_preview tinyint(1) unsigned NOT NULL DEFAULT 0,
source varchar(20) NOT NULL DEFAULT \'\',
exclude_reason varchar(32) NOT NULL DEFAULT \'\',
inventoried_at datetime DEFAULT NULL,
created_at datetime NOT NULL,
updated_at datetime NOT NULL,
PRIMARY KEY  (id),
UNIQUE KEY url_hash (url_hash),
KEY object (object_type,object_id),
KEY status_scan (status,last_scan_at),
KEY watch_due (watch_due_at),
KEY template_kind (source,object_subtype,last_watchdog_at)',

			// One row per issue per URL per viewport; matched across scans by fingerprint.
			// location_hash: the issue's place on the page without its snippet;
			// dismissal_id, reopen_reason: the dismissal that covers it, or that
			// it was reopened from and why (migration 8, M1-17). path: the element's
			// path, to match watchdog issues (a varchar with a default: SQLite can't
			// add a NOT NULL text column to a table with rows); watchdog findings are rows with
			// source 'watchdog', viewport 'watchdog' and state 'preliminary'
			// (migration 12, M2-10).
			self::ISSUES       => 'id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
url_id bigint(20) unsigned NOT NULL,
rule_id varchar(64) NOT NULL,
fingerprint char(64) NOT NULL,
snippet_hash char(64) NOT NULL,
location_hash char(64) NOT NULL DEFAULT \'\',
group_id bigint(20) unsigned NOT NULL DEFAULT 0,
dismissal_id bigint(20) unsigned NOT NULL DEFAULT 0,
reopen_reason varchar(32) NOT NULL DEFAULT \'\',
viewport varchar(10) NOT NULL DEFAULT \'desktop\',
type varchar(20) NOT NULL,
severity tinyint(3) unsigned NOT NULL,
confidence varchar(10) NOT NULL DEFAULT \'definite\',
source varchar(10) NOT NULL DEFAULT \'engine\',
state varchar(20) NOT NULL DEFAULT \'open\',
selector text NOT NULL,
ancestry text NOT NULL,
xpath text NOT NULL,
snippet text NOT NULL,
landmark varchar(64) NOT NULL DEFAULT \'\',
landmark_selector text NOT NULL,
path varchar(2000) NOT NULL DEFAULT \'\',
details text NOT NULL,
first_seen datetime NOT NULL,
last_seen datetime NOT NULL,
resolved_at datetime DEFAULT NULL,
PRIMARY KEY  (id),
UNIQUE KEY url_fingerprint_viewport (url_id,fingerprint,viewport),
KEY fingerprint (fingerprint),
KEY rule_state (rule_id,state),
KEY group_rule_state (group_id,rule_id,state),
KEY state_severity (state,severity)',

			// Issues grouped across pages (template-level issues such as a footer link).
			// severity, type (migration 9): from the group's issues, so the issues
			// list (M1-18) filters and sorts groups like issues.
			self::ISSUE_GROUPS => 'id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
fingerprint char(64) NOT NULL,
rule_id varchar(64) NOT NULL,
scope varchar(10) NOT NULL DEFAULT \'page\',
state varchar(20) NOT NULL DEFAULT \'open\',
severity tinyint(3) unsigned NOT NULL DEFAULT 4,
type varchar(20) NOT NULL DEFAULT \'violation\',
page_count int(10) unsigned NOT NULL DEFAULT 0,
landmark varchar(64) NOT NULL DEFAULT \'\',
snippet text NOT NULL,
first_seen datetime NOT NULL,
last_seen datetime NOT NULL,
PRIMARY KEY  (id),
UNIQUE KEY fingerprint (fingerprint),
KEY rule_state (rule_id,state),
KEY state_severity (state,severity)',

			// Dismissals, matched by fingerprint so they survive re-scans.
			// rule_id, location_hash, reopened_at, reopened_by, reopen_reason
			// (migration 8, M1-17): what was dismissed, and when and why the
			// dismissal ended; active ones have no reopened_at.
			self::DISMISSALS   => 'id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
fingerprint char(64) NOT NULL,
scope varchar(10) NOT NULL DEFAULT \'page\',
url_id bigint(20) unsigned NOT NULL DEFAULT 0,
rule_id varchar(64) NOT NULL DEFAULT \'\',
snippet_hash char(64) NOT NULL,
location_hash char(64) NOT NULL DEFAULT \'\',
reason varchar(32) NOT NULL,
comment text NOT NULL,
user_id bigint(20) unsigned NOT NULL,
created_at datetime NOT NULL,
reopened_at datetime DEFAULT NULL,
reopened_by bigint(20) unsigned NOT NULL DEFAULT 0,
reopen_reason varchar(32) NOT NULL DEFAULT \'\',
PRIMARY KEY  (id),
KEY fingerprint_scope (fingerprint,scope,url_id),
KEY url_location (url_id,location_hash),
KEY user_id (user_id)',

			// One row per scan run (full-site queue, incremental, editor, passive).
			// throttle_ms, next_claim_ms: the server throttle between page loads (M1-12).
			self::SCAN_RUNS    => 'id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
mode varchar(20) NOT NULL,
state varchar(20) NOT NULL DEFAULT \'pending\',
started_by bigint(20) unsigned NOT NULL DEFAULT 0,
total int(10) unsigned NOT NULL DEFAULT 0,
done int(10) unsigned NOT NULL DEFAULT 0,
failed int(10) unsigned NOT NULL DEFAULT 0,
issues_found int(10) unsigned NOT NULL DEFAULT 0,
throttle_ms int(10) unsigned NOT NULL DEFAULT 1000,
next_claim_ms bigint(20) unsigned NOT NULL DEFAULT 0,
created_at datetime NOT NULL,
started_at datetime DEFAULT NULL,
finished_at datetime DEFAULT NULL,
updated_at datetime NOT NULL,
PRIMARY KEY  (id),
KEY state (state)',

			// URLs waiting to be scanned in a run; browsers lease batches of rows.
			// retry_at: when a failed URL may be tried again (M1-12).
			// duration_ms: how long the browser took for the page; response_ms: how
			// long the server took to answer it (M1-13).
			self::SCAN_QUEUE   => 'id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
run_id bigint(20) unsigned NOT NULL,
url_id bigint(20) unsigned NOT NULL,
state varchar(20) NOT NULL DEFAULT \'queued\',
priority tinyint(3) unsigned NOT NULL DEFAULT 10,
attempts tinyint(3) unsigned NOT NULL DEFAULT 0,
lease_until datetime DEFAULT NULL,
leased_by varchar(64) NOT NULL DEFAULT \'\',
retry_at datetime DEFAULT NULL,
duration_ms int(10) unsigned DEFAULT NULL,
response_ms int(10) unsigned DEFAULT NULL,
error varchar(255) NOT NULL DEFAULT \'\',
updated_at datetime NOT NULL,
PRIMARY KEY  (id),
UNIQUE KEY run_url (run_id,url_id),
KEY claim (run_id,state,priority,id)',

			// Rules that applied to a URL in its last scan, per viewport: the
			// passed-checks score is computed from these and the open issues.
			self::URL_CHECKS   => 'id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
url_id bigint(20) unsigned NOT NULL,
viewport varchar(10) NOT NULL DEFAULT \'desktop\',
applicable text NOT NULL,
scanned_at datetime NOT NULL,
PRIMARY KEY  (id),
UNIQUE KEY url_viewport (url_id,viewport)',

			// False-positive reports from dogfooding (migration 10, M1-21): what the
			// issue was when it was reported, so triage still has it after a rescan.
			self::FP_REPORTS   => 'id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
issue_id bigint(20) unsigned NOT NULL,
url_id bigint(20) unsigned NOT NULL DEFAULT 0,
rule_id varchar(64) NOT NULL,
fingerprint char(64) NOT NULL,
viewport varchar(10) NOT NULL DEFAULT \'desktop\',
page_url text NOT NULL,
selector text NOT NULL,
snippet text NOT NULL,
note text NOT NULL,
user_id bigint(20) unsigned NOT NULL DEFAULT 0,
plugin_version varchar(32) NOT NULL DEFAULT \'\',
created_at datetime NOT NULL,
PRIMARY KEY  (id),
KEY rule_id (rule_id),
KEY issue_id (issue_id)',

			// The site's totals, one row per day in the site's time zone (migration
			// 13, M2-13): inventory pages, scanned ones and those with no open
			// issue; open issues by severity; dismissed and preliminary ones;
			// open site-wide groups; by_rule, JSON of rule => state => count.
			// Issues are counted once per page, whatever the viewports.
			// Daily counts per fix per URL (M2-18), as evidence of remediation.
			self::FIX_LOG      => 'id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
log_date date NOT NULL,
fix_id varchar(40) NOT NULL,
url_id bigint(20) unsigned NOT NULL,
count int(10) unsigned NOT NULL DEFAULT 0,
PRIMARY KEY  (id),
UNIQUE KEY day_fix_url (log_date,fix_id,url_id),
KEY fix_date (fix_id,log_date)',

			self::SNAPSHOTS    => 'id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
snapshot_date date NOT NULL,
pages int(10) unsigned NOT NULL DEFAULT 0,
scanned int(10) unsigned NOT NULL DEFAULT 0,
clean int(10) unsigned NOT NULL DEFAULT 0,
open_issues int(10) unsigned NOT NULL DEFAULT 0,
critical int(10) unsigned NOT NULL DEFAULT 0,
high int(10) unsigned NOT NULL DEFAULT 0,
medium int(10) unsigned NOT NULL DEFAULT 0,
low int(10) unsigned NOT NULL DEFAULT 0,
dismissed int(10) unsigned NOT NULL DEFAULT 0,
preliminary int(10) unsigned NOT NULL DEFAULT 0,
site_wide int(10) unsigned NOT NULL DEFAULT 0,
by_rule text NOT NULL,
created_at datetime NOT NULL,
updated_at datetime NOT NULL,
PRIMARY KEY  (id),
UNIQUE KEY snapshot_date (snapshot_date)',

			// Feedback and accommodation requests from the site's visitors
			// (migration 16, M3-09). contact: what the visitor gave; contact_email:
			// the same, lowercased, when it's an email address, so the privacy
			// tools find a person's requests. status: new, in_progress or
			// resolved; assignee: a user, or 0; due_at: when a reply is due.
			self::FEEDBACK     => 'id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
page_url text NOT NULL,
name varchar(200) NOT NULL DEFAULT \'\',
contact varchar(191) NOT NULL DEFAULT \'\',
contact_email varchar(191) NOT NULL DEFAULT \'\',
message text NOT NULL,
preferred_format varchar(32) NOT NULL DEFAULT \'\',
status varchar(20) NOT NULL DEFAULT \'new\',
assignee bigint(20) unsigned NOT NULL DEFAULT 0,
due_at datetime DEFAULT NULL,
notes text NOT NULL,
resolved_at datetime DEFAULT NULL,
created_at datetime NOT NULL,
updated_at datetime NOT NULL,
PRIMARY KEY  (id),
KEY status_due (status,due_at),
KEY assignee_status (assignee,status),
KEY contact_email (contact_email),
KEY created_at (created_at)',

			// Accessibility statements (migration 17, M3-03): one draft per
			// language (status draft, version 0), and each publish as a new
			// version from 1. data: the fields, as JSON. revision: counts the
			// draft's saves, so two people can't overwrite each other.
			// published_page_id: the WordPress page it was published to (M3-06).
			// baseline (migration 18, M3-07): the types of issue open when a
			// version was published, as JSON, to tell when it goes stale.
			self::STATEMENTS   => 'id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
lang varchar(20) NOT NULL,
version int(10) unsigned NOT NULL DEFAULT 0,
status varchar(20) NOT NULL DEFAULT \'draft\',
data longtext NOT NULL,
revision int(10) unsigned NOT NULL DEFAULT 0,
published_page_id bigint(20) unsigned NOT NULL DEFAULT 0,
published_at datetime DEFAULT NULL,
baseline longtext DEFAULT NULL,
created_by bigint(20) unsigned NOT NULL DEFAULT 0,
created_at datetime NOT NULL,
updated_at datetime NOT NULL,
PRIMARY KEY  (id),
UNIQUE KEY lang_version (lang,version),
KEY status (status,lang)',

			// Page speed checks (migration 19): one row per check, run in the
			// browser like the scans. metrics: the timings, sizes and counts, as
			// JSON; audits: what to improve, as JSON. Accessus keeps a page's
			// latest check; add-ons may keep more (accessus_speed_history).
			self::SPEED        => 'id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
url text NOT NULL,
url_hash char(64) NOT NULL,
score tinyint(3) unsigned NOT NULL DEFAULT 0,
metrics text NOT NULL,
audits longtext NOT NULL,
measured_at datetime NOT NULL,
PRIMARY KEY  (id),
KEY url_time (url_hash,measured_at)',
		);
	}
}
