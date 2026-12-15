# SWG Authentication for WordPress

## Requirements
- **WordPress:** 5.0 or higher
- **PHP:** 7.4 or higher (tested up to PHP 8.4)
- **PHP OCI8 Extension:** Required for Oracle database connectivity
- **Oracle Database:** For SWG server data

## Features
- WordPress-based authentication for Star Wars Galaxies servers
- Oracle database integration via OCI8
- User account management and approval system
- Server metrics dashboard widget
- Resources browser with live data from game database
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
5. Done!

## Configuration

### Database Settings
Navigate to **SWG Auth → Settings → Database** to configure your Oracle database connection:
- **Oracle Username:** Database username for connection
- **Oracle Password:** Database password (stored securely)
- **Oracle SID:** System identifier for your Oracle instance
- **Oracle IP Address:** Hostname or IP address of Oracle server
- **Oracle Port:** Database port (default: 1521)

The settings page will display connection status to help troubleshoot any issues.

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

### Version 0.18 (2026-12-13)
- **Resources Page Layout:** Centered the resource selector, resource tables, and single-resource details.
- **External Authentication:** Restored expansion, subscription/game bits, tutorial, track, buddy, entitlement, account feature, and admin-level fields.
- **SWG-Source Integration:** The response preserves the protocol's `message` field and adds data for a matching SWG-Source external-auth server patch.
- **Account Extract:** Veteran entitled time is synchronized to and read from `ACCOUNT_EXTRACT.TOTAL_ENTITLED_TIME` when the Oracle connection and Station ID are available.
- **Account Extract Login Fill:** Login/profile saves populate `SUBSCRIPTION_ID`, `PLAN_ID`, `PLAN_DESC`, `STATUS`, `STATUS_DESC`, `CLOSE_DATE`, and `TOTAL_ENTITLED_TIME`.
- **Thirty-Day Entitlement:** New accounts receive 2,592,000 entitled seconds (30 days) when `TOTAL_ENTITLED_TIME` is zero on first login.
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
