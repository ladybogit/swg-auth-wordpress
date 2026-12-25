=== SWG Auth ===
Contributors: tekaoh
Tags: admin, integration, star wars galaxies, swg, postgresql, pgsql
Requires at least: 5.0
Tested up to: 6.9
Stable tag: 1.0.0
Requires PHP: 7.4
License: The Unlicense
License URI: https://unlicense.org

Star Wars Galaxies Authentication for WordPress with PostgreSQL game database integration

== Description ==

Ops requires PHP CLI pgsql on the game host. Install the complete matching Ops package and run bash ~/swg-main/ops/logging-control.sh database as swg. Restart and Live CFG apply actions require a fresh, ready PostgreSQL check.

PostgreSQL development branch for SWG-Source protocol 272. Requires PHP pdo_pgsql and PostgreSQL 14 or newer for game data. The WordPress database is unchanged. Configure the plugin role in Settings > Database. Configure the game role and its libpq credentials separately. This plugin does not migrate an existing galaxy.

If you're running a Star Wars Galaxies server, now you can use WordPress to manage your users.

== Health and operations ==

Review service health, uptime, player peaks and host usage. Schedule a warned restart, use timed maintenance, manage archives and activate a trusted monitor release staged on the game host. Server Settings includes cross-tab search, profile transfer and change history. See the repository README for review and rollback instructions.

== Multiple galaxies ==

Server Settings reads NAME from PostgreSQL CLUSTER_LIST. A single galaxy loads automatically. With multiple rows, select a galaxy before editing. Each name has independent General, Zones, Events, Event Schedule, Advanced and Custom settings. Unsaved tabs read the original WordPress settings. Renaming a cluster creates a new configuration identity. Restoring the exact name restores its saved tabs.

Server Monitor and Errors & Warnings check CLUSTER_LIST on refresh. Before hiding a missing galaxy, WordPress saves its latest monitor data, history and per-galaxy settings in a private, non-autoloaded option named swg_ops_<md5 of exact name>_live_archive. The latest backup replaces the previous one only when the galaxy disappears again. Authentication keys remain in their original location. An empty or unavailable list preserves visibility. Restoring the exact name brings the galaxy back automatically.

For WebCFG, use /?action=swg-auth-webcfg&galaxy=Shadhowfire with the exact URL-encoded NAME. Requests without a name work only with a single cluster. Exports contain credentials. Sign in as a WordPress administrator or use HTTPS with the selected galaxy's monitor key in the X-SWG-Ops request header. Anonymous WebCFG downloads now return HTTP 403. Keep keys out of URLs.

Under Secret Keys, assign each galaxy a unique monitor key matching its monitor environment. Existing monitor entries and SWG_OPS_KEYS in wp-config.php continue to work. PostgreSQL connection details, WordPress authentication and account settings remain site-wide. Saving a tab never restarts a galaxy. Use Live CFG to review and apply selected differences.

== Browser sign-in ==

Enable HTTPS before activating SWG Auth. Exclude /?swg-signin=1 and its query variants from shared caches. While active, the plugin redirects the native login screen to SWG and rejects native password submissions. Widgets and shortcodes link to the new form. WordPress still verifies credentials, manages sessions, and handles logout, registration and password recovery. Deactivating SWG Auth restores native login. If locked out, run wp plugin deactivate swg-auth from the WordPress directory with WP-CLI. This also disables the other SWG Auth features.

Forms expire after ten minutes and are tied to the browser and return URL. Five failures for a username and IP combination or ten across one IP pause sign-in for ten minutes from the last counted failure. Registration has a separate ten-submission IP limit. New administrator sessions last up to eight hours. Test third-party MFA flows before deployment. Game and API authentication are unchanged.

== WordPress security ==

Open SWG Auth → WordPress security to review WordPress update offers. Use Dashboard → Updates to install vendor releases after a backup. Review custom plugins, must-use plugins and themes manually. The list uses cached WordPress checks and does not match CVEs. SWG Auth declares its own Update URI to prevent replacement by a similarly named directory plugin.

While active, SWG Auth disables XML-RPC authentication, pingbacks and dashboard source editing. It restricts cross-site framing, embedded objects and executable, HTML and SVG media uploads. Check integrations that need these features before activation. Deactivation removes the filters and also disables SWG sign-in and game authentication.

== SWG Login widget ==

Go to Appearance → Widgets and add SWG Login to the sidebar. Guests can sign in, recover a password or register when registration is open. Signed-in players see their display name, View Profile, Edit Profile when permitted, and Sign Out. Keep signed-in pages out of shared caches.

== Menu visibility ==

In Appearance → Menus, expand an item and choose **Show menu item to**. Select Everyone (default), Logged-out visitors only, Logged-in users only, or Staff and admins. Save Menu to apply. A hidden parent also hides its submenu. Visibility controls navigation only. Page permissions still apply separately.

== Page shortcodes ==

Insert one of these in a WordPress Shortcode block on a page with any slug. Leave the default routes in place for links between forms. Exclude account pages from full-page caching.

* Sign in — `[swg_auth_login]`
* Register — `[swg_auth_register]`
* Recover password — `[swg_auth_lostpassword]`
* My profile — `[swg_auth_profile]`
* Edit profile — `[swg_auth_edit_profile]`
* Resources — `[swg_auth_resources]`
* Player support — `[swg_support]`

== Installation ==

1. Upload the plugin files to the `wp-content/plugins/swg-auth/` directory or install the plugin through the WordPress Admin Panel.
2. Activate the plugin through the WordPress Admin Panel.
3. Get the SWG Server Config you need from SWG Auth -> Server Config
4. Open the dashboard as an administrator after configuring PostgreSQL. Check for account table setup errors.

== Empire Strikes Back anniversary ==

The annual calendar includes four May login windows in UTC. Install the matching player/live_conversions game script from swg-main before enabling the switches. The original server script grants every item together. Use Live CFG to apply changes to the master and weekly switches. No restarts are needed at week boundaries.

== Process readiness ==

Update the VM monitor.php and restart swg-monitor.service to see per-process connections, listening sockets and the CentralServer heartbeat. Galaxy readiness is displayed separately. Unverified means no individual signal is available.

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

= 0.18 =
* Centered the resource selector, resource tables, and single-resource details
* Restored account feature fields in the external authentication response
* Reads veteran entitled time from ACCOUNT_EXTRACT when available
* Added an integration contract for matching SWG-Source external-auth server patches
* Added account tables for account settings and account feature IDs
* Synchronized tutorial skip settings with the native ACCOUNT_INFO table
* Synchronized entitled time with ACCOUNT_EXTRACT
* Removed synthetic veteran milestone and claim metadata; native ACCOUNT_REWARD_EVENTS and ACCOUNT_REWARD_ITEMS remain server-authoritative
* Added native account data views for extracts, characters, slots, mappings, rewards, and feature transactions
* Account Extract fields are populated on login from subscription, plan, status, close-date, and entitlement settings
* Added Session API configuration fields for per-account game/subscription feature delivery
* Added a signed Account-Bits HTTP bridge for per-account expansion/game/subscription features
* Added SWG-Source C++ patches for external-auth game/subscription/entitlement propagation
* Account Extract fields are populated on login from subscription, plan, status, close-date, and entitlement settings
* Added an allow-listed admin command page with signed bridge support and command history
* Added Ban Player and Unban Player quick actions to the WordPress Manage Users page and user profile
* Added constant-time validation for login, metrics, and server-utility keys
* Rejects authentication endpoints with missing secret keys
* Replaced resource-name and Station-ID SQL concatenation with named binds
* Removed entitlement override fallback that could double-count total entitlement

= 0.17 =
* Added expansion feature flags for user accounts
* Jump to Lightspeed (JTL) expansion access control
* Episode 3: Revenge of the Sith expansion access control
* Trials of Obi-Wan expansion access control
* All expansions enabled by default for new users (opt-out model)
* Profile controls added for expansion settings
* Admin interface for managing per-user expansion access
* Database cleanup on plugin uninstall for expansion settings

= 0.16 =
* PHP 8.4 full compatibility
* Complete WordPress coding standards compliance
* Enhanced security with proper input sanitization for all database settings
* Improved database error handling and logging
* Better database connection status indicators
* Password field masking for database credentials
* Port validation (1-65535) with auto-correction
* PHPDoc blocks added to all functions
* Internationalization preparation (i18n ready)
* Improved code formatting and structure throughout
* Better resource cleanup in database operations
* Enhanced field descriptions and help text
* All database tab functionality preserved and improved

= 0.15 =
* Added comprehensive CSS customization system with tabbed settings interface
* New "Match Theme" option to use your WordPress theme's default styles
* Global Style mode: Apply unified CSS settings across all plugin components
* Component-specific styling: Customize General Pages, Resources Page, and Metrics Widget individually
* 17 CSS options per component including colors, fonts, spacing, borders, shadows, and opacity
* Custom CSS textarea fields for advanced customization
* Dynamic settings visibility based on customization mode selection

= 0.14 =
* PHP 8.0, 8.1, 8.2, and 8.3 compatibility
* WordPress 6.9 compatibility
* Updated minimum requirements to PHP 7.4 and WordPress 5.0
* Modernized database access code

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

= 0.18 =
* Security and compatibility update: external authentication now follows the SWG-Source protocol and requires configured secret keys. PostgreSQL resource lookups use bound parameters.

= 0.17 =
* New expansion access control features - JTL, Episode 3, and Trials of Obi-Wan flags now available per user

= 0.16 =
* Important: PHP 8.4 compatibility update with enhanced security and WordPress coding standards

= 0.15 =
* Major CSS customization features added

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
