# PageLean – Elementor Speed Optimizer & Cleanup

WordPress plugin by SmartSite.ie: shows what slows Elementor pages (page audit with before/after comparison), unloads Elementor CSS & JS where it is not used, hides unused widgets in the editor and cleans old revisions and leftover Elementor data with restorable backups.

- Main file: `pagelean.php`, classes in `includes/class-pagelean-*.php` (prefix `PageLean_`), text domain `pagelean`.
- WP-CLI: `wp pagelean status`, `wp pagelean audit <url>`, `wp pagelean cleanup <task>`.
- Release: bump `Version` in `pagelean.php` and `Stable tag` in `readme.txt`, merge, then Actions → "Deploy to WordPress.org" → Run workflow (needs secrets `SVN_USERNAME`, `SVN_PASSWORD` and variable `WPORG_LIVE=true`). Deploy only after wordpress.org has approved the plugin.
