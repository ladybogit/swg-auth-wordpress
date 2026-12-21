# Restart controls for startWithLogging.sh

For the combined ops folder, use [README.md](README.md) and its install.sh command. The separate swg-logging archive instructions below apply to the older split package.

This package is for the single-host, stock SWG-Source launcher under /home/swg/swg-main. The original scripts are kept. Run as swg without sudo. Use a staging galaxy first. Do not run either launcher while another copy is running.

## With the galaxy running

Extract swg-logging.tar.gz in a separate directory, then run the read-only check.

    mkdir -p ~/swg-logging
    tar -xzf ~/swg-logging.tar.gz -C ~/swg-logging
    cd ~/swg-logging
    bash logging-control.sh check

Review any differences it reports. Confirm the matching server build can replace supervised children before installing. Keep the monitor on the same host as the game. Do not queue any restart during installation.

    bash logging-control.sh install

This backs up monitor.json and monitor.php and restarts the monitor alone. Existing HTTPS and key settings are retained. Monitor settings require a fresh pulse. PlanetServer keeps its native handler. The monitor can schedule a five-minute warning and then request termination of an eligible TaskManager child via SIGTERM. TaskManager, CentralServer or PlanetServer must replace it. The monitor checks for a new process and reports unconfirmed if it cannot verify replacement.

The profile covers named SwgGameServer scenes, ChatServer, ConnectionServer, CommoditiesServer, CommodityServer, LogServer, TransferServer and MetricsServer. A direct TaskManager parent, PHP POSIX and absence of exe/linux/.norestart are required. Keep SwgDatabaseServer under database-specific maintenance. StationChat needs a separately managed swg-stationchat.service. The stock launcher does not start it.

## Next scheduled downtime

Stop the galaxy normally. Confirm no game processes remain. Ensure your user systemd manager is available after logout and the monitor is separate. From the same account and normal shell environment run

    cd ~/swg-logging
    bash logging-control.sh start
    tail -f ~/swg-main/output.log

Use this start command instead of startWithLogging.sh for future cold starts. Ctrl+C exits tail only. The script runs the create_symlinks and webcfg Ant targets, prepares a private user environment file and starts LoginServer and TaskManager through user units with the same arguments and four-second delay. It skips the stock Ant stop target. Output appends to output.log. Existing different unit files require manual review. It does not enable boot-time startup.

LoginServer and TaskManager controls require their active owning units. TaskManager restarts affect its children. CentralServer's full restart uses the native shutdown hook and swg-galaxy.target, which owns LoginServer and TaskManager and their children. An independent StationChat service is outside this target. Keep restartCentral disabled in TaskManager to avoid conflicting restarts. The five-minute warning is galaxy-wide. Confirm application health and player login after maintenance.

## Recovery

Use systemctl --user status swg-monitor.service swg-login.service swg-taskmanager.service to check the services. If an individual service fails during startup, inspect output.log before attempting another launch. Do not start the original launcher over active units.

To return to the previous setup, finish all pending jobs, shut down the game normally and stop the remaining target during downtime with systemctl --user stop swg-galaxy.target. Confirm processes have stopped. Stop swg-monitor.service, restore monitor.php and monitor.json from the backup directory printed at installation, then start swg-monitor.service. Export SWG_OPS_DIR=/home/swg/swg-main/swg-ops before using the original launcher again.
