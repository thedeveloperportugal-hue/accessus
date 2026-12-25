# Extending Accessus (the extension API)

Add-ons, Accessus Pro first, build on the plugin through this API, not its internals. Everything here is kept stable within a major version of `Accessus\Api\Api::VERSION` (now **1.10**): a method or hook added is a minor change, one changed or removed is a major one. `tests/php/Unit/ApiContractTest.php` pins the PHP side, and fails when it changes without the version.

`tests/e2e/mu-plugins/accessus-test-addon.php` uses every part of it, as an example and as the test (`tests/e2e/wordpress/extension-api.spec.ts`).

## Starting: `accessus_loaded`
Fired once the plugin is ready: its database is up to date and its own hooks are in place. It hands over the `Api` object.

```php
add_action( 'accessus_loaded', function ( \Accessus\Api\Api $api ) {
	if ( version_compare( $api->version(), '1.0', '<' ) ) {
		return; // Needs a newer Accessus: say so in an admin notice.
	}
	$open = $api->issues()->list( array( 'state' => 'open' ), 'severity', 'asc', 1, 20 );
} );
```

When Accessus isn't active or is too old, the action never fires: an add-on should check for it on `plugins_loaded` (later priority) and show a notice.

## The Api object (read-only)
| Method | Gives |
|---|---|
| `version()` | The API's version, `major.minor` |
| `plugin_version()` | Accessus's own version |
| `issues()` | `IssueReader`: `find( $id )`, `list( $filters, $sort, $order, $page, $per_page )` (the Issues screen's list: page issues and template-level groups, with its filters), `by_fingerprint( $fingerprint )` |
| `groups()` | `GroupReader`: `find( $id )`, `by_fingerprint( $fingerprint )` |
| `urls()` | `UrlReader`: `find( $id )`, `by_url( $url )` |
| `runs()` | `RunReader`: `latest()`, `active()` |
| `statements()` | `StatementReader`: `published()` (each language's latest version), `draft( $lang )` |
| `feedback()` | `FeedbackReader`: `counts()` (new, open, overdue). People's messages stay with the inbox and its privacy tools |
| `summary()` | The dashboard's figures: totals, possible issues, the top issue types, the last scan and the background jobs |
| `admin_parent()` | The menu slug for an add-on's screens (`add_submenu_page()`'s parent) |
| `rest_namespace()` | The plugin's REST namespace. An add-on uses one of its own |

**Key on fingerprints, not IDs.** An issue's or group's fingerprint (`docs/dev/fingerprinting.md`) stays the same across scans and regrouping; IDs aren't promised to. The Issues screen's rows carry `fingerprint` too.

Writes stay inside the plugin: an add-on keeps its own data in its own tables.

## Events
| Action | Arguments | When |
|---|---|---|
| `accessus_results_changed` | — | Scan results, dismissals or groups changed |
| `accessus_run_finished` | run ID, its state (`finished` or `cancelled`) | A whole-site scan ended |
| `accessus_group_opened` | fingerprint, rule ID | A template-level group is new, or back after it was resolved or dismissed |
| `accessus_group_resolved` | fingerprint, rule ID | No page has the group's issue any more |
| `accessus_dismissal_created` | dismissal ID, its row | An issue, or a group across the site, was dismissed |
| `accessus_dismissal_removed` | dismissal ID, its row | A dismissal ended; its issues are open again |
| `accessus_snapshot_taken` | day (Y-m-d), totals | Today's snapshot was saved (hourly, one row a day): fired by Accessus Pro's history |
| `accessus_feedback_received` | request ID | A feedback request came in |
| `accessus_statement_published` | language, version | A statement was published |

## What's scanned (since 1.1)
Accessus scans posts and pages. Two filters set the scope, each given every public candidate as its second argument:

```php
add_filter( 'accessus_inventory_post_types', function ( $types, $all ) { return $all; }, 10, 2 );
add_filter( 'accessus_inventory_taxonomies', function ( $taxonomies, $all ) { return $all; }, 10, 2 );
```

- **Post types** in scope are listed in the scan inventory, scanned in the editor (and the classic editor's box), and checked in the background, with their archives. Accessus's own: `post` and `page`. `$all`: every public post type that's a page visitors see.
- **Taxonomies** in scope have their term archives listed. Accessus's own: none. `$all`: every public, publicly queryable taxonomy.
- **WooCommerce's shop, cart, checkout and account pages** are pages, but Accessus leaves them out with the reason `shop`. Clear it with `accessus_inventory_exclude_reason` (return `''` for `shop`). The scan screen counts what's left out, by reason.

This is what Accessus Pro's `ScanScope` does (spec 06, PRO-24).

## Scan results and problem reports (since 1.2)
- **`accessus_scan_results_saved`** (filter): a page's scan results are saved. It gets the ingest's summary, the URL ID, the viewport (`desktop` or `mobile`) and the issues found (`rule_id`, `fingerprint`, `landmark`, `path`, `snippet_hash`, among others), and returns the summary. Accessus Pro settles its possible issues here, on the desktop pass.
- **`accessus_problem_report`** (filter): the Accessus part of a problem report (Accessus > Report a problem), as sections of `name => value` lines by title. Add only what helps support, never personal data. `\Accessus\Support\ProblemReport::flatten()` turns nested values into lines.

## Fixes (since 1.3)
- **`accessus_fixes`** (filter): the fixes, as `\Accessus\Fixes\Fix` objects. Add yours, each with an ID of its own; Accessus's six can't be replaced or removed. They're listed on the Fixes screen, switched on and set up there, with settings in Accessus's `accessus_fixes` option.
- **`accessus_fixes_counted`** (action): what the fixes that are on changed on a page rendered for a scan: the counts by fix ID, the page's URL and the day (Y-m-d). Accessus keeps no record.
- **`accessus_fixes_used`** (filter): each fix's pages over the last 30 days (`[ fix_id => [ 'pages' => n ] ]`), from an add-on's record, for the Fixes screen. It also gets the first day.

## The statement (since 1.4)
Accessus writes one statement, in the site's language (`Statement\Languages::site()`; the editor opens another with `?lang=`), fills it in from the scans when it's created, and keeps only its published version.
- **`accessus_statement_versions_kept`** (filter): how many published versions of a language are kept, 1 by default; 0 keeps them all.
- **`accessus_statement_baseline`** (filter): what's kept with a version when it's published (null by default), for telling later whether it went stale.
- **`accessus_dashboard_notices`** (action): notices at the top of the dashboard.
- The editor's panels: see the slots below.

## Capabilities
```php
add_filter( 'accessus_register_capabilities', function ( array $caps ) {
	return $caps + array( 'accessus_pro_assign' => __( 'Assign issues', 'accessus-pro' ) );
} );
```
They join `Capabilities::can()`. **Since 1.7:** a plugin capability counts only for users with one of the roles of `accessus_capability_roles` (administrators by default; return null for every role, as Accessus Pro's roles do); giving them to other roles is Accessus Pro's Accessus > Roles (`Capabilities::matrix()` and `set_matrix()`). Names are lowercase letters, digits and underscores, 3 to 64; the plugin's own can't be redefined. Grant them once, when the add-on is activated: `\Accessus\Capabilities::grant( array( 'accessus_pro_assign' ) )` gives them to administrators (or to the roles passed).

## Screens
- **A screen under Accessibility:** `add_submenu_page( $api->admin_parent(), … )`.
- **The plugin's look** (`docs/dev/README.md`, "The admin screens' look"):
  ```php
  add_filter( 'accessus_admin_screens', function ( array $screens ) {
  	return $screens + array( 'accessus-pro-tasks' => 'tasks' );
  } );
  ```
  The page gets the stylesheet, the body classes `accessus-ui`, `accessus-ui--tasks` and the person's theme (`accessus-theme-dark`, the default, or `accessus-theme-light`), and the plugin's footer. Use `.wrap` and the same classes (`.button`, `.button-primary`, `.widefat`, `.notice`); put each part in a card with `.accessus-card` (or `.accessus-pro-section`), and a screen's lead in `.accessus-panel`. Your own styles take their colors from the theme's tokens (`var(--ax-ink)`, `var(--ax-surface)`, `var(--ax-muted)`, `var(--ax-accent)` …, listed in `docs/dev/README.md`), so they follow both themes. `accessus_admin_theme` (filter, `'dark'` or `'light'`) sets the theme of anyone who hasn't picked one.
- **Its place in the menu** (since 1.8): the Accessibility menu and the plugin's top bar list eight sections (Overview, Issues, Scan, Fixes, EAA Center, Feedback, Settings, Help; `Admin\Navigation::sections()`). A screen joins one as a tab:
  ```php
  add_filter( 'accessus_admin_tabs', function ( array $tabs ) {
  	$tabs[] = array(
  		'section'    => 'overview',
  		'page'       => 'accessus-pro-tasks',
  		'label'      => __( 'Tasks', 'accessus-pro' ),
  		'capability' => 'accessus_view_reports', // A plugin capability, or a WordPress one.
  	);
  	return $tabs;
  } );
  ```
  The menu then shows one item per section, linking to its first tab the user may open; a section with two or more tabs shows them under its title. Print the title with `\Accessus\Admin\Navigation::title( __( 'Tasks', 'accessus-pro' ) )` instead of an `<h1>`, so the tabs show. A tab whose page wasn't added, or that names an unknown section or a page already listed, is left out. A page in no section stays in the menu, after the sections.
- **Notices:** on the plugin's screens, notices of WordPress and other plugins are folded behind the bar's Notices button. A screen's own notices (`.notice` inside its `.wrap`) stay where they are.
- **About** (Help > About, since 1.8): `accessus_about_rows` (filter) adds rows to "This site", as `label => value` (plain text).
- **The feedback inbox** (server-rendered): Accessus lists the requests to read and delete. `accessus_feedback_list_filters` (a filter bar's GET form, shown only when something hooks it) and `accessus_feedback_request_after` (after a request, with its row). A request's message is the person's data: show it only to those who can manage feedback.
- **Since 1.5:** `accessus_feedback_screen` (filter) gives a callable that renders the whole Feedback screen instead of Accessus's (Accessus Pro's inbox, with its workflow); `accessus_feedback_due_at` (filter) gives a new request's reply-by date, a UTC `Y-m-d H:i:s`, or null for none (Accessus's), with the current Unix time.
- **The footer credit:** `add_filter( 'accessus_footer_credit', '__return_false' )` removes it (Pro's white-label).
- **The menu** (since 1.10): it's named "Accessus" and drawn white on the plugin's red on every admin screen, so it's easy to find. `accessus_menu_title` (filter, `'Accessus'`; an empty name keeps it) renames it, and `add_filter( 'accessus_menu_highlight', '__return_false' )` leaves it in WordPress's colors. Pro's white label gives "Accessibility" and no red.
- **The Pro previews** (`Admin\ProMention`, PRO-31): `add_filter( 'accessus_show_pro_notice', '__return_false' )` hides all of them, and the note on fixing from the front-end highlighter (`page-fix`). Accessus Pro does this; another add-on shouldn't need to.
- **Page speed** (since 1.9): Accessus checks the home page only. `accessus_speed_url_allowed` (filter, `false`, the page's URL) lets another page of the same site be checked; `accessus_speed_any_page` (filter, `false`) tells the screen it may offer them; `accessus_speed_history` (filter, `1`) is how many checks each page keeps, 1 to 500. Only `true` (not a truthy value) allows. The checks are in `Repository\SpeedRepository` (`Speed\Store`: `latest()`, `history()`), and `GET /speed` and `GET /speed/history` serve them.

## REST routes
Extend `\Accessus\Rest\Controller` for its checks: `require_capability()` (401 or 403), `guard()` (rejects unknown parameters with 400), `arg()` (typed, validated arguments), `collection_response()`. Register in a namespace of the add-on's own, such as `accessus-pro/v1`. In JavaScript, `createRestClient()` (`src/js/scanner/rest.ts`) throws a `RestError` with the error's `code`, `status`, `message` and its whole JSON `body` (so `body.data` carries the error's extra data).

## The screens' slots (JavaScript)
Filters on WordPress's JavaScript hooks (`wp.hooks`, `@wordpress/hooks`). Add them before the screen starts: in a script that depends on `wp-hooks` and is enqueued with the screen, or inline after `wp-hooks`.

```js
wp.hooks.addFilter( 'accessus.issues.columns', 'accessus-pro', ( columns ) => [
	...columns,
	{ id: 'assignee', label: __( 'Assignee', 'accessus-pro' ), cell: ( row ) => assignees[ row.fingerprint ] ?? '' },
] );
wp.hooks.addFilter( 'accessus.issues.rowActions', 'accessus-pro', ( actions ) => [
	...actions,
	{ id: 'assign', label: __( 'Assign', 'accessus-pro' ), onClick: ( row ) => openAssign( row ) },
] );
wp.hooks.addFilter( 'accessus.issues.states', 'accessus-pro', ( states ) => [
	...states,
	{ id: 'preliminary', label: __( 'Possible issues', 'accessus-pro' ), badge: __( 'Possible issue', 'accessus-pro' ), note: __( 'Found by the background check.', 'accessus-pro' ) },
] );
wp.hooks.addFilter( 'accessus.dashboard.cards', 'accessus-pro', ( cards ) => [
	...cards,
	{ id: 'tasks', title: __( 'Tasks', 'accessus-pro' ), render: () => fetchTasks().then( renderTasks ) },
] );
```

- **Issues columns:** `{ id, label, cell( row, doc ) }`, at the end of the table. A cell is text, an element, or null.
- **Row actions:** `{ id, label, href( row ) | onClick( row, event ), shows?( row ) }`, as links or buttons under the issue. A link goes only to `http(s):`, `/`, `?` or `#` addresses.
- **Issues downloads (since 1.6):** `accessus.issues.downloads`, `{ id, label, href( query ) }`, links next to the list to files of all the issues matching its filters, kept to them as they change. A link goes only to `http(s):`, `/`, `?` or `#` addresses.
- **Issues states (since 1.2):** `{ id, label, badge?, note? }`: a status of the add-on's own, as an option of the Status filter (after Accessus's) and on the rows in it, with the badge (the label when absent) and the note under it. The id is the state's value in the issues API; Accessus's own (`open`, `dismissed`, `resolved`) can't be redefined.
- **Statement panels (since 1.4):** `accessus.statement.panels`, `{ id, title, render( doc, context ) }`, sections under the statement editor's toolbar, rendered again after publishing. `context` has the statement's `lang`, and `refill()`, which saves the draft and fills it in from the scans again.
- **Dashboard cards:** `{ id, title, render( doc ) }`, as sections at the end: content now, or a promise of it ("Loading…" until then).
- **Page speed panels (since 1.9):** `accessus.speed.panels`, `{ id, title, render( doc, context ) }`, sections after the page's result. `context` has `home`, `current()` (the page shown), `latest()` (each page's latest check), `check( url )` (checks a page and shows it; rejects when the check fails), `show( url )`, and `subscribe( listener )` (called when the page shown changes or a check is saved; returns a function that stops).
- **Highlighter fixes (since 1.10):** `accessus.highlighter.fixes`, `{ id, rules, render( context ) }`: a way to fix an issue from the front-end highlighter, shown under "How to fix" for the rule IDs in `rules` (the first fix listing a rule wins). `context` has the `issue` (`id`, `url_id`, `rule_id`, `selector`, `snippet`, `landmark`; the snippet is the page's HTML, to use as text), the `element` on the page or null, `doc`, and `say( message )`, which announces in the panel's live region. `render` gives an element or null. The panel styles text fields, checkboxes and its buttons (`accessus-hl__button`, `accessus-hl__button--primary`) inside it. The script loads on the front end, where the highlighter does (`Frontend\Highlighter::enabled()`): enqueue it on `wp_enqueue_scripts`, with `wp-hooks`. Fix at the source (the post's content, the Media Library), never by changing the page as it's shown. Accessus Pro's "Fix it here" uses it; without a fix for a rule Pro fixes, Accessus shows a note on Pro, unless the previews are hidden.
- A row has `kind`, `id`, `fingerprint`, `rule_id`, `state`, `url_id` and `url`, among others.
- **Safety:** ids are lowercase letters, digits and hyphens. Text is set as text, never as HTML. An item that's malformed is left out, and a function that throws shows nothing in its place, logged to the console, without stopping the screen.

Bulk actions and extra filters on Issues come with the issue workflow (spec 06, PRO-06 and PRO-07).
