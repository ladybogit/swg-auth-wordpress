# SWG Authentication for WordPress v1.0.0

### Server changes

The two plugin ZIPs contain WordPress files. The [server overlay](c++/full-files/swg-main) also includes the character and equipment save fix from [68e37718](https://github.com/SWG-Source/src/commit/68e37718402380a2961f21cb531b364ba0c095d0), the ChatServer and StationChat sources for named CSR replies, and the anniversary login script. Merge the source files for your branch and rebuild SwgDatabaseServer, SwgGameServer, ChatServer and stationchat. Follow the [relay setup](c++/full-files/swg-main/stationapi/CRS-SETUP.md) before restarting.

Merge the [flight and reward settings](c++/full-files/swg-main/exe/linux/localOptions.cfg.example) into the existing sections of `exe/linux/localOptions.cfg`. The ten-planet flight list requires a supported ship and Jump to Lightspeed access. Keep your local database and network settings.

### Empire Strikes Back anniversary

Open **SWG Server Settings → Event Schedule** and select the weeks to offer. Each window starts at midnight UTC and includes its final day. Each character can collect each reward once. Missed weeks return next year. Previous anniversary and mail opt-in claims cover their respective rewards independently.

With `grantMailOptInRewards=true`, the 11 mail opt-in collectibles now follow the anniversary schedule. Weeks 1–3 each grant three items and week 4 grants two. The separate year-round bundle is retired.

| Week | Dates | Costume instructions |
|---|---|---|
| 1 | May 4–10 | Lando Calrissian |
| 2 | May 11–17 | Han Solo |
| 3 | May 18–24 | Princess Leia |
| 4 | May 25–31 | Luke Skywalker |

Deploy the updated player/live_conversions.java and compiled class from c++/full-files/swg-main before enabling gifts. The plugin ZIP alone cannot split the original grant. In the existing Custom section of exe/linux/localOptions.cfg replace the old master line with the following switches. Update ops/swg-live-cfg.php and restart the monitor. Apply later changes through Live CFG. Restart the galaxy after deployment to load the class and settings. No weekly restarts are needed.

```ini
grantEsbAnniversaryRewards=true
grantEsbAnniversaryRewardsWeek1=true
grantEsbAnniversaryRewardsWeek2=true
grantEsbAnniversaryRewardsWeek3=true
grantEsbAnniversaryRewardsWeek4=true
grantMailOptInRewards=true
```

**PostgreSQL development branch** · Read [POSTGRESQL.md](POSTGRESQL.md) before installing. WordPress keeps its existing database. This package targets the unfinished PostgreSQL game server.

### Login and PostgreSQL setup

After updating the plugin or changing the PostgreSQL connection, open the WordPress dashboard as an administrator to prepare the account tables. Check for setup errors before testing game logins. After a failure, wait one minute before retrying setup.

Successful game logins reset the subscription to 30 days and sync account features in one PostgreSQL transaction. The account-bits request reads WordPress permissions without repeating that sync. PostgreSQL connections use one attempt. The rebuilt game web client allows two seconds to connect and eight seconds per request.

Resource lists show up to 50 entries per page. Stat sorting applies to the current page.

### WordPress security

Open SWG Auth → WordPress security to review WordPress update offers. Use Dashboard → Updates to install vendor releases after a backup. Review custom plugins, must-use plugins and themes manually. The list uses cached WordPress checks and does not match CVEs. SWG Auth declares its own Update URI to prevent replacement by a similarly named directory plugin.

While active, SWG Auth disables XML-RPC authentication, pingbacks and dashboard source editing. It restricts cross-site framing, embedded objects and executable, HTML and SVG media uploads. Check integrations that need these features before activation. Deactivation removes the filters and also disables SWG sign-in and game authentication.

### SWG Login widget

Go to Appearance → Widgets and add SWG Login to the sidebar. Guests can sign in, recover a password or register when registration is open. Signed-in players see their display name, View Profile, Edit Profile when permitted, and Sign Out. Keep signed-in pages out of shared caches.

### Menu visibility

In Appearance → Menus, expand an item and choose **Show menu item to**. Select Everyone (default), Logged-out visitors only, Logged-in users only, or Staff and admins. Save Menu to apply. A hidden parent also hides its submenu. Visibility controls navigation only. Page permissions still apply separately.

### Staff tickets

After installing the plugin, visit the dashboard as an administrator to create the Staff role and the **Staff tickets** page at `/staff-tickets/`. Add the page to your menu with **Staff and admins** visibility. Exclude it from shared page caches. If the slug is already in use, add `[swg_staff_tickets]` to the existing page.

Under **Users → Edit User**, set the role to **Staff**, check the assigned **Support ticket groups**, and save. Staff can read, reply, close and reopen tickets in those categories from the website. No categories means no queue access. Administrators can see all categories and move tickets between them.

### Page shortcodes

Insert one of these in a WordPress Shortcode block on a page with any slug. Leave the default routes in place for links between forms. Exclude account pages from full-page caching.

* Sign in — `[swg_auth_login]`
* Register — `[swg_auth_register]`
* Recover password — `[swg_auth_lostpassword]`
* My profile — `[swg_auth_profile]`
* Edit profile — `[swg_auth_edit_profile]`
* Resources — `[swg_auth_resources]`
* Player support — `[swg_support]`

### Subscription time remaining

Each successful game login resets the subscription timer to 30 days. My Profile and Edit User display the remaining time, including time spent offline. Refresh an open profile after a new login. Failed logins, website visits and account lookups do not renew the timer. At zero, the next successful login renews it. Veteran age, game access and expansion settings are independent of this timer.

The login and account-bits responses report subscriptionSecondsRemaining. ACCOUNT_EXTRACT.CLOSE_DATE uses the expiry in UTC unless an administrator sets a manual close date.

### Email verification

In **Users → Edit User → Subscription State**, administrators can select **Override verification (use assigned plan)** under **Email verification for game access** for an unverified player. Save the profile and have the player sign back into the game. The override preserves the assigned plan and flags. Select **Require verification** to restore the verification requirement. Changing the email clears the override.

Set up WordPress mail delivery before rollout. All accounts without a verified email receive Free Trial (subscription 2) and base game only (game bits 1) through the WordPress bridge. This includes existing users. Verification leaves the assigned plan and expansion flags intact. New accounts and email changes trigger a message. Existing players can request one at `/user/`. Codes expire after 30 minutes or five failed attempts. Sign back into the game after verification. WordPress login and roles are unaffected.

Use the configured ConnectionServer account-bits bridge. Rebuild and deploy ConnectionServer with the updated `ClientConnection.cpp` in `c++/full-files` for the Free Trial fallback during bridge outages. Hosts without the bridge or using a separate session provider do not receive this policy from WordPress.

### Expansion access

Configure both `accountBitsURL` and `accountBitsSecretKey` under ConnectionServer with `validateStationKey=0`. Players must sign in again after a WordPress plan or expansion change. An incomplete bridge or unavailable response gives base game and Free Trial. With neither setting, local server defaults apply.

| WordPress expansion | Game bit | Content checked |
| --- | --- | --- |
| Jump to Lightspeed | 0x10 | Space travel, atmospheric launches and space missions |
| Rage of the Wookiees | 0x200 | Kashyyyk scenes, dungeons and ep3_ quests |
| Trials of Obi-Wan | 0x8000 | Mustafar and som_ quests |

Kashyyyk space requires both Jump to Lightspeed and Rage of the Wookiees. The new-player tutorial scenes and npe_ quests are exempt from the new restrictions. Characters logging into a restricted scene return to Mos Eisley. Quest progress is retained. Custom scenes and quests outside these naming patterns need explicit rules.

Build ConnectionServer and SwgGameServer and compile the server Java scripts together. From the VM's swg-main directory, run `bash ops/check-expansion-access.sh` to check the quest table and compiled scene rules.

### Refer a friend

Signed-in players can copy an invitation link or code from **My profile** at `/user/`. The link fills the optional **Who referred you?** field on WordPress registration. Enable public registration to accept invites. Under **SWG Auth → User Defaults**, set **Points per referral** (initially 1). Zero closes new invitations. Pending referrals keep their original award. The inviting player earns points once when the friend first authenticates through the SWG game login. The balance is sent with the inviter's next game login. Inspect the friend's referral status under **Users → Edit User → Buddy Points**.

Use **SWG Auth → User Defaults** to set expansion flags, subscription, tutorial skipping, track, buddy points, extra account age and starting feature IDs. Saving affects future registrations and WordPress accounts created by administrators. Existing players keep their settings. Edit individual accounts under Users.

## Health and operations

Open **SWG Auth → Health & operations** as an administrator. The page refreshes every 30 seconds while idle. Monitor uptime reflects the current CentralServer process. The last completed Ops restart record includes the operator and, for a scheduled restart, its reason. External starts may have no matching record.

* Green means a process is running, amber means it needs attention or is unverified, and red means offline. Scene progress uses CentralServer readiness metrics when available. Otherwise it reports connections. A connection alone cannot confirm a successful login.
* Host percentages show CPU use between reports, RAM in use and space used on the game volume. Network rates sum non-loopback interfaces in KiB/s. The host checks Java, Ant, PHP and its extensions. Oracle uses OCI8 on WordPress. PostgreSQL uses PDO PostgreSQL on WordPress and pgsql on the game host. Only the selected database driver is relevant.
* Player graphs use peaks from authenticated cluster metrics in 15-minute buckets. Choose 24 hours, 7 days or 30 days. Gaps mean no samples were received. History starts with this release.
* The diagnostic JSON download omits raw log lines, credentials, configuration values, environment variables and IP addresses. Treat archive downloads as private because they contain saved settings and log history.

### Alerts and maintenance

In **Errors & Warnings**, filter history to the current startup or older and unverified events. Matching reports are grouped by galaxy, session and text. Live service issues move to resolved history when the next heartbeat reports recovery. A log line alone cannot establish recovery. Expand a row for captured text, suggested checks and any process or scene matched in the inventory. Acknowledge a report, mute it for an hour or reset its status.

Maintenance pauses expected downtime alerts for a chosen duration. It skips scheduled restarts that fall in the window and leaves jobs already in progress alone. Recovery timers and manual controls remain independent. Set maintenance to Off to end it early.

### Restart scheduling and archives

Schedule a single UTC **warning time** at least one minute ahead. A fresh heartbeat dispatches the warning, then the server starts the countdown. The operator reason is recorded in the restart log. The warning uses a fixed game message. A warning more than 45 seconds late is skipped. Cancel before dispatch. If the target changes or PostgreSQL readiness fails, review the job result before rescheduling. The legacy hook supports five minutes. Rebuild CentralServer with the updated SwgOps.hpp to enable 10, 15 and 30 minutes.

Download an archived galaxy or restore its visibility without changing the game database. Hide it again to resume automatic filtering. Delete backup keeps the source settings. Forget galaxy permanently removes this galaxy’s saved WordPress key, settings, history and backup. It requires the exact name, a working cluster query proving absence, five minutes without a heartbeat and no pending work. Keys managed by wp-config.php are excluded.

### Settings history and profiles

In **Server Settings**, expand **Search all tabs · Profiles · Change history**. Search by setting name or description. Changed controls are highlighted and the editor warns before leaving unsaved changes. Download and import JSON profiles for mapped fields. Identity, credentials, custom text and calendar schedules stay local. Import and save create a revision before changing saved tabs. Restore a previous tab state from the last 20 revisions.

Use **Live CFG** to compare the saved and reported values side by side. Saving tabs alone does not restart the game. Applying supported differences or undoing the last completed live edit uses the warning, file backup and full restart workflow. Undo checks that the live values still match the last edit. Saved WordPress values are separate and can be restored from history.

## Multiple galaxies

Server Settings reads NAME from PostgreSQL CLUSTER_LIST. A single galaxy loads automatically. With multiple rows, select a galaxy before editing. Each name has independent General, Zones, Events, Event Schedule, Advanced and Custom settings. Unsaved tabs read the original WordPress settings. Renaming a cluster creates a new configuration identity. Restoring the exact name restores its saved tabs.

Server Monitor and Errors & Warnings check CLUSTER_LIST on refresh. Before hiding a missing galaxy, WordPress saves its latest monitor data, history and per-galaxy settings in a private, non-autoloaded option named swg_ops_<md5 of exact name>_live_archive. The latest backup replaces the previous one only when the galaxy disappears again. Authentication keys remain in their original location. An empty or unavailable list preserves visibility. Restoring the exact name brings the galaxy back automatically.

For WebCFG, use /?action=swg-auth-webcfg&galaxy=Shadhowfire with the exact URL-encoded NAME. Requests without a name work only with a single cluster. Exports contain credentials. Sign in as a WordPress administrator or use HTTPS with the selected galaxy's monitor key in the X-SWG-Ops request header. Anonymous WebCFG downloads now return HTTP 403. Keep keys out of URLs.

Under Secret Keys, assign each galaxy a unique monitor key matching its monitor environment. Existing monitor entries and SWG_OPS_KEYS in wp-config.php continue to work. PostgreSQL connection details, WordPress authentication and account settings remain site-wide. Saving a tab never restarts a galaxy. Use Live CFG to review and apply selected differences.

**Upgrade check.** Before adding a second cluster, update each WebCFG consumer to use its own galaxy URL and credentials. In **Server Config**, select the same galaxy and compare its name with the monitor configuration. If the selector is empty, verify the database connection and check for blank or duplicate names.

## Live server settings

Under **SWG Server Settings → Event Schedule**, enable Auto for each event you want to manage and save. April Fools' Day Auto sets oolsDay on April 1 only, in WordPress time. Other events repeat annually for the selected months, inclusive. Life Day crosses New Year. With Life Day Auto enabled, grantGift turns on at midnight on December 26 in WordPress time and turns off when the scheduled event ends. Spring Cleaning (House Demolition Program) schedules both `enableAbandonedHousePackup` and `allowPlayersToPackAbandonedStructures` for May by default. With Auto off, the game host keeps its existing values. Apply both differences together in Live CFG when the schedule changes. WebCFG calculates the switches on request. A running server needs to load the updated configuration for changes to take effect.

Save the editor tab to WordPress. This saves every field on the tab, including filtered fields. **Load live values** copies the latest reported values into the form. Open **SWG Server Settings → Live CFG**, select a galaxy and refresh. Filter by **Differences**, check the changes you want, then choose **Apply selected changes and restart galaxy**. Scheduled values take precedence over manual switches. Schedule transitions require another apply and restart.

The monitor warns players for five minutes, checks the selected values again, backs up the affected files under `~/swg-main/cfg-backups/`, writes and verifies the changes, then requests a graceful galaxy restart. Follow the job in **Server Monitor**. If the restart fails after writing, check Live CFG before retrying. Backups may contain private server settings.

Direct writes support existing, unique, unquoted scalar fields in supported `exe/linux/*.cfg` files. Repeated planet lists, credentials, custom text and missing fields require manual editing. Direct writes are disabled in monitor-only mode and when `webcfg.properties` is present.

For an existing Ops installation, update the plugin and copy `monitor.php`, `cfg-write.php` and `swg-live-cfg.php` from the Ops folder to `~/swg-main/ops/`. When no restart is pending, run `bash ~/swg-main/ops/logging-control.sh monitor restart`. Allow up to a minute for a report.

[Setup and operations guide](SWG-Auth-Guide.html) — Open the downloaded HTML file in a browser for WordPress installation, game server configuration, openSUSE monitoring and troubleshooting.

## Account pages

Under **Appearance → Menus → Custom Links**, add the following links. Use pretty permalinks and check that no existing pages occupy these paths.

| Menu label | URL | What players can do |
|---|---|---|
| Login | `/login/` | Sign in or recover a password |
| Register | `/register/` | Request a password setup email when registration is open |
| My profile | `/user/` | View account details and Station ID, edit the profile or sign out |
| Edit profile | `/user-edit/` | Change display name, first name and last name |

Visitors who open a profile link return to that page after signing in. Players can edit only their own profile. Username, email and Station ID are read-only.

With pretty permalinks, /login/ and /swg-login/ open the secure form unless a published page owns the route. Existing pages keep their routes.

Enable HTTPS before activating SWG Auth. Exclude /?swg-signin=1 and its query variants from shared caches. While active, the plugin redirects the native login screen to SWG and rejects native password submissions. Widgets and shortcodes link to the new form. WordPress still verifies credentials, manages sessions, and handles logout, registration and password recovery. Deactivating SWG Auth restores native login. If locked out, run wp plugin deactivate swg-auth from the WordPress directory with WP-CLI. This also disables the other SWG Auth features.

To open registration, check that the default role is Subscriber and enable **Anyone can register** under **Settings → General**. WordPress emails new users a password setup link. When registration is disabled, visitors see a closed notice.

Forms expire after ten minutes and are tied to the browser and return URL. Five failures for a username and IP combination or ten across one IP pause sign-in for ten minutes from the last counted failure. Registration has a separate ten-submission IP limit. New administrator sessions last up to eight hours. Test third-party MFA flows before deployment. Game and API authentication are unchanged. Clients behind the same proxy share a limit unless the web server restores trusted client IPs. Game authentication uses the LoginServer-provided IP, falling back to the username. Game access still requires the existing SWG approval and ban checks for non-administrators.

## Requirements
- **WordPress:** 5.0 or higher
- **PHP:** 7.4 or higher (tested up to PHP 8.4)
- **PHP pdo_pgsql extension:** Required for PostgreSQL database connectivity
- **PostgreSQL 14+:** For SWG server data

## Features
- WordPress-based authentication for Star Wars Galaxies servers
- PostgreSQL game database integration via PDO
- User account management and approval system
- Customisable SWG Server Metrics widget and optional server restart monitor
- Crate-style Resources browser with live game data and stat sorting
- Player support tickets with optional StationChat delivery
- Searchable admin command reference
- Admin level management
- Secret key authentication support
- Comprehensive CSS customization system
- PHP 8.4 compatible
- WordPress coding standards compliant

## Installation
1. Upload the plugin files to the `wp-content/plugins/swg-auth/` directory or install the plugin through the WordPress Admin Panel.
2. Activate the plugin through the WordPress Admin Panel.
3. Configure database settings in SWG Auth -> Settings -> Database tab.
4. Get the SWG Server Config you need from SWG Auth -> Server Config.
5. See [the latest changes](#version-100-2026-12-21) for optional game-server integrations.

## Configuration

### Restart the ops monitor

Under **SWG Auth → Server monitor**, choose **Restart ops monitor** to restart the reporting service while the galaxy stays online. The dashboard marks reports stale after 20 seconds. Once a galaxy has reported, WordPress requests automatic recovery after 60 seconds without an update. The separate VM timer checks every 30 seconds, even with the dashboard closed. WordPress must be reachable.

Install the [VM recovery timer](c++/full-files/swg-main/ops/README.md#wordpress-monitor-recovery) separately after updating the plugin. Manual requests expire after two minutes. Recovery pauses during pending server jobs and for five minutes after a request is dispatched. Verify that the last update advances. Stop the timer before intentionally taking the monitor offline.

### Server monitor key

Open **SWG Auth → Errors & Warnings** to see current service problems and recent events. The page refreshes every 30 seconds. The updated monitor watches new lines in the game root's `output.log` and sends matching lines and counts. Expand each row to view details. Refresh pauses while open. Install the updated monitor.php and restart the monitor to capture new lines. See [Ops setup](c++/full-files/swg-main/ops/README.md) for installation and log coverage.

The [ops folder](c++/full-files/swg-main/ops/README.md) contains the restart-button fixes, unpacked WordPress plugin, CentralServer hook and openSUSE launcher. Copy the folder to `~/ops` and run `bash ~/ops/install.sh`. Skip OCI8 on PostgreSQL hosts. The installer checks local PHP for OCI8, then opens nano for the private environment, monitor.json and startup choice. Leave `START_GAME=no` for a running galaxy. See the [interactive setup](c++/full-files/swg-main/ops/README.md#existing-opensuse-server) and [uninstall instructions](c++/full-files/swg-main/ops/README.md#uninstall).

In **SWG Auth → Settings → Secret Keys**, find **SWG_OPS_KEY** below **LoginServer Key**. Find the row matching the galaxy in `monitor.json`, choose **Generate New Key** and **Save Settings**. Copy the saved value to the monitor's private `SWG_OPS_KEY` environment variable and restart the monitor. Keep it separate from LoginServer and ticket keys. See [monitor setup](c++/full-files/swg-main/ops/SETUP.md) for service configuration and additional galaxies.

### Database Settings

Open **SWG Auth → Settings → Database**. Enter the PostgreSQL host, port (default 5432), database name, plugin role, password and TLS mode. Set the game role separately. See [PostgreSQL setup](POSTGRESQL.md) for the upstream build and test steps.

Save and click **Test saved connection** to check the server version and core SWG tables. Check account writes separately in staging.

### Authentication Settings
Navigate to **SWG Auth → Settings → General** to configure:
- **Account Approval:** Require manual approval for new accounts
- **Auth Type:** Choose between WebAPI or JsonWebAPI

### Yoda-style game login messages

The WordPress plugin supplies these messages for game logins. Players see the same wording for an incorrect username or password. The successful response remains `success`.

| Login result | Message |
|---|---|
| Invalid credentials | Incorrect, your username or password is. Try again, you must. |
| Banned account | Banned, this account has been. |
| Awaiting approval | Approved, your account is not yet. Patience, young Padawan. |
| Attempt limit reached | Too many attempts, you have made. Wait 10 minutes, then try again. |
| Authentication configuration error | A problem with the login settings, there is. Contact an administrator, you must. |

The WordPress ZIP includes the plugin messages. LoginServer handles long account names, startup delays, failed requests and duplicate connections locally. To change those messages, rebuild LoginServer with the updated [ClientConnection.cpp](c++/full-files/swg-main/src/engine/server/application/LoginServer/src/shared/ClientConnection.cpp) and [LoginServer.cpp](c++/full-files/swg-main/src/engine/server/application/LoginServer/src/shared/LoginServer.cpp). The wording leaves login permissions and the cooldown unchanged.

## Security Notes
- Existing users should create a WordPress account with the **same username** they were using to access their existing characters
- **HTTPS is strongly recommended** to prevent plain text password transmission
- All database inputs are sanitized and validated
- Password fields use proper security attributes

## Changelog

### Version 1.0.0 (2026-12-21)

#### WordPress changes

- Added manual and automatic ops monitor recovery for VMs running the recovery timer.
- Combined game login writes into one PostgreSQL transaction and removed duplicate account sync from the account-bits request.
- Added a subscription countdown, login widget, menu visibility controls and paginated resource lists.

- Added Resources-style login, registration, password recovery and private profile pages. Ultimate Member is no longer required. See [Account pages](#account-pages) for menu links and registration settings.
- Added separate limits for login failures and registration submissions. Denied game logins no longer update Station IDs or sync account features.

- **Resources** — Open `/resources/` or use `[swg_auth_resources]`. The [crate-style browser](c++/full-files/resource-crate-preview.png) covers 825 classes and subtypes. Choose a row and press **OK** or double-click to open it. **Back** moves up one level. **View all** lists an entire branch. Sort available stats from high to low or low to high. The browser keeps its in-game appearance regardless of **Match Theme**.
- **SWG Server Metrics** — Under **Appearance → Widgets**, choose Card or Compact and a color scheme. The Resources window is the new default. Widgets previously set to Match theme use this new default until you reselect Match theme. **Hide title** removes the title bar. Other options control the server name, LED, population, capacity bar, status time, uptime, tutorial count, population record and last update.
- **Admin Commands** — Replaced the execution form with a read-only reference containing 570 unique commands in 22 groups. Search descriptions and syntax, filter by group or source, and copy individual variants. The catalogue combines `MasterCommandsListing1.txt` with the [command spreadsheet](https://docs.google.com/spreadsheets/d/1rHqi61nJEi5LHdSn1xkm0SlZH_AbzneeiU0WM72xS3Y/edit?gid=7441440#gid=7441440).
- Added PostgreSQL connection testing, separate game credentials and TLS mode selection.

#### Optional game-server integrations

Installing the WordPress plugin alone does not deploy the following server components. Merge the relevant files into your SWG-Source checkout and test on a staging galaxy first.

| Feature | Behaviour and setup |
| --- | --- |
| [Support tickets](c++/full-files/swg-main/stationapi/CRS-SETUP.md) | Players use `/swg-support/` or `[swg_support]`. Web and Account tickets stay on the website. Game tickets use a linked character. Missions and Space require a location. Assign staff under **Users → Edit User → Support ticket groups**. Staff can reply, close and reopen tickets in their categories. Players can reply with `/tell CSR_Pilot #42 your message`, using the staff alias and ticket number shown in chat. Unanswered game replies trigger one mail reminder after ten minutes. |
| [Server Monitor](c++/full-files/swg-main/ops/SETUP.md) | **SWG Auth → Server monitor** groups Linux processes by galaxy, service and planet. Configured restart actions issue an in-game warning before a five-minute countdown. CentralServer initiates a graceful shutdown and save for the entire selected galaxy. The monitor requires a host agent, the CentralServer changes and appropriate local restart handlers. |
| [Player rewards](c++/full-files/PLAYER-REWARDS.md) | Preserved 30 veteran milestones, reopened 18 historical events and added 52 once-per-account events. The tables contain 100 events and 149 items. The guide covers runtime files, eligibility, missing rewards and rollback. Existing claim history is preserved. |

Use separate credentials for the support relay and monitor. Live message delivery, production restarts and individual reward grants still require in-game verification.

### Version 0.18 (2026-12-13)
- **Resources Page Layout:** Centered the resource selector, resource tables, and single-resource details.
- **External Authentication:** Restored expansion, subscription/game bits, tutorial, track, buddy, entitlement, account feature, and admin-level fields.
- **SWG-Source Integration:** The response preserves the protocol's `message` field and adds data for a matching SWG-Source external-auth server patch.
- **Account Extract:** Veteran entitled time is synchronized to and read from `ACCOUNT_EXTRACT.TOTAL_ENTITLED_TIME` when the PostgreSQL connection and Station ID are available.
- **Account Extract Login Fill:** Login/profile saves populate `SUBSCRIPTION_ID`, `PLAN_ID`, `PLAN_DESC`, `STATUS`, `STATUS_DESC`, `CLOSE_DATE`, and `TOTAL_ENTITLED_TIME`.
- **Veteran rewards** use completed days since WordPress registration plus the configured extra account age. Login refreshes the WordPress and PostgreSQL snapshots in seconds and sends completed days in `entitlementEntitledTime`. Legacy first-login grants and manually stored entitled time are replaced on login. Use the extra age override for intentional credits. The first milestone is 90 days before server bonuses.
- **Session API:** Added Session API server, session type, Session Login, consumption, logout, play-time, and update interval configuration.
- **Account-Bits Bridge:** Added a signed HTTP account-bits endpoint and C++ ConnectionServer bridge for per-account expansion/game/subscription bits.
- **Veteran Reward Authority:** Veteran events and claimed items are read from the native SWG-Source login tables; WordPress no longer writes synthetic milestone or claim records.
- **Veteran Eligibility:** Reward eligibility remains controlled by SWG-Source reward datatables using entitlement time, character age, game/subscription bits, buddy points, feature IDs, and dates.
- **Native Account Display:** Added profile views for account extracts, login characters, extra slots, mapped accounts, reward events/items, and feature-ID transactions.
- **Admin Command Page:** Added an allow-listed, nonce-protected, auditable admin command page with signed bridge support.
- **Player Bans:** Added Ban/Unban quick actions to Manage Users and individual user profiles.
- **Account Store:** Added `SWG_AUTH_ACCOUNT_FEATURES` and `SWG_AUTH_ACCOUNT_FEATURE_IDS` tables for account settings and feature-ID persistence.
- **Native Tutorial Data:** Tutorial skip settings are synchronized to the SWG-Source `ACCOUNT_INFO.COMPLETED_TUTORIAL` table.
- **Security:** Login, metrics, and server-utility endpoints now reject missing keys and use constant-time key comparison.
- **Database Queries:** Replaced resource-name and Station-ID SQL concatenation with named parameters.
- **User Settings:** Removed the entitlement override double-counting fallback.

### Version 0.17 (2026)
- Added per-user expansion flags for Jump to Lightspeed, Episode 3, and Trials of Obi-Wan.
- Enabled expansions by default for new accounts using an opt-out model.
- Added profile controls for expansion settings.
- Added database cleanup for expansion settings during uninstall.

### Version 0.16 (2026)
- **PHP 8.4 Compatibility:** Full support for PHP 8.4
- **WordPress Coding Standards:** Complete refactoring to follow WordPress coding standards
- **Enhanced Security:** 
  - Proper input sanitization for all database settings
  - Improved password field handling
  - Enhanced data validation and escaping
- **Better Error Handling:**
  - Comprehensive database error logging
  - Graceful handling of a missing database driver
  - Improved connection error messages
- **Code Quality:**
  - PHPDoc blocks for all functions
  - Internationalization ready
  - Improved code formatting and structure
  - Better resource cleanup in database operations
- **Database Tab Improvements:**
  - Port validation (1-65535)
  - Connection status indicators
  - Better field descriptions
  - Password field masking

### Previous Versions
See readme.txt for complete version history.

## Support
For issues, questions, or contributions, please refer to the plugin documentation.

## License
The Unlicense - https://unlicense.org
