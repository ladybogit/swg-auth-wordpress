# SWG Authentication for WordPress v1.0.0

### Email verification

In **Users → Edit User → Subscription State**, administrators can check **Override email verification for game access** for an unverified player. Save the profile and have the player sign back into the game. The override preserves the assigned plan and flags. Uncheck it to restore the verification requirement. Changing the email clears the override.

Set up WordPress mail delivery before rollout. All accounts without a verified email receive Free Trial (subscription 2) and base game only (game bits 1) through the WordPress bridge. This includes existing users. Verification leaves the assigned plan and expansion flags intact. New accounts and email changes trigger a message. Existing players can request one at `/user/`. Codes expire after 30 minutes or five failed attempts. Sign back into the game after verification. WordPress login and roles are unaffected.

Use the configured ConnectionServer account-bits bridge. Rebuild and deploy ConnectionServer with the updated `ClientConnection.cpp` in `c++/full-files` for the Free Trial fallback during bridge outages. Hosts without the bridge or using a separate session provider do not receive this policy from WordPress.

### Refer a friend

Signed-in players can copy an invitation link or code from **My profile** at `/user/`. The link fills the optional **Who referred you?** field on WordPress registration. Enable public registration to accept invites. Under **SWG Auth → User Defaults**, set **Points per referral** (initially 1). Zero closes new invitations. Pending referrals keep their original award. The inviting player earns points once when the friend first authenticates through the SWG game login. The balance is sent with the inviter's next game login. Inspect the friend's referral status under **Users → Edit User → Buddy Points**.

Use **SWG Auth → User Defaults** to set expansion flags, subscription, tutorial skipping, track, buddy points, extra account age and starting feature IDs. Saving affects future registrations and WordPress accounts created by administrators. Existing players keep their settings. Edit individual accounts under Users.

## Live server settings

Under **SWG Server Settings → Event Schedule**, enable Auto for each event you want to manage and save. Months are inclusive and repeat annually in WordPress time. Life Day crosses New Year. With Life Day Auto enabled, grantGift turns on at midnight on December 26 in WordPress time and turns off when the scheduled event ends. Spring Cleaning and Festival of Harmony need confirmed boolean GameServer keys from your game scripts. WebCFG calculates the switches on request. A running server needs to load the updated configuration for changes to take effect.

Open **SWG Server Settings → Live CFG** to compare supported settings on disk with WordPress. Select a galaxy and click Refresh to see the latest report. The editor tabs load fresh values automatically. Use **Show saved values** to review WordPress alone. Saving applies the entire tab to the shared WordPress settings, including hidden rows. It never writes Linux files.

For an existing Ops installation, update the plugin and copy `monitor.php` and `swg-live-cfg.php` from the Ops folder to `~/swg-main/ops/`. When no restart is pending, run `bash ~/swg-main/ops/logging-control.sh monitor restart`. Allow up to a minute for a report.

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

Use `/login/` and `/register/` with pretty permalinks. SWG Auth directs these paths and the aliases `/swg-login/` and `/swg-register/` to the styled WordPress screens unless an existing page owns the path. Direct links are `/wp-login.php` and `/wp-login.php?action=register`. No membership plugin is required.

To open registration, check that the default role is Subscriber and enable **Anyone can register** under **Settings → General**. WordPress emails new users a password setup link. When registration is disabled, visitors see a closed notice.

Use HTTPS before accepting public logins. Web login failures and registration submissions have separate limits of ten per client IP, with a ten-minute cooldown. Clients behind the same proxy share a limit unless the web server restores trusted client IPs. Game authentication uses the LoginServer-provided IP, falling back to the username. Game access still requires the existing SWG approval and ban checks for non-administrators.

## Requirements
- **WordPress:** 5.0 or higher
- **PHP:** 7.4 or higher (tested up to PHP 8.4)
- **PHP OCI8 Extension:** Required for Oracle database connectivity
- **Oracle Database:** For SWG server data

## Features
- WordPress-based authentication for Star Wars Galaxies servers
- Oracle database integration via OCI8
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

### Server monitor key

Open **SWG Auth → Errors & Warnings** to see current service problems and recent events. The page refreshes every 30 seconds. The updated monitor watches new lines in the game root's `output.log` and sends matching lines and counts. Expand each row to view details. Refresh pauses while open. Install the updated monitor.php and restart the monitor to capture new lines. See [Ops setup](c++/full-files/swg-main/ops/README.md) for installation and log coverage.

The [ops folder](c++/full-files/swg-main/ops/README.md) contains the restart-button fixes, unpacked WordPress plugin, CentralServer hook and openSUSE launcher. Copy the folder to `~/ops` and run `bash ~/ops/install.sh`. The private monitor key stays on the game host.

In **SWG Auth → Settings → Secret Keys**, find **SWG_OPS_KEY** below **LoginServer Key**. Enter the exact galaxy name from `monitor.json`, choose **Generate New Key** and **Save Settings**. Copy the saved value to the monitor's private `SWG_OPS_KEY` environment variable and restart the monitor. Keep it separate from LoginServer and ticket keys. See [monitor setup](c++/full-files/swg-main/ops/SETUP.md) for service configuration and additional galaxies.

### Database Settings

Open **SWG Auth → Settings → Database**. Enter the Oracle username, password, host and port (default `1521`). Choose **SID** for an instance identifier or **Service name** for a named service. Existing installations default to SID.

Save changes before clicking **Test saved connection**. The test runs `SELECT 1 FROM DUAL` with the saved credentials. The page also shows the OCI8 and Oracle Client versions. A successful test confirms connectivity. Access to the SWG tables still depends on the Oracle user's permissions.

### Authentication Settings
Navigate to **SWG Auth → Settings → General** to configure:
- **Account Approval:** Require manual approval for new accounts
- **Auth Type:** Choose between WebAPI or JsonWebAPI

## Security Notes
- Existing users should create a WordPress account with the **same username** they were using to access their existing characters
- **HTTPS is strongly recommended** to prevent plain text password transmission
- All database inputs are sanitized and validated
- Password fields use proper security attributes

## Changelog

### Version 1.0.0 (2026-12-21)

#### WordPress changes

- Added Resources-style login, registration, password recovery and private profile pages. Ultimate Member is no longer required. See [Account pages](#account-pages) for menu links and registration settings.
- Added separate limits for login failures and registration submissions. Denied game logins no longer update Station IDs or sync account features.

- **Resources** — Open `/resources/` or use `[swg_auth_resources]`. The [crate-style browser](c++/full-files/resource-crate-preview.png) covers 825 classes and subtypes. Choose a row and press **OK** or double-click to open it. **Back** moves up one level. **View all** lists an entire branch. Sort available stats from high to low or low to high. The browser keeps its in-game appearance regardless of **Match Theme**.
- **SWG Server Metrics** — Under **Appearance → Widgets**, choose Card or Compact and a color scheme. The Resources window is the new default. Widgets previously set to Match theme use this new default until you reselect Match theme. **Hide title** removes the title bar. Other options control the server name, LED, population, capacity bar, status time, uptime, tutorial count, population record and last update.
- **Admin Commands** — Replaced the execution form with a read-only reference containing 570 unique commands in 22 groups. Search descriptions and syntax, filter by group or source, and copy individual variants. The catalogue combines `MasterCommandsListing1.txt` with the [command spreadsheet](https://docs.google.com/spreadsheets/d/1rHqi61nJEi5LHdSn1xkm0SlZH_AbzneeiU0WM72xS3Y/edit?gid=7441440#gid=7441440).
- **Oracle** — Added service-name connections, saved-connection testing, driver version details and clearer error reporting. Updated connection timeouts and limited retries to transient failures.

#### Optional game-server integrations

Installing the WordPress plugin alone does not deploy the following server components. Merge the relevant files into your SWG-Source checkout and test on a staging galaxy first.

| Feature | Behaviour and setup |
| --- | --- |
| [CRS support tickets](c++/full-files/swg-main/stationapi/CRS-SETUP.md) | Players choose a linked character at `/swg-support/` or through `[swg_support]`. Agents reply, close and reopen tickets under **Support tickets**. The StationChat relay verifies the Station ID, sends online replies in game and stores a generic mail for an offline character. The full reply stays on the ticket. |
| [Server Monitor](c++/full-files/swg-main/ops/SETUP.md) | **SWG Auth → Server monitor** groups Linux processes by galaxy, service and planet. Configured restart actions issue an in-game warning before a five-minute countdown. CentralServer initiates a graceful shutdown and save for the entire selected galaxy. The monitor requires a host agent, the CentralServer changes and appropriate local restart handlers. |
| [Player rewards](c++/full-files/PLAYER-REWARDS.md) | Preserved 30 veteran milestones, reopened 18 historical events and added 52 once-per-account events. The tables contain 100 events and 149 items. The guide covers runtime files, eligibility, missing rewards and rollback. Existing claim history is preserved. |

Use separate credentials for the support relay and monitor. Live message delivery, production restarts and individual reward grants still require in-game verification.

### Version 0.18 (2026-12-13)
- **Resources Page Layout:** Centered the resource selector, resource tables, and single-resource details.
- **External Authentication:** Restored expansion, subscription/game bits, tutorial, track, buddy, entitlement, account feature, and admin-level fields.
- **SWG-Source Integration:** The response preserves the protocol's `message` field and adds data for a matching SWG-Source external-auth server patch.
- **Account Extract:** Veteran entitled time is synchronized to and read from `ACCOUNT_EXTRACT.TOTAL_ENTITLED_TIME` when the Oracle connection and Station ID are available.
- **Account Extract Login Fill:** Login/profile saves populate `SUBSCRIPTION_ID`, `PLAN_ID`, `PLAN_DESC`, `STATUS`, `STATUS_DESC`, `CLOSE_DATE`, and `TOTAL_ENTITLED_TIME`.
- **Veteran rewards** use completed days since WordPress registration plus the configured extra account age. Login refreshes the WordPress and Oracle snapshots in seconds and sends completed days in `entitlementEntitledTime`. Legacy first-login grants and manually stored entitled time are replaced on login. Use the extra age override for intentional credits. The first milestone is 90 days before server bonuses.
- **Session API:** Added Session API server, session type, Session Login, consumption, logout, play-time, and update interval configuration.
- **Account-Bits Bridge:** Added a signed HTTP account-bits endpoint and C++ ConnectionServer bridge for per-account expansion/game/subscription bits.
- **Veteran Reward Authority:** Veteran events and claimed items are read from the native SWG-Source login tables; WordPress no longer writes synthetic milestone or claim records.
- **Veteran Eligibility:** Reward eligibility remains controlled by SWG-Source reward datatables using entitlement time, character age, game/subscription bits, buddy points, feature IDs, and dates.
- **Native Account Display:** Added profile views for account extracts, login characters, extra slots, mapped accounts, reward events/items, and feature-ID transactions.
- **Admin Command Page:** Added an allow-listed, nonce-protected, auditable admin command page with signed bridge support.
- **Player Bans:** Added Ban/Unban quick actions to Manage Users and individual user profiles.
- **OCI Account Store:** Added `SWG_AUTH_ACCOUNT_FEATURES` and `SWG_AUTH_ACCOUNT_FEATURE_IDS` Oracle tables for account settings and feature-ID persistence.
- **Native Tutorial Data:** Tutorial skip settings are synchronized to the SWG-Source `ACCOUNT_INFO.COMPLETED_TUTORIAL` table.
- **Security:** Login, metrics, and server-utility endpoints now reject missing keys and use constant-time key comparison.
- **Oracle Queries:** Replaced resource-name and Station-ID SQL concatenation with OCI named binds.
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
  - Comprehensive OCI error logging
  - Graceful degradation when OCI8 unavailable
  - Improved connection error messages
- **Code Quality:**
  - PHPDoc blocks for all functions
  - Internationalization ready
  - Improved code formatting and structure
  - Better resource cleanup in OCI operations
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
