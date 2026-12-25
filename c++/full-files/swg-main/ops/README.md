# SWG Ops • Restart controls

Use this one folder for the Shadhowfire installation. It replaces the separate HTTPS, planets and logging updates. Keep it outside the web root. Do not run update-planets.sh or the older split installers afterwards.

## Live CFG

Update WordPress and place `monitor.php`, `swg-live-cfg.php` and `cfg-write.php` in the existing Ops directory. With no restart pending, run `bash ~/swg-main/ops/logging-control.sh monitor restart`. Refresh **SWG Server Settings → Live CFG** after 30–60 seconds. The monitor reads supported fields from `exe/linux/servercommon.cfg` and its includes within the configured game root. It sends a filtered report through the existing heartbeat.

To apply selected differences, the monitor user needs write access to the affected Linux CFG files, their parent directory and the backup location under `cfg-backups/`. The monitor checks the old values after the warning countdown, backs up and updates the files, verifies the result and then drains the galaxy. Keep `monitorOnly` enabled for reporting alone. Hosts using `webcfg.properties` cannot apply direct edits.

## Health dashboard and staged monitor updates

Install the matching WordPress plugin and run the interactive installer once to add host-health.php. Keep START_GAME=no on a running server. The dashboard reports host dependencies and resource usage after two successful heartbeats. Before a cold start, logging-control.sh checks the runtime, game files, spool and disk space. The PostgreSQL branch also checks database readiness.

For later PHP monitor updates, copy the trusted Ops release for the installed database branch to ~/ops. As swg create a private staging folder and copy only the runtime files.

```bash
cd ~/ops
install -d -m 700 ~/swg-monitor-next
install -m 600 monitor.php host-health.php cfg-write.php swg-live-cfg.php ~/swg-monitor-next/
if test -f pg-health.php; then install -m 600 pg-health.php ~/swg-monitor-next/; fi
```

Use a fresh staging folder when changing database branches. WordPress can only activate a release already staged on the VM. Review the fingerprint in **SWG Auth → Health & operations**, then choose **Install staged update**. The monitor verifies the fingerprint, takes the control lock, checks for pending work, backs up the running files and monitor.json under ~/swg-monitor-backup.*, lints the new files and requests a monitor restart. A fresh heartbeat confirms the installed release. Check the user journal if confirmation fails. To recover, stop the recovery timer and monitor, restore the previous runtime files from the private backup and start both services. The game stays running.

This control does not update compiled binaries, service units or shell scripts. Use the full installer for launcher changes. For extended player warnings deploy the matching CentralServer build during maintenance. The regular five-minute warning works with the older hook.

## Existing openSUSE server

Copy this entire ops folder to /home/swg/ops on openSUSE. Use the swg account. Keep the monitor running and do not queue restarts during setup. Keep the incoming folder separate from ~/swg-main/ops so the installer can back up the live files. No extraction step is needed.

    cd ~/ops
    bash install.sh

Install nano first with `sudo zypper install nano` if needed. The installer scans /usr/bin/php for OCI8. To scan separately, use `bash oci8.sh --scan`. A missing extension returns status 1. Skip OCI8 for PostgreSQL. Use pgsql on the game host and pdo_pgsql for WordPress. Skip installation on a monitor-only VM. If you opt in, the helper checks for a disabled module, tries the openSUSE package and offers a [PECL source build](https://pecl.php.net/package/oci8). For compilation, install matching PHP development tools, GCC, make, autoconf, curl, tar and Oracle Instant Client Basic and SDK together. Configure the system library loader for the client. Verify the web PHP runtime separately in WordPress. System dependency changes persist even if you cancel later.

For each screen save with Ctrl+O, Enter, then exit with Ctrl+X. Press Enter at the prompt to accept or type q to cancel. Changes stay in a temporary directory until all three steps pass.

### Monitor environment

Set SWG_OPS_KEY to the saved galaxy key from SWG Auth → Settings → Secret Keys. The installer starts with your existing ~/.config/swg-monitor.env or the example and installs it with mode 600.

### ops/monitor.json

Review the exact galaxy name, HTTPS heartbeat URL, certificate, root and bins. Installation checks the WordPress route and stock launcher, then applies the managed logging profile with monitorOnly disabled.

### Game server and monitor

Leave START_GAME=no to install and start only the monitor. Choose START_GAME=yes only during a cold start with all game processes stopped. Game launch runs separately after monitor verification. A launch failure leaves the monitor installed. Backups under ~/swg-ops-backup.* include private settings. They cannot recover files overwritten before installation.

### Uninstall

During maintenance, shut down the galaxy with `bash ~/swg-main/ops/logging-control.sh shutdown`. Wait for shutdown and pending jobs to finish. Run `bash ~/swg-main/ops/uninstall.sh` or `bash ~/ops/install.sh uninstall` and type UNINSTALL. This stops monitoring and recovery, removes matching user units and archives the runtime scripts and units under ~/swg-ops-uninstall.*. Review custom units manually. The private environment, monitor.json, certificate, spool, backups, game sources, WordPress and shared dependencies remain. Restore previous launch units from your backups before using an older service setup.

Run the build checks with `bash ~/swg-main/ops/check-expansion-access.sh` and `bash ~/swg-main/ops/check-script-alerts.sh`.

## Server errors and warnings

Open **SWG Auth → Errors & Warnings** with an administrator account. The page reports stale heartbeats, offline expected processes, pulse issues and unsuccessful restarts with existing monitors.

For log reporting, install this monitor and check that the service user can read `~/swg-main/output.log`. On the first successful startup scan after this update, the monitor reads the latest 256 KiB for separate Recent log scan entries. It records log-tail-imported-v1 in SWG_OPS_DIR so later restarts start at the end. It reads new complete lines and sends counts and up to 32 matching lines or 8 KiB per category per update over HTTPS. The monitor withholds likely credentials, but log excerpts may contain player information. Expand entries in WordPress to read the captured text. Refresh pauses while details are open. Earlier entries have no saved text. WordPress keeps the latest 100 log summaries and heartbeat gap events per galaxy. Times are UTC receipt times. A scan reads at most the latest 256 KiB and reports skipped data. Match counts are approximate. Check the original log for context. WordPress cannot receive updates during an outage.

If the combined Ops package is already installed, update only monitor.php in ~/swg-main/ops when no restart is pending. Restart the agent with `bash ~/swg-main/ops/logging-control.sh monitor restart`. Leave the game running.

## Terminal controls

After installation, run as swg. Choose one command at a time. Use status to see which units are active.

    bash ~/swg-main/ops/logging-control.sh status
    bash ~/swg-main/ops/logging-control.sh start
    bash ~/swg-main/ops/logging-control.sh shutdown
    bash ~/swg-main/ops/logging-control.sh restart

Warn players first. Local shutdown (also called stop) and restart immediately request a graceful CentralServer shutdown. Keep the terminal open until the operation finishes. The script waits up to two hours for CentralServer to exit before stopping the managed target, LoginServer and TaskManager. Restart brings the same target back up. A shutdown leaves the monitor running. Successful galaxy starts and restarts automatically restart the monitor, display service status and recent user journal messages, and test the WordPress HTTPS route. The same checks run with monitor restart. A failed check leaves the galaxy running. Confirm the authenticated heartbeat on the dashboard. The managed target starts ~/swg-main/chat/stationchat before LoginServer and TaskManager. It stops StationChat last. Avoid starting a separate copy. The WordPress buttons retain the five-minute countdown.

A running galaxy requires the managed logging profile, a recent pulse and no pending operation. If the galaxy is fully offline, restart uses the normal guarded start path. It refuses a partial stack and reports missing core services. A missing acknowledgement or timed-out drain requires manual review. Check the actual service status before retrying. For the first transition from the old launcher, shut down using your original method and follow the steps below.

Control the monitoring agent separately. Stopping it makes WordPress status stale and remote actions unavailable.

    bash ~/swg-main/ops/logging-control.sh monitor status
    bash ~/swg-main/ops/logging-control.sh monitor start
    bash ~/swg-main/ops/logging-control.sh monitor stop
    bash ~/swg-main/ops/logging-control.sh monitor restart

## Core restart buttons

Only after the entire game stack is stopped for maintenance, run the following once.

    bash ~/swg-main/ops/logging-control.sh start
    systemctl --user is-active swg-monitor.service swg-login.service swg-taskmanager.service swg-galaxy.target
    tail -f ~/swg-main/output.log

The launcher backs up recognized old service files under ~/swg-unit-backup.* and migrates them to logging-units. It stops on unfamiliar custom units. It runs the stock Ant preparation targets, sets SWG_OPS_DIR=/home/swg/swg-main/swg-ops and starts LoginServer and TaskManager. Use this start command for future cold starts. Do not launch startWithLogging.sh alongside it.

Wait for the game to initialize. Confirm ~/swg-main/swg-ops/pulse updates and check SWG Auth → Server monitor. The nested rows show the available actions. A restart confirmation sends a galaxy-wide warning and begins the five-minute countdown. CentralServer requests a shutdown of the galaxy and restart of the managed target. TaskManager affects its children. StationChat requires its own active swg-stationchat.service. The database needs a separate database-safe procedure.

## Fresh setup and dependencies

- Windows WordPress administrator — back up the installed plugin, then copy the wordpress/swg-auth folder into wp-content/plugins/ and activate SWG Auth. The nested restart buttons are included. The Linux installer leaves the WordPress and CentralServer source folders in ~/ops.
- Linux — requires the existing stock swg-main build with its start scripts, Ant, a systemd user session, Bash and PHP CLI with JSON, OpenSSL and HTTPS streams. PHP POSIX is needed for supervised child actions. Confirm supervisor respawn on staging before using these actions.
- First installation — enter your key in the installer. Never share the saved key. The public XAMPP certificate is included. No private keys are bundled.
- Without an existing monitor.json, the installer uses monitor.shadhowfire.json. Verify the galaxy, LAN address and binary paths before installing. The generic monitor.example.json is reference material.
- The server hook is already installed if CentralServer regularly updates pulse. Otherwise merge centralserver/CentralServer.cpp and SwgOps.hpp into src/engine/server/application/CentralServer/src/shared/ in your compatible checkout, compile with ant compile_src and deploy the rebuilt CentralServer during maintenance. The installer does not overwrite game sources.
- systemd contains the original reference units for migration checks. logging-units contains the new launch units. Leave both folders intact.

## Verify or recover

    systemctl --user status swg-monitor.service --no-pager
    sudo journalctl _SYSTEMD_USER_UNIT=swg-monitor.service -n 30 --no-pager
    ls -l ~/swg-main/swg-ops/pulse

If monitor installation fails, check the printed backup path. With no pending job, stop the monitor, restore its previous files and unit from that directory, reload systemd and start the monitor. For a game-service rollback, stop the managed stack during downtime, confirm all processes exited, restore the previous units and run systemctl --user daemon-reload. See LOGGING-SETUP.md for service ownership and recovery notes.
### Process readiness

Update both the plugin and monitor.php and restart swg-monitor.service. Galaxy readiness comes from cluster metrics. Individual rows use the CentralServer pulse or sockets owned by each PID. Connected means an established TCP link. Listening and UDP bound show an open socket. These checks cannot confirm a successful login or message delivery. Unverified means the monitor has no process-specific signal. Unknown means the inventory is stale. Scene readiness appears separately when supplied by the game.

### WordPress monitor recovery

Install the updated WordPress plugin and main monitor first. On the logging VM, run these commands as swg from the updated transfer directory. Skip the helper copy if working directly in ~/swg-main/ops. The service uses the monitor's certificate settings, environment file and state directory. The heartbeat URL must end in /heartbeat. The helper replaces this suffix with /recovery. Omit the corresponding PHP extension flags in the service unit if OpenSSL or JSON is built into PHP.

```bash
install -m 600 recover-monitor.php ~/swg-main/ops/
install -m 644 logging-units/swg-recovery.{service,timer} ~/.config/systemd/user/
systemctl --user daemon-reload
systemctl --user start swg-recovery.service
systemctl --user enable --now swg-recovery.timer
```

The timer checks WordPress every 30 seconds. After 60 seconds without a heartbeat, WordPress can request a monitor restart. Administrators can also use **Server monitor → Restart ops monitor**. Manual requests expire after two minutes. Requests are limited to one per five minutes and blocked during pending galaxy operations. WordPress must be reachable for recovery. The timer only controls swg-monitor.service.

For intentional monitor downtime, stop swg-recovery.timer first and start it again after maintenance. Check the timer with `systemctl --user list-timers swg-recovery.timer`.

## PostgreSQL checks for Ops

Install the native PHP CLI `pgsql` extension on the game host. WordPress uses `pdo_pgsql` separately. Set `databaseProtocol=POSTGRESQL` in [dbProcess]. Use matching DSN and databaseUID values with `databasePWD=@libpq` in [dbProcess] and [LoginServer]. LoginServer may inherit the default protocol. Use a database name, a credential-free URI such as `postgresql://localhost:5432/swg`, or simple libpq parameters such as `host=localhost port=5432 dbname=swg`. Keep credentials in the swg user's `~/.pgpass` with mode 600. If using PGPASSFILE, set it for both the shell and services in their environments, including `~/.config/swg-logging.env`.

Update WordPress and the complete Ops package together. As swg, run `bash install.sh` from the extracted Ops directory when no restart is pending. Skip OCI8, review the environment and monitor.json in nano, and keep `START_GAME=no` while the galaxy is running. Run `bash ~/swg-main/ops/logging-control.sh database` to test the active CFG. At the next planned full stop use `bash ~/swg-main/ops/logging-control.sh start` to refresh managed units and check the generated CFG before launch.

The monitor checks PostgreSQL 14+, writable status, protocol 272 and required game tables. The heartbeat reports state, elapsed milliseconds and sample age. Normal checks are cached for 30 seconds. Missing, stale or failed checks block WordPress restart and CFG apply actions. Ops checks again before warning players and before applying changes or draining services. Intentional stops and monitor recovery remain available. Ops never starts or migrates PostgreSQL.
