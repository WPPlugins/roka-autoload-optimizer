=== ROKA Autoload Optimizer ===
Contributors: AMIB
Tags: autoload, options, database, performance, optimization
Requires at least: 5.0
Tested up to: 7.1
Requires PHP: 7.0
Stable tag: 2.4
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

Smart optimizer for the autoload status of the WordPress options table.

== Description ==

ROKA Autoload Optimizer analyzes which options your site **actually uses** across 20 real requests, and then rewrites the `autoload` column of the `wp_options` table so that only genuinely used options are loaded on every page — reducing the size of the `alloptions` cache and speeding up your site.

Instead of guessing, the plugin:

* Hooks into every `pre_option_{name}` call to record which options are requested during real page views.
* At the end of each request, inspects the (non-persistent) object cache to also catch options that were loaded **individually and before the plugin started tracking** — i.e. options that cost an extra DB query on every request.
* Stores the raw log in a temporary SQLite database in a protected folder inside the uploads directory (no changes to your main database schema).
* After 20 requests, applies the optimization and saves a per-site completion option so it stops tracking.

**Approval rules used when optimizing:**

* A built-in **core whitelist** of essential options (siteurl, home, blogname, template, stylesheet, active_plugins, cron, etc.) is **always** kept on autoload.
* Other options are autoloaded only if:
  * size **< 100 KB** and used in **≥ 8** of the 20 requests, **or**
  * size **between 100 KB and 300 KB** and used in **≥ 16** of the 20 requests.
* Options larger than 300 KB, or rarely used options, are set to `autoload = 'no'`.
* **Transients are never touched** (`_transient_*` and `_site_transient_*` are excluded).
* A before/after report is stored for 15 days in a transient and shown on the admin page.

The plugin is designed to be **run once and then removed**. After optimization is complete, deactivate and delete it; all files and options are cleaned up automatically on deactivation.

== How it works ==

1. A temporary SQLite database with a random file name is created in `uploads/roka-autoload-optimizer/` (separately for each site).
2. During each request the plugin listens to the `all` action and records every `pre_option_{name}` hook, plus options already present in the object cache without being autoloaded.
3. At `shutdown`, the collected option names are inserted into SQLite together with a per-request ID, and a request counter is incremented.
4. When the counter reaches **20**, the plugin:
   * Reads option usage frequency and option sizes from the main database.
   * Sets `autoload = 'no'` for all non-transient options (except the plugin's own two options).
   * Sets `autoload = 'yes'` for the core whitelist plus approved frequently-used options.
   * Flushes the `alloptions` cache.
   * Stores the before/after report and saves the completion option.
   * Closes and deletes the SQLite database.
5. Once the completion option is set, tracking stops completely.

== Installation ==

1. Upload the `roka-autoload-optimizer` folder to `/wp-content/plugins/`, or install the ZIP via **Plugins → Add New → Upload Plugin**.
2. Activate the plugin through the **Plugins** menu.
3. Make sure the **SQLite3** PHP extension is enabled on your server. If it is not, an admin notice will tell you.
4. Go to **Tools → Autoload Optimizer** and follow the on-screen instructions.
5. Open the most important pages of your site (home, posts, products, cart, contact, etc.) as a normal visitor — preferably in a private/incognito window — until the counter reaches **20 / 20**.
6. When the status shows **Completed and applied**, deactivate and delete the plugin.

== Frequently Asked Questions ==

= Does this plugin require the SQLite3 PHP extension? =

Yes. The plugin uses a small local SQLite database to buffer the tracking log so that your main MySQL database is not written to on every request. If `SQLite3` is not available, the plugin shows an admin notice and does nothing.

= Is it safe to change the autoload column? =

The plugin only touches the `autoload` column, never deletes or renames options. A core whitelist of essential options is always kept on autoload, transients are excluded, and size/frequency thresholds prevent huge or rarely-used options from being autoloaded. The `alloptions` cache is flushed immediately after the update.

= What happens after the optimization is finished? =

A completion option is saved for the site. From that moment on, the plugin stops tracking and creating DB writes. The admin page shows the before/after report. You should then deactivate and delete the plugin.

= Can I run the optimization again? =

Yes. Use the **“Clear logs and restart counting”** button on the plugin page (Tools → Autoload Optimizer). This deletes the SQLite files, resets the completion option, and counting starts again from zero. Repeating is optional and mainly useful after installing new plugins, major site changes, or on high-traffic sites.

= Does it work with a persistent object cache (Redis / Memcached)? =

Hook-based tracking (`pre_option_*`) works normally. However, the extra detection of already-loaded non-autoload options is **skipped** when an external object cache is in use, because the shared cache would otherwise mix data between requests and distort the statistics.

= Is it multisite compatible? =

Yes. The roles option name is built from `$wpdb->get_blog_prefix()`, and the object-cache keys are handled with the current blog ID prefix.

= What files does the plugin create? =

In `uploads/roka-autoload-optimizer/` (use of `wp_upload_dir()`):

* `tracker-{random}.sqlite` (+ `-wal`, `-shm`, `-journal` files)
* `index.php` and `.htaccess` (protection)

All of them are removed automatically on plugin deactivation.

= Does it modify any options content? =

No. Only the `autoload` column is updated (`yes` / `no`). Option names and values are left untouched.

== Screenshots ==

1. The plugin admin page under Tools → Autoload Optimizer, showing the request progress counter.
2. The before/after report of active autoloaded options after optimization completes.

== Changelog ==

= 2.4 =
* Tracking database moved to a protected uploads subfolder with a random name.
* Completion state is now stored per site as an option.
* Fixed: transients could be set to autoload. Expiring transients are restored to non-autoload.

= 2.3 =
* Initial public release.

== Upgrade Notice ==

= 2.4 =
Fixes transient autoloading and moves temporary data to the uploads directory.
