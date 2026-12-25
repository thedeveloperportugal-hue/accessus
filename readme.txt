=== Accessus – European Accessibility Act & WCAG Toolkit ===
Contributors: thedeveloperpt
Tags: accessibility, EAA, WCAG, a11y, accessibility statement
Requires at least: 6.9
Tested up to: 7.2
Requires PHP: 7.4
Stable tag: 1.0.0
License: GPL-2.0-or-later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

Find and fix accessibility problems, and write your European Accessibility Act statement. Every scan runs on your own site: nothing is sent anywhere.

== Description ==

Accessus checks your WordPress site for accessibility problems, helps you fix them where they start, and gives you what the European Accessibility Act (EAA) asks for: an accessibility statement and a way for people to ask for help.

**Everything runs on your site.** The checks ship inside the plugin and run in your own browser while you work. There's no account, no cloud service and no tracking, and no data leaves your site unless you choose to send it.

**No overlay.** The plugin doesn't add a widget for visitors, and it doesn't rewrite your pages as they load. Fixes work through WordPress itself, and logged-out visitors get no plugin code unless a fix you turned on needs it.

**Honest about what automation can do.** Automated checks find a part of the problems WCAG describes, not all of them. The plugin says what it found and where, and never claims your site is compliant.

= Find problems =

* **While you edit:** saving a post or page checks it, and the issues show in the editor's sidebar.
* **Your posts and pages:** Scan site checks each of them from your browser, while you get on with other work, and picks up where it left off if you close the tab.
* **On the page:** View on page highlights each issue on the page itself, from the keyboard too. While you browse your site, the red "Accessibility issues" button in the toolbar shows how many issues the page has; click it to step through them.
* **Grouped:** an issue in your theme's header or footer is one issue, on every page it's on. Dismiss an issue for one page or the whole site, with a note.

= Fix problems =

Six fixes, each one off until you turn it on, each listed with the problems it solves: a skip link, visible focus, the page's language, zoom, warnings for links that open a new window, and a reminder before publishing an image without alternative text.

= The European Accessibility Act =

* **Does it apply to you?** A short set of questions, with a plain-language answer and its reasons. It isn't legal advice.
* **Your accessibility statement,** based on the EU's model statement and the EAA's service information. The problems still open on your site are filled in from the scans, in plain language, and you can edit every word. It's published as an ordinary page, with a footer link block. Like the questions, it isn't legal advice: you check it before you publish it.
* **Languages:** the statement can be written in English. German, French, Spanish, Italian, Dutch and Polish follow as their translations are ready.
* **Feedback and requests:** an accessible form, as a block or shortcode, for people to report a problem or ask for content in another format. Requests are acknowledged by email, listed in Accessus > Feedback, and covered by WordPress's privacy tools.

= Page speed =

A page that loads quickly helps everyone, and most of all people on slow connections, older devices or assistive technology. Accessus > Scan > Page speed measures your home page in your own browser, as a logged-out visitor: a speed score out of 100 (after the method of Google's Lighthouse), the main timings, and what to improve first, in plain language. Nothing is sent to another site. A link opens Google's PageSpeed Insights, if you want its report too.

= Reports =

A dashboard with where your site stands now, a filterable list of issues, and Site Health checks.

Found a problem, or an issue that isn't one? Accessus > Help > Report a problem sends it to us, with the details about your site you choose to add.

= For developers =

Multisite support (per site), a REST API, and a documented extension API for add-ons.

= Accessus Pro =

Accessus is complete on its own. Accessus Pro is a separate, paid add-on for sites that need more:

* **The whole site scanned:** products, other post types, archives and WooCommerce's shop pages, and background checks that notice new problems between scans.
* **Nine more fixes:** tab order, form labels, underlined links, empty searches, "read more" links, autoplaying media, file types on document links, missing titles and repeated tooltips, with a log of what they changed.
* **The statement kept current:** its versions and what changed between them, warnings when it's out of date, and several languages at once.
* **Evidence over time:** the history and trend, CSV export, an email digest and WP-CLI.
* **Teams:** roles for people other than administrators, an inbox with status, owners and reply-by dates for feedback, and a white label for agencies.
* **Page speed for every page:** any page of the site, each page's history, and the results in the CSV file, the digest and WP-CLI.
* **Fix it here:** on the page itself, type an image's alternative text, a link's or button's name, a clearer link text or a frame's title, and save it to the page's content as a revision you can undo; the logo's alternative text goes to the Media Library. For parts made by the theme, it opens the right screen.

Accessus shows previews of Pro's features on its own screens, where they would help: a blurred picture with sample data, what the feature does, and a link to Pro's website. On the page, issues Pro can fix there carry a short note. Hide each one, or all of them in Accessus > Settings. Nothing about Pro appears to your visitors.

== Installation ==

1. Install the plugin from Plugins > Add New, or upload the zip.
2. Activate it. Accessus appears in the admin menu.
3. Open Accessus > Scan and start a scan. Keep the tab open while it runs; it carries on when you come back.
4. Look through the results on the dashboard and in Accessus > Issues, and turn on the fixes you want in Accessus > Fixes.
5. For the EAA, open Accessus > EAA Center: answer the questions, then fill in and publish your statement.

== Frequently Asked Questions ==

= Will this make my site compliant with the EAA or WCAG? =

No plugin can. Automated checks find some of the problems, and others need a person: whether alternative text describes the image, whether the site works with a keyboard and a screen reader. The plugin shows what it found, helps you fix it, and gives you the statement and the feedback form the EAA asks for. The statement describes your site as it is.

= Is the statement legal advice? =

No. Accessus gives you a statement based on the EU's model, filled in from your answers and your scans, and the questions give a plain-language guide to whether the EAA applies. The national laws that apply the EAA can differ, so read the statement before you publish it, name the authority for your country, and ask a lawyer or your national authority if you're not sure.

= Does it send my site's data anywhere? =

No. Scans run in your browser and on your server, and the results stay in your database. The plugin loads no fonts, scripts or images from other sites, and has no tracking. The feedback acknowledgements are sent by your site's own email. The page speed check runs in your browser too; its "Open in PageSpeed Insights" link sends the page's address to Google only if you click it.

The one exception is a problem report you choose to send us, from Accessus > Help > Report a problem. It goes by your site's email to accessus@thedeveloper.pt, with the details you choose to add about your site (WordPress, the server, plugins, the plugin's settings and the issue types found), each shown in full before you send it.

= Is the speed score the same as Lighthouse's? =

Close, but not the same. Accessus works out the score with Lighthouse's method, from what your browser measured while the page loaded: on your own connection, without slowing anything down, with scripts from other sites left out and without your page cache. Use it to compare your pages and to see whether a change made a page faster. Page speed isn't part of WCAG or the EAA, so it doesn't change the accessibility results.

= Is this an overlay or a widget? =

No. Overlays try to change a site for visitors as it loads, and often get in the way of the assistive technology people already use. This plugin helps you fix the site itself.

= Does it work with my page builder, cache or security plugin? =

It's tested with the block editor and full-site editing, the Classic Editor, Elementor, Beaver Builder, WooCommerce, Polylang, TranslatePress, LiteSpeed Cache, W3 Total Cache, Wordfence and Solid Security. Divi, Bricks, WPBakery, WPML, WP Rocket and sites behind Cloudflare are still to be tested. With WooCommerce, Accessus scans your posts and pages; the products and the shop's own pages are scanned with Accessus Pro.

= What happens to the data when I uninstall it? =

It's kept, unless you choose in Accessus > Settings to delete it on uninstall. That includes data Accessus Pro stored, which is kept with Accessus's own. Feedback requests are deleted after the time you set (24 months by default), and the WordPress privacy tools can export or erase a person's requests.

= What's the difference between Accessus and Accessus Pro? =

Accessus scans your posts and pages, has six fixes, and gives you the EAA questions, one statement and the feedback form, for administrators. Accessus checks the speed of the home page. Accessus Pro adds the rest of the site, nine more fixes, fixing common issues right on the page, the statement's upkeep, history and reports, the speed of any page with its history, and roles and workflows for teams. Pro is a separate plugin: Accessus has no locked features, trials or limits. If you stop using Pro, what it stored stays, and comes back with it.

= In which languages can the statement be written? =

English for now. German, French, Spanish, Italian, Dutch and Polish are added as each translation is ready. Until then the EAA Center lists them as not yet available.

== Screenshots ==

1. The dashboard: where the site stands, and what to do first.
2. Issues in the editor's sidebar, after saving.
3. Scan site, checking each post and page.
4. View on page: an issue highlighted on the page, with how to fix it.
5. The fixes, each with the problems it solves.
6. The EAA Center: the questions, and the statement filled in from the scans.
7. The feedback requests.

== Privacy ==

The plugin adds suggested text to Settings > Privacy for your privacy policy. In short:

* It doesn't track visitors, and adds nothing to the site for them unless a fix you turned on needs it.
* Scan results hold page addresses and short pieces of the pages' code, for the people who manage the site.
* Page speed results hold page addresses and how fast they loaded, nothing about visitors.
* The feedback form stores what someone sends (their name if they give it, a way to contact them, the page, the message and the format they asked for) until the retention time you set. To stop misuse, it keeps a scrambled form of the sender's IP address for one day, which can't be turned back into the address.
* Nothing is sent to anyone else, unless you send a problem report from Accessus > Help > Report a problem: then what that screen shows, and only the parts you choose, goes by your site's email to accessus@thedeveloper.pt. It includes your site's address, and the reply address you give, if any. A copy of each report stays on your site, under Help > Sent reports, until you delete it (the last 30 are kept).

== Third-party software ==

* axe-core by Deque Systems, Mozilla Public License 2.0. Source: https://github.com/dequelabs/axe-core. Bundled unmodified in build/engine.js; it runs only in the site owner's browser during scans.
* Action Scheduler by Automattic, GNU General Public License v3.0 or later. Source: https://github.com/woocommerce/action-scheduler. Bundled unmodified in vendor/woocommerce/action-scheduler; it runs the plugin's background jobs. When another plugin (such as WooCommerce) bundles a newer copy, that copy is used.

== Source code ==

The JavaScript in build/ is compiled. Its source, with the tools to build it, is at https://github.com/thedeveloperportugal-hue/accessus.

== Changelog ==

= 1.0.0 =
* First public release: scans in the editor and of every post and page; the highlighter, with the page's issue count in the toolbar; grouped issues and dismissals; six fixes; the page speed check; the dashboard, the issues list and Site Health checks; the EAA Center with the scoping questions and the accessibility statement; the feedback form and its requests; the extension API for add-ons such as Accessus Pro.
