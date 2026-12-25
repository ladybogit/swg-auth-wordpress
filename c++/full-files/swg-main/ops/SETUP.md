# SWG server monitor

For the combined openSUSE restart-button package, follow [README.md](README.md) first. Run `bash ~/ops/install.sh` as swg for the managed profile. Skip OCI8 on PostgreSQL hosts. Review the [environment](README.md#monitor-environment), [monitor settings](README.md#opsmonitorjson) and [startup choice](README.md#game-server-and-monitor) in nano. For removal, follow [Uninstall](README.md#uninstall). The manual setup below uses a different example directory. Keep the monitor and CentralServer on the same SWG_OPS_DIR.

SWG Auth → Server monitor is available to administrators with manage_options. This package targets Linux SWG-Source with one monitored host per galaxy. Use a separate monitor, key, working directory and executable tree for each galaxy. It tracks processes, not network health. Another host's processes are not discovered automatically.

For automatic recovery and the Restart ops monitor button, install the [separate recovery timer](README.md#wordpress-monitor-recovery) on the logging VM. Match the working directory, monitor script location and SWG_OPS_DIR to your installation.

## WordPress

In SWG Auth → Settings → Secret Keys, find the SWG_OPS_KEY row matching the exact CLUSTER_LIST.NAME used in monitor.json. Use a distinct key for each galaxy. Click Generate New Key, then Save Settings. Copy the saved value into the monitor's private SWG_OPS_KEY environment variable and restart the monitor. Keep the LoginServer and ticket keys separate.

To manage keys outside the dashboard, set SWG_OPS_KEYS in wp-config.php before WordPress loads. Use the same key in the corresponding monitor environment. Entries in wp-config.php take precedence over the settings page for the same galaxy.

```php
define( 'SWG_OPS_KEYS', array(
    'Test' => 'REPLACE_WITH_YOUR_64_HEX_KEY',
) );
```

Use the same galaxy identifier in the JSON file. Letters, numbers, dots, underscores and hyphens are supported. Use HTTPS with valid certificates. Keep both machines' clocks synchronized. The agent posts to /wp-json/swg-ops/v1/heartbeat and requires no public listening port.

## Host setup

1. Stage on a test galaxy first. Back up source, live configuration and databases. Follow README.md for folder installation. The full CentralServer.cpp is based on SWG-Source upstream. Preserve any existing local edits when merging. SwgOps.hpp belongs beside it. No other game binaries require source changes.
2. From swg-main use your existing SWG build environment and run ant compile_src. Install the rebuilt CentralServer using your usual rollout. Run the agent as the same unprivileged OS user as CentralServer. Use PHP CLI 7.4+ with HTTPS streams, JSON and proc_open. The optional managedRespawn feature also needs POSIX support.
3. Create a private local spool with install -d -m 700 "$HOME/.swg-ops". Set SWG_OPS_DIR to its absolute path for both the monitor and CentralServer. TaskManager needs to pass that variable to its child processes. Only the monitor needs SWG_OPS_KEY. Keep this spool outside all web directories. Do not share it with the CRS relay.
4. Copy ops/monitor.example.json to ops/monitor.json. Replace the URL, root, executable directories and service definitions with the ones actually used by your galaxy. The monitor matches canonical executable paths under bins using /proc. expected adds offline rows and extra registers additional executable names. PlanetServer and SwgGameServer rows use the sceneID launch argument. Use separate executable trees if you run multiple galaxies on one host.
5. Start the monitor independently from the processes being managed. For a foreground test, export SWG_OPS_DIR and SWG_OPS_KEY in a private environment and run php ops/monitor.php ops/monitor.json from swg-main. Never start a second copy of the game stack alongside a running galaxy.

## Restart actions

The agent checks for a recent CentralServer pulse before enabling actions. It rechecks the executable, PID, process start time and scene before execution. One request can be active per galaxy. All alerts use CentralServer's game systemMessage command, which is galaxy-wide. The countdown begins after submission to a ready game server. Individual player receipt is not guaranteed.

- PlanetServer uses "Restart this planet 5 mins". At 300 seconds the native ShutdownMessage is sent to that scene. After disconnection CentralServer requests a replacement unless one is already pending. A SwgGameServer row targets that worker alone. It uses the planet warning when it has a scene.
- CentralServer uses "restart 5 min all servers". At 300 seconds it starts the normal SWG shutdown and final database save. The operator-configured all action runs after CentralServer exits. It must restart the complete galaxy, including login, TaskManager, StationChat and other supervised services. A supervisor that already replaced CentralServer is checked for full recovery without issuing a second restart. Keep the monitor outside this group. Do not configure competing automatic restarts for CentralServer. Completion requires every previously running process to be replaced, including matching counts per service and scene.
- Other services broadcast "Restart NAME in 5 mins". The restart map uses fixed local argument arrays, never shell strings. Only {pid} and {scene} are substituted from the local process inventory. Use absolute executable paths. A systemctl restart action is enabled only for an active unit. Service scripts must return promptly and exit nonzero on failure.
- managedRespawn is an explicit opt-in for services already supervised by SWG. The monitor sends SIGTERM to that specific process and checks for a replacement. Confirm the supervisor respawns each entry in your build before enabling it. Remove unverified entries and use your supervisor commands instead. No signals are sent directly to database services. The sample database helper path is a placeholder for your database-safe maintenance procedure. Without that helper the database button stays disabled. Do not map a single service to a full galaxy restart.
- A missing restart action or stale heartbeat disables the button. The monitor only confirms new process identities, not that players can log in. A missing replacement is marked unconfirmed. If the warning cannot be issued, the restart is blocked.

## Optional user systemd examples

The examples assume swg-main lives under the service user's home directory and the server has already been built and configured. Adjust all paths, environment, libraries and startup arguments to match the working installation. Do not install the game units if a supervisor already manages these processes. In that case use its actions in monitor.json.

Copy the needed units from ops/systemd into ~/.config/systemd/user/. The sample swg-galaxy.target owns LoginServer, StationChat and TaskManager through PartOf. TaskManager owns its children. The monitor is intentionally separate. Set SWG_OPS_KEY in a private ~/.config/swg-monitor.env file with mode 600. Run systemctl --user daemon-reload. On a stopped test galaxy using these units start swg-galaxy.target, then swg-monitor.service. Ensure the user manager persists after logout. A standalone TaskManager restart can interrupt all its child services. Disable it if you only use full maintenance windows.

## Verification and recovery

Check that the page shows the expected PIDs and groups before scheduling anything. A missed heartbeat for more than 20 seconds displays unknown status. Each selection displays the affected scope and warning for confirmation. The browser may be closed after submitting. The local monitor keeps its countdown in state.json, including across a monitor restart. Requests that arrive too late are rejected. If downtime exceeds 15 seconds past the deadline the monitor skips the late restart. The last 20 results are kept per galaxy. The existing admin-command history records the request.

If a crash leaves a request, inflight or receipt file, stop the monitor, reconcile the actual server state and archive the spool before restarting the monitor. Avoid replaying a request of uncertain status. An interrupted full shutdown can remain in draining until CentralServer exits or its timeout is reached. Never manually launch two copies of the same service.

Run php test-control.php in the ops folder for the simulated controls. The hook test is test-hook.cpp. Compile the latter with C++14 and run in an empty temporary directory with SWG_OPS_DIR unset. Tests simulate server actions. No production process is restarted.
