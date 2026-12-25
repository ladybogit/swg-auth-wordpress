# PostgreSQL game data

This development branch targets [SWG-Source/src at 8279933](https://github.com/SWG-Source/src/tree/82799337e30e64aa8e95bedd34a4d88bde439355/game/server/database/postgresql), protocol 272. The upstream branch is still changing. Both ZIPs on this branch contain the PostgreSQL plugin. WordPress accounts, site settings, ticket conversations and the WordPress database driver stay in WordPress.

## Multiple galaxies

The configured game database must allow the plugin to read `SELECT name FROM public.cluster_list ORDER BY name`. Verify that every name is unique and nonempty. Select each galaxy in Server Settings and verify its monitor key and WebCFG URL before enabling writes. See [Multiple galaxies](README.md#multiple-galaxies).

## Prepare a staging galaxy

1. Use the [upstream build and import guide](https://github.com/SWG-Source/src/blob/82799337e30e64aa8e95bedd34a4d88bde439355/game/server/database/postgresql/README.md) with PostgreSQL 14 or newer, a UTF-8 database and the combined game and login tables in public. Build the matching server with `db_backend = POSTGRESQL`. The files in this repository are overlays. They do not include the complete server driver or an existing world.
2. For an existing world, use a separate database and the upstream offline importer before initialization. Preserve the original Station ID scheme, character IDs and WordPress station links. Back up the old world and WordPress data before cutover. This plugin does not copy or delete the original game data.
3. Enable `pdo_pgsql` for the PHP runtime serving WordPress. Configure **SWG Auth → Settings → Database** with the plugin role, password, host, port (5432 by default), database name and TLS mode. Use `verify-full` with a trusted root certificate and matching hostname for remote connections. Blank password submissions retain the saved value. The branch uses new settings and ignores old database credentials.
4. Save, then open the dashboard as an administrator. The plugin prepares `swg_auth_account_features` and `swg_auth_account_feature_ids` in public. Allow schema creation for setup or provision the tables separately from the definitions in `includes/swg-auth-account-store.php`. A failed setup can be retried after one minute. **Test saved connection** checks the server version and core game tables.
5. Set **Game server role** for the game processes. Set the advanced game DSN to the database name (default `swg`), a URI such as `postgresql://game-db:5432/swg`, or a credential-free libpq string such as `host=game-db port=5432 dbname=swg sslmode=verify-full`. WebCFG writes `databaseProtocol=POSTGRESQL` and `databasePWD=@libpq` for dbProcess and LoginServer. Supply a password file readable only by the service account, using `PGPASSFILE` when needed. The game host must be able to resolve the DSN independently of WordPress.
6. Verify account creation, returning logins, characters, rewards, resource pages and support tickets against staging. Login synchronizes plugin feature rows from WordPress. The native account tables and character data come from the upstream database. Signed 32-bit station columns are converted separately from the bigint account extract. Existing signed extract rows are reused.

## Database privileges

The plugin role needs database connection and public schema usage. Grant SELECT on players, swg_characters, account_map, account_reward_events, account_reward_items, extra_character_slots, feature_id_transactions, clock, resource_types and planet_objects. Grant SELECT, INSERT and UPDATE on account_info, account_extract and swg_auth_account_features. Grant SELECT, INSERT, UPDATE and DELETE on swg_auth_account_feature_ids. No plugin data is granted to PUBLIC by the installer.

## Local checks

Run `php tests/login-performance.php` for the transaction fixture. To exercise real SQL, use a fresh disposable loopback database named `swg_auth_test` and load the pinned upstream `schema.sql` with psql. Set `SWG_PG_TEST_PORT`, `PGUSER` and a test password via libpq or `PGPASSWORD`. Run `php -d extension=pdo_pgsql tests/postgresql.php`. It writes fixture rows and deliberately triggers SQLSTATE 22001 to verify rollback. Recreate the disposable database for a clean repeat. These tests do not start the game server.

## PostgreSQL checks for Ops

See [interactive setup](c++/full-files/swg-main/ops/README.md#existing-opensuse-server) and [uninstall](c++/full-files/swg-main/ops/README.md#uninstall). Removing Ops leaves PostgreSQL and its credentials in place.

Install the native PHP CLI `pgsql` extension on the game host. WordPress uses `pdo_pgsql` separately. Set `databaseProtocol=POSTGRESQL` in [dbProcess]. Use matching DSN and databaseUID values with `databasePWD=@libpq` in [dbProcess] and [LoginServer]. LoginServer may inherit the default protocol. Use a database name, a credential-free URI such as `postgresql://localhost:5432/swg`, or simple libpq parameters such as `host=localhost port=5432 dbname=swg`. Keep credentials in the swg user's `~/.pgpass` with mode 600. If using PGPASSFILE, set it for both the shell and services in their environments, including `~/.config/swg-logging.env`.

Update WordPress and the complete Ops package together. As swg, run `bash install.sh` from the extracted Ops directory when no restart is pending. Skip OCI8, review the environment and monitor.json in nano, and keep `START_GAME=no` while the galaxy is running. Run `bash ~/swg-main/ops/logging-control.sh database` to test the active CFG. At the next planned full stop use `bash ~/swg-main/ops/logging-control.sh start` to refresh managed units and check the generated CFG before launch.

The monitor checks PostgreSQL 14+, writable status, protocol 272 and required game tables. The heartbeat reports state, elapsed milliseconds and sample age. Normal checks are cached for 30 seconds. Missing, stale or failed checks block WordPress restart and CFG apply actions. Ops checks again before warning players and before applying changes or draining services. Intentional stops and monitor recovery remain available. Ops never starts or migrates PostgreSQL.
