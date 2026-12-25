# Restart controls for startWithLogging.sh

Start with [README.md](README.md). Copy the entire ops directory into /home/swg/ops and run the installer from there. It checks the launcher and installs the monitor profile. Your original startup scripts remain intact.

## With the galaxy running

After installation, run the read-only check as swg.

    bash ~/swg-main/ops/logging-control.sh check
Leave `START_GAME=no` on the final nano screen while the galaxy is running. The installer backs up the existing environment and monitor files before deploying your edits and restarting the monitor. If you chose `START_GAME=yes` during downtime, verify the running units before attempting another start. Monitor settings require a fresh pulse. PlanetServer keeps its native handler. The monitor can schedule a five-minute warning and then request termination of an eligible TaskManager child via SIGTERM. TaskManager, CentralServer or PlanetServer must replace it. The monitor checks for a new process and reports unconfirmed if it cannot verify replacement.

The profile covers named SwgGameServer scenes, ChatServer, ConnectionServer, CommoditiesServer, CommodityServer, LogServer, TransferServer and MetricsServer. A direct TaskManager parent, PHP POSIX and absence of exe/linux/.norestart are required. Keep SwgDatabaseServer under database-specific maintenance. The managed launcher starts ~/swg-main/chat/stationchat first. Stop any manual copy before a cold start.

## Next scheduled downtime

Stop the galaxy normally. Confirm no game processes remain. Ensure your user systemd manager is available after logout and the monitor is separate. From the same account and normal shell environment run

    cd ~/swg-main/ops
    bash logging-control.sh start
    tail -f ~/swg-main/output.log

Use this start command instead of startWithLogging.sh for future cold starts. Ctrl+C exits tail only. The script runs the create_symlinks and webcfg Ant targets, prepares a private user environment file and starts LoginServer and TaskManager through user units with the same arguments and four-second delay. It skips the stock Ant stop target. Output appends to output.log. Existing different unit files require manual review. It does not enable boot-time startup.

LoginServer and TaskManager controls require their active owning units. TaskManager restarts affect its children. CentralServer's full restart uses the native shutdown hook and swg-galaxy.target, which owns LoginServer and TaskManager and their children. StationChat belongs to the same target and stops after TaskManager and LoginServer. Keep restartCentral disabled in TaskManager to avoid conflicting restarts. The five-minute warning is galaxy-wide. Confirm application health and player login after maintenance.

## Recovery

Use systemctl --user status swg-monitor.service swg-login.service swg-taskmanager.service to check the services. If an individual service fails during startup, inspect output.log before attempting another launch. Do not start the original launcher over active units.

To return to the previous setup, finish all pending jobs, shut down the game normally and stop the remaining target during downtime with systemctl --user stop swg-galaxy.target. Confirm processes have stopped. Stop swg-monitor.service, restore monitor.php and monitor.json from the backup directory printed at installation, then start swg-monitor.service. Export SWG_OPS_DIR=/home/swg/swg-main/swg-ops before using the original launcher again.
## PostgreSQL checks for Ops

Install the native PHP CLI `pgsql` extension on the game host. WordPress uses `pdo_pgsql` separately. Set `databaseProtocol=POSTGRESQL` in [dbProcess]. Use matching DSN and databaseUID values with `databasePWD=@libpq` in [dbProcess] and [LoginServer]. LoginServer may inherit the default protocol. Use a database name, a credential-free URI such as `postgresql://localhost:5432/swg`, or simple libpq parameters such as `host=localhost port=5432 dbname=swg`. Keep credentials in the swg user's `~/.pgpass` with mode 600. If using PGPASSFILE, set it for both the shell and services in their environments, including `~/.config/swg-logging.env`.

Update WordPress and the complete Ops package together. As swg, run `bash install.sh` from the extracted Ops directory when no restart is pending. Skip OCI8, review the environment and monitor.json in nano, and keep `START_GAME=no` while the galaxy is running. Run `bash ~/swg-main/ops/logging-control.sh database` to test the active CFG. At the next planned full stop use `bash ~/swg-main/ops/logging-control.sh start` to refresh managed units and check the generated CFG before launch.

The monitor checks PostgreSQL 14+, writable status, protocol 272 and required game tables. The heartbeat reports state, elapsed milliseconds and sample age. Normal checks are cached for 30 seconds. Missing, stale or failed checks block WordPress restart and CFG apply actions. Ops checks again before warning players and before applying changes or draining services. Intentional stops and monitor recovery remain available. Ops never starts or migrates PostgreSQL.

## Removal

Follow [Uninstall](README.md#uninstall) after a full shutdown. Restore older launch units from your backups if needed.
