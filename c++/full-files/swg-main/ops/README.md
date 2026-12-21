# SWG Ops • Restart controls

Use this one folder for the Shadhowfire installation. It replaces the separate HTTPS, planets and logging updates. Keep it outside the web root. Do not run update-planets.sh or the older split installers afterwards.

## Existing openSUSE server

Copy swg-ops.tar.gz into /home/swg. Use the swg account. Keep the monitor running and do not queue restarts during setup. Extract into a staging folder to preserve the live files for backup.

    cd /home/swg
    mkdir -p swg-ops-update
    tar -xzf swg-ops.tar.gz -C swg-ops-update
    cd swg-ops-update/ops
    bash install.sh

The installer checks the existing monitor.json, HTTPS route and stock launch commands. It keeps the existing galaxy, URL, bins and certificate, enables the logging profile, backs up files under ~/swg-ops-backup.* and restarts the monitor only. It supports installation with the galaxy stopped. If you already copied ops into ~/swg-main/ops, you can run bash install.sh there, but the backup cannot recover files overwritten before installation.

## Core restart buttons

Only after the entire game stack is stopped for maintenance, run the following once.

    bash ~/swg-main/ops/logging-control.sh start
    systemctl --user is-active swg-monitor.service swg-login.service swg-taskmanager.service swg-galaxy.target
    tail -f ~/swg-main/output.log

The launcher backs up recognized old service files under ~/swg-unit-backup.* and migrates them to logging-units. It stops on unfamiliar custom units. It runs the stock Ant preparation targets, sets SWG_OPS_DIR=/home/swg/swg-main/swg-ops and starts LoginServer and TaskManager. Use this start command for future cold starts. Do not launch startWithLogging.sh alongside it.

Wait for the game to initialize. Confirm ~/swg-main/swg-ops/pulse updates and check SWG Auth → Server monitor. The nested rows show the available actions. A restart confirmation sends a galaxy-wide warning and begins the five-minute countdown. CentralServer requests a shutdown of the galaxy and restart of the managed target. TaskManager affects its children. StationChat requires its own active swg-stationchat.service. The database needs a separate database-safe procedure.

## Fresh setup and dependencies

- Windows WordPress administrator — upload wordpress/swg-auth-v1.0.0.zip under Plugins → Add New Plugin. The nested restart buttons are included. The Linux installer does not install WordPress.
- Linux — requires the existing stock swg-main build with its start scripts, Ant, a systemd user session, Bash and PHP CLI with JSON, OpenSSL and HTTPS streams. PHP POSIX is needed for supervised child actions. Confirm supervisor respawn on staging before using these actions.
- First installation — copy swg-monitor.env.example to ~/.config/swg-monitor.env only if that file does not already exist. Set permissions to 600 and replace the placeholder using SWG Auth → Server Config. Never share the saved key. The public XAMPP certificate is included. No private keys are bundled.
- Without an existing monitor.json, the installer uses monitor.shadhowfire.json. Verify the galaxy, LAN address and binary paths before installing. The generic monitor.example.json is reference material.
- The server hook is already installed if CentralServer regularly updates pulse. Otherwise merge centralserver/CentralServer.cpp and SwgOps.hpp into src/engine/server/application/CentralServer/src/shared/ in your compatible checkout, compile with ant compile_src and deploy the rebuilt CentralServer during maintenance. The installer does not overwrite game sources.
- systemd contains the original reference units for migration checks. logging-units contains the new launch units. Leave both folders intact.

## Verify or recover

    systemctl --user status swg-monitor.service --no-pager
    sudo journalctl _SYSTEMD_USER_UNIT=swg-monitor.service -n 30 --no-pager
    ls -l ~/swg-main/swg-ops/pulse

If monitor installation fails, check the printed backup path. With no pending job, stop the monitor, restore its previous files and unit from that directory, reload systemd and start the monitor. For a game-service rollback, stop the managed stack during downtime, confirm all processes exited, restore the previous units and run systemctl --user daemon-reload. See LOGGING-SETUP.md for service ownership and recovery notes.
