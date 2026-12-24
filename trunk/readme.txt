=== SWG Auth ===
Contributors: tekaoh
Tags: admin, integration
Requires at least: 5.0
Tested up to: 6.9
Stable tag: 1.0.0
Requires PHP: 7.4
License: The Unlicense
License URI: https://unlicense.org

Star Wars Galaxies Authentication for WordPress

== Description ==

PostgreSQL development branch for SWG-Source protocol 272. Requires PHP pdo_pgsql and PostgreSQL 14 or newer for game data. The WordPress database is unchanged. Configure the plugin role in Settings > Database. Configure the game role and its libpq credentials separately. This plugin does not migrate an existing galaxy.

If you're running a Star Wars Galaxies server, now you can use WordPress to manage your users.

== Multiple galaxies ==

Server Settings reads NAME from PostgreSQL CLUSTER_LIST. A single galaxy loads automatically. With multiple rows, select a galaxy before editing. Each name has independent General, Zones, Events, Event Schedule, Advanced and Custom settings. Unsaved tabs read the original WordPress settings. Renaming a cluster creates a new configuration identity. Restoring the exact name restores its saved tabs.

For WebCFG, use /?action=swg-auth-webcfg&galaxy=Shadhowfire with the exact URL-encoded NAME. Requests without a name work only with a single cluster. Exports contain credentials. Sign in as a WordPress administrator or use HTTPS with the selected galaxy's monitor key in the X-SWG-Ops request header. Anonymous WebCFG downloads now return HTTP 403. Keep keys out of URLs.

Under Secret Keys, assign each galaxy a unique monitor key matching its monitor environment. Existing monitor entries and SWG_OPS_KEYS in wp-config.php continue to work. PostgreSQL connection details, WordPress authentication and account settings remain site-wide. Saving a tab never restarts a galaxy. Use Live CFG to review and apply selected differences.

== Installation ==

1. Upload the plugin files to the `wp-content/plugins/swg-auth/` directory or install the plugin through the WordPress Admin Panel.
2. Activate the plugin through the WordPress Admin Panel.
3. Get the SWG Server Config you need from SWG Auth -> Server Config
4. Open the dashboard as an administrator after configuring PostgreSQL. Check for account table setup errors.

== Staff tickets ==

Visit the dashboard as an administrator after activation or upgrade. SWG Auth creates the Staff role and the Staff tickets page at `/staff-tickets/`. If another page already uses that slug, add `[swg_staff_tickets]` to it. Exclude ticket pages from shared caches.

1. Under Appearance → Menus, add Staff tickets and set Show menu item to **Staff and admins**. Save the menu.
2. Under Users → Edit User, set the role to Staff, select Support ticket groups and save. Keep Subscriber as the default registration role.
3. Staff can read, reply, close and reopen tickets in their assigned categories on the website. No selected groups means no queue access. Administrators can see all categories and move tickets between them.

== Optional monitor recovery ==

The WordPress ZIP contains the plugin only. On the logging VM, follow the WordPress monitor recovery section of swg-main/ops/README.md to install swg-recovery.timer. The timer checks WordPress every 30 seconds. Once a galaxy has reported, a heartbeat gap of 60 seconds triggers a request to restart swg-monitor.service. The galaxy stays online.

Administrators can choose SWG Auth > Server monitor > Restart ops monitor. Check that the last update advances. Manual requests expire after two minutes. Pending server jobs and a five-minute cooldown prevent repeated restarts. WordPress must be reachable. Stop the timer before intentional monitor downtime.

== Yoda-style game login messages ==

The plugin supplies messages for invalid credentials, banned accounts, pending approval, the ten-minute cooldown and authentication configuration errors. For example, pending players see "Approved, your account is not yet. Patience, young Padawan." Successful authentication still returns success.

The two WordPress ZIPs contain the same plugin. Rebuild LoginServer with the updated ClientConnection.cpp and LoginServer.cpp to change its messages for long account names, server startup, failed requests and duplicate connections.

== Changelog ==

= 1.0.0 =

* Added the Staff role, restricted menu visibility and a front-end queue for assigned support categories.
* Added manual and automatic ops monitor recovery with a separate VM timer.
* Reduced login writes and added a 30-day subscription countdown, login widget, menu visibility controls and 50-row resource pages.
* Added Resources-style login, registration, recovery and private profile pages without a membership plugin.
* Added login and registration limits and prevented account sync after denied game logins.
* Updated the resource browser, server metrics, command reference and PostgreSQL connection settings.

= 0.13 =
* Add server settings to admin dashboard (beta)

= 0.12 =
* Show a list of characters associated with an account
* Support JsonWebAPI for authentication
* Optionally display the highest population achieved on your server
* Minor appearance tweaks

= 0.11 =
* Secret keys can now be used to secure communications from SWG Server
* Fixed an issue where some settings couldn't be changed

= 0.10 =
* Better quality code
* Handled missing database drivers gracefully

= 0.9 =
* Resources browser lets you see what resources are available on your server
* Some other minor fixes

= 0.8 =
* Fixed an issue where yellow and red LED indicators didn't appear

= 0.7 =
* A new widget lets you display your server status and population

= 0.6 =
* Return a proper error message if you try to submit an invalid admin level
* Fixed an issue where SWG User Settings didn't appear on your own profile
* Bug Fixes

= 0.5 =
* Manually set the admin level of any user

= 0.4 =
* Optionally, you can require that new accounts have to be specifically approved for game access
* You can now ban an account from the game from the WordPress Admin Panel

= 0.3 =
* Added an admin menu that provides you with the server config you need
* Bug fixes

= 0.2 =
* WordPress can now take requests for admin level checks

= 0.1 =
* Authentication is functional

== Upgrade Notice ==

= 1.0.0 =
Check Settings > General for membership and default role settings. With pretty permalinks enabled, reserve /login/, /register/, /user/ and /user-edit/ for SWG Auth.

= 0.13 =
* Web Configs

= 0.12 =
* New features

= 0.11 =
* Secret Keys and Bug Fixes

= 0.10 =
* Big fixes

= 0.9 =
* New Resources Browser

= 0.8 =
* Bug fix

= 0.7 =
* Metrics Widget!

= 0.6 =
* Bug fixes

= 0.5 =
* New features

= 0.4 =
* New features and Security enhancements

= 0.3 =
* Bug fixes

= 0.2 =
* New features

= 0.1 =
* Initial version
