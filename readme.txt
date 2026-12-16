=== PageLean – Elementor Speed Optimizer & Cleanup ===
Contributors: ravxvx
Tags: elementor, speed, performance, unused css, database cleanup
Requires at least: 6.5
Tested up to: 7.2
Requires PHP: 7.4
Stable tag: 1.0.1
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

Speed up a slow Elementor site: see what slows each page, unload Elementor CSS & JS where it is not used and clean old revisions safely.

== Description ==

**Is your Elementor site slow?** PageLean shows you exactly why, fixes the most common Elementor speed problems and cleans the database bloat Elementor leaves behind – with a backup of everything it deletes.

PageLean is not another widget pack and not a cache plugin. It is a small, focused toolkit for Elementor performance that works next to your cache plugin.

= 1. Page speed audit – see what slows your Elementor pages =

Pick any page and PageLean measures what the browser really has to download:

* DOM size and nesting depth (the "Avoid an excessive DOM size" warning from PageSpeed Insights)
* Number of Elementor elements and widgets on the page
* Every CSS and JavaScript file with its size, and which ones come from Elementor
* Render-blocking scripts in the page head
* Google Fonts and icon fonts (Font Awesome, eicons) loaded by Elementor
* Images without width/height (layout shift) and images that are not lazy-loaded
* Server response time

Tick **Compare** to measure the same page with PageLean speed settings applied – before you switch them on for visitors.

= 2. Speed settings – unload what is not needed =

* **Unload Elementor CSS & JS on pages that are not built with Elementor** – blog posts written in the block editor, archives and search pages stop loading Elementor files. Pages built with Elementor are never touched, and the option pauses itself automatically when you use Elementor Pro theme templates (header, footer, archive, popup).
* **Disable Google Fonts loaded by Elementor** – when your theme already provides fonts.
* **Remove the Elementor icon font (eicons) for visitors.**
* **Limit Elementor revisions** – stop every save from adding another full copy of the page layout to your database.
* **Hide the Elementor Overview dashboard widget.**

Every option is off by default. **Test mode** applies your settings only for logged-in administrators, so you can check the site before visitors see any change. Switch to **Live** when you are happy.

= 3. Unused widgets – a faster, tidier Elementor editor =

PageLean scans all your Elementor content and shows which widgets are used, how often and on which pages. Widgets that are used nowhere can be hidden from the editor panel. Front-end pages always render exactly as before.

= 4. Elementor database cleanup – with one-click restore =

* Old Elementor revisions (keep the newest N per page)
* Leftover Elementor data of deleted posts (orphaned post meta)
* Trashed and auto-draft Elementor templates
* Expired transients
* Regenerate Elementor CSS & data (fixes broken styles after updates)

Every cleanup starts with a dry run that shows how much will be removed. Before anything is deleted, PageLean saves it to a backup in your database. You can **restore** it with one click (original IDs are kept) or **download** it as a JSON Lines file. Nothing is ever deleted without your confirmation.

= 5. Elementor health overview =

Elementor revisions, layout data size, autoloaded options size, generated CSS files and a check of your Elementor performance settings (CSS print method, Google Fonts, font-display, Inline Font Icons, Optimized Markup, element caching) – all counted from your site, nothing estimated.

= WP-CLI =

* `wp pagelean status`
* `wp pagelean audit <url> [--optimized]`
* `wp pagelean cleanup <revisions|orphan_meta|templates|transients|css_cache> [--keep=5] [--yes]`

= Privacy and external services =

PageLean does not connect to any external service and does not send data anywhere. The page audit loads pages of your own site from your own server (a loopback request). No tracking, no account, no upsell.

== Installation ==

1. Install and activate Elementor.
2. In WordPress go to **Plugins › Add New**, search for **PageLean** and click **Install Now**, then **Activate**.
3. Open **PageLean** in the admin menu.
4. Start with **Page speed audit** on your heaviest page.
5. Turn on speed settings in **Test mode**, compare, then switch to **Live** and clear your page cache.
6. Make a full backup, then run the **Cleanup** tasks you need.

== Frequently Asked Questions ==

= Why is my Elementor site so slow? =

The most common reasons are a very large DOM (many nested sections, containers and inner sections), many CSS and JavaScript files, Google Fonts and icon fonts, and a database full of revisions. The PageLean audit shows which of these applies to each page.

= Will PageLean break my design? =

All speed settings are off by default and start in test mode, where only administrators see them. Elementor files are only removed from pages that are not built with Elementor, and never when Elementor theme templates are in use. You can exclude any page by ID.

= Is it safe to delete Elementor revisions? =

PageLean keeps the newest revisions of every page (5 by default) and saves the ones it deletes to a backup that can be restored with one click. We still recommend a full site backup before any database cleanup.

= Does it replace my cache plugin? =

No. PageLean removes things that should not load at all and cleans the database. A page cache plugin is still recommended and works fine together with PageLean.

= Does it work with Elementor Pro? =

Yes. When Pro theme templates (header, footer, single, archive, popup) are used, PageLean keeps Elementor files on every page because those templates need them. Cleanup, audit and widget tools work as usual.

= Does PageLean change my Elementor settings? =

No. The overview reads your Elementor performance settings and explains what to change in Elementor › Settings.

= The audit says the loopback request failed =

Your server cannot load its own pages (often caused by a firewall, basic auth or a maintenance mode). Site Health in Tools › Site Health shows the same problem. Fix the loopback and run the audit again.

== Screenshots ==

1. Overview – Elementor health counted from your database, plus a check of Elementor performance settings.
2. Page speed audit – findings and measurements, before and after PageLean speed settings.
3. Speed settings with test mode.
4. Widget usage – see which Elementor widgets are used and hide unused ones in the editor.
5. Cleanup with dry run counts, confirmation and automatic backup.

== Changelog ==

= 1.0.1 =
* Fix: Elementor's internal widget types (common, common-base, common-optimized, inner section) can no longer be hidden. Hiding them made the Elementor editor fail to load. Sites that already saved them are fixed automatically.
* Fix: the Widgets tab lists only widgets that appear in the Elementor panel.
* Fix: Elementor performance settings now show the value Elementor really uses (its default when nothing is saved), including features such as Inline Font Icons, and all Element Caching durations.
* Fix: "Pages built with Elementor" no longer counts templates, the site kit and trashed pages.
* Tested with Elementor 4.4.3.

= 1.0.0 =
* First release: page speed audit with before/after comparison, unload Elementor where not used, Google Fonts and eicons removal, revision limit, widget usage scanner, database cleanup with restorable backups, WP-CLI commands.

== Upgrade Notice ==

= 1.0.1 =
Fixes an Elementor editor crash after hiding Elementor's internal widgets. Update recommended.

= 1.0.0 =
First release.
