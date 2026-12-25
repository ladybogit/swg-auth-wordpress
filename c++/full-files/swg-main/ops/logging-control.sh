#!/bin/bash
# Run from the extracted update directory, as swg.
set -euo pipefail
umask 077
cd "$(dirname "$0")"
root="$HOME/swg-main"
ops="$root/ops"
units="$HOME/.config/systemd/user"
spool="$root/swg-ops"
fail() { echo "$*" >&2; exit 1; }
restart_monitor() {
    local failed=0
    echo "Restarting swg-monitor.service and checking WordPress..."
    systemctl --user restart swg-monitor.service || failed=1
    # Release the maintenance lock before the agent reports its next inventory.
    exec 9>&-
    sleep 5
    systemctl --user status swg-monitor.service --no-pager --full --lines=0 || failed=1
    echo "Recent monitor messages:"
    journalctl --user -q -u swg-monitor.service -n 20 --no-pager ||
        echo "For system logs run: sudo journalctl _SYSTEMD_USER_UNIT=swg-monitor.service -n 20 --no-pager"
    php "$ops/check.php" "$ops/monitor.json" || failed=1
    if (( failed )); then
        echo "Monitor check failed. Game services were left running. Check the monitor logs before retrying." >&2
        echo "sudo journalctl _SYSTEMD_USER_UNIT=swg-monitor.service -n 20 --no-pager" >&2
        return 1
    fi
    echo "Monitor active and WordPress route reachable. Check Server Monitor for a fresh heartbeat."
}
[[ $(id -un) == swg && $HOME == /home/swg ]] || fail "Run from the swg account without sudo."
mode=${1:-check}
case "$mode" in
    help|-h|--help)
        echo "Galaxy:  bash logging-control.sh start|stop|shutdown|restart|status"
        echo "Monitor: bash logging-control.sh monitor start|stop|restart|status"
        echo "Local stop and restart begin a graceful drain immediately. Warn players first."
        exit 0 ;;
    status)
        exec systemctl --user --no-pager --full status swg-galaxy.target swg-stationchat.service swg-login.service swg-taskmanager.service ;;
    monitor)
        action=${2:-status}
        case "$action" in
            shutdown) action=stop ;;
            status) exec systemctl --user --no-pager --full status swg-monitor.service ;;
            start|stop|restart) ;;
            *) fail "Use monitor start, stop, restart or status." ;;
        esac
        if [[ $action != start && -d $spool ]]; then
            exec 9>"$spool/control.lock"
            flock -w 5 9 || fail "Another operation is in progress."
            php -r 'require "monitor.php"; ops_require_idle($argv[1]);' "$spool"
        fi
        if [[ $action == restart ]]; then
            restart_monitor
            exit 0
        fi
        systemctl --user "$action" swg-monitor.service
        echo "Monitor $action command completed."
        exit 0 ;;
    stop|shutdown|restart)
        [[ $mode != shutdown ]] || mode=stop
        result=0
        php -r 'require "monitor.php"; try {
            if (ops_local_galaxy($argv[1], $argv[2], $argv[3]) === "cold_start") exit(42);
        } catch (Throwable $e) { fwrite(STDERR, $e->getMessage().PHP_EOL); exit(1); }' "$mode" "$ops/monitor.json" "$spool" || result=$?
        if [[ $mode == restart && $result == 0 ]]; then
            # The PHP drain completed and released its lock. Recheck pending jobs.
            exec bash ./logging-control.sh monitor restart
        fi
        if [[ $mode != restart || $result != 42 ]]; then exit "$result"; fi
        echo "No active core processes found. Checking for a safe cold start."
        mode=start ;;
esac
if [[ $mode == start ]]; then
    exec 9>"$spool/control.lock"
    flock -w 5 9 || fail "Another operation is in progress."
    php -r 'require "monitor.php"; ops_require_idle($argv[1]);' "$spool"
fi
if [[ $mode == install && "$PWD" -ef "$ops" ]]; then exec bash ./install.sh; fi
case "$mode" in check|install|start) ;; *) fail "Run bash logging-control.sh help for usage.";; esac
php -l monitor.php
[[ -x /usr/bin/systemctl && -d "$spool" && -w "$spool" ]] || fail "Check systemctl and $spool."
php logging-profile.php "$root"
php -r 'if (!function_exists("posix_kill")) echo "PHP POSIX missing. Managed child actions remain unavailable.\n";'
if [[ -e "$root/exe/linux/.norestart" ]]; then
    echo "SWG .norestart is present. Managed child actions remain unavailable."
fi
if [[ "$mode" != start ]]; then
    systemctl --user is-active --quiet swg-monitor.service || fail "The monitor must be running."
    [[ -f "$spool/pulse" && $(( $(date +%s) - $(stat -c %Y "$spool/pulse") )) -lt 15 ]] || fail "Check the CentralServer pulse."
    for file in inflight request receipt; do [[ ! -e "$spool/$file" ]] || fail "Review $file before changing the monitor."; done
    if [[ -f "$spool/state.json" ]]; then
        php -r 'require "monitor.php"; $j=json_decode(file_get_contents($argv[1]),true,32,JSON_THROW_ON_ERROR); if ($j && !ops_terminal($j)) exit(1);' "$spool/state.json" || fail "Wait for the current job to finish."
    fi
    echo "Current SWG processes and their parents:"
    ps -eo comm,ppid,pid | awk '$1 ~ /^(CentralServer|TaskManager|LoginServer|SwgDatabaseServ|ChatServer|ConnectionServe|LogServer|CommoditiesServ|MetricsServer|stationchat)$/ {print}'
    if [[ "$mode" == check ]]; then echo "Checks complete. Nothing changed."; exit 0; fi
    backup=$(mktemp -d "$HOME/swg-ops-backup.XXXXXX")
    echo "Monitor backup: $backup"
    cp "$ops/monitor.php" "$ops/monitor.json" "$backup/"
    php logging-profile.php "$root" "$backup/new.json"
    systemctl --user stop swg-monitor.service
    rollback() {
        trap - ERR
        echo "Restoring monitor files."
        install -m 600 "$backup/monitor.php" "$backup/monitor.json" "$ops/"
        systemctl --user restart swg-monitor.service
        exit 1
    }
    trap rollback ERR
    install -m 600 monitor.php "$ops/monitor.php"
    install -m 600 "$backup/new.json" "$ops/monitor.json"
    systemctl --user start swg-monitor.service
    sleep 6
    systemctl --user is-active --quiet swg-monitor.service
    trap - ERR
    echo "Only the monitor restarted. Refresh WordPress. Core services require the separate maintenance start."
    exit 0
fi

# Check the runtime before changing units or launching any game process.
php -r '
require "host-health.php";
$d=ops_dependencies();
foreach (["java","openssl"] as $name)
    if (!$d[$name]) { fwrite(STDERR,"Missing dependency: $name\n"); exit(1); }
if ($d["postgres"] && !$d["pgsql"]) exit(1);
if (!is_readable($argv[1]."/exe/linux/servercommon.cfg") || !is_writable($argv[1]) ||
    disk_free_space($argv[1]) < 1048576) exit(1);
' "$root" || fail "Check Java, PHP modules, disk space and servercommon.cfg."
systemctl --user is-active --quiet swg-monitor.service || echo "Monitor offline. Launch will attempt recovery."
php "$ops/check.php" "$ops/monitor.json" || echo "WordPress route unavailable. Check the monitor after launch."
# Start only after a normal full stop. Do not use ant start (it invokes stop).
command -v ant >/dev/null || fail "Ant missing from the launch environment."
php -r '$c=json_decode(file_get_contents($argv[1])); exit(empty($c->requireUnitOwnership)?1:0);' "$ops/monitor.json" || fail "Install the monitor profile first."
check_stopped() {
    local exe
    for exe in /proc/[0-9]*/exe; do
        case "$(readlink "$exe" 2>/dev/null || true)" in
            */stationchat|*/TaskManager|*/LoginServer|*/CentralServer|*/PlanetServer|*/SwgGameServer|*/ChatServer|*/SwgDatabaseServer|*/LogServer|*/ConnectionServer|*/MetricsServer|*/CommoditiesServer)
                fail "Existing game processes detected. No additional stack will be started." ;;
        esac
    done
    for unit in swg-taskmanager.service swg-login.service swg-stationchat.service swg-galaxy.target; do
        if systemctl --user is-active --quiet "$unit"; then fail "$unit is already active."; fi
    done
}
check_stopped
mkdir -p "$units"
replace=()
stock_unit() {
    php -n -r '
    function normalized($path) {
        $lines=file($path,FILE_IGNORE_NEW_LINES|FILE_SKIP_EMPTY_LINES);
        if (!$lines) exit(1);
        foreach ($lines as &$line) {
            if (in_array($line,["Environment=SWG_OPS_DIR=%h/.swg-ops","Environment=SWG_OPS_DIR=%h/swg-main/swg-ops","Environment=SWG_OPS_DIR=/home/swg/swg-main/swg-ops"],true)) $line="Environment=SWG_OPS_DIR=SHARED";
        }
        return $lines;
    }
    exit(normalized($argv[1])===normalized($argv[2])?0:1);
    ' "$1" "$2"
}
for unit in swg-taskmanager.service swg-login.service swg-stationchat.service swg-galaxy.target; do
    if [[ -e "$units/$unit" || -L "$units/$unit" ]]; then
        cmp -s "logging-units/$unit" "$units/$unit" && continue
        [[ -f "$units/$unit" && ! -L "$units/$unit" && -s "systemd/$unit" ]] || fail "Review $unit before replacing a linked or unknown unit."
        # Also recognise the previous stock layout without StationChat ordering.
        if ! stock_unit "$units/$unit" "systemd/$unit" &&
           ! stock_unit "$units/$unit" <(sed -e '/^ExecStartPre=.*pgrep/d' -e '/^After=swg-stationchat.service$/d' "systemd/$unit") &&
           ! cmp -s "$units/$unit" <(sed -e '/^After=swg-stationchat.service$/d' -e 's/ swg-stationchat.service$//' -e 's/=swg-stationchat.service swg-login/=swg-login/' "logging-units/$unit"); then
            fail "Custom $unit detected. Compare locally with: diff -u ~/.config/systemd/user/$unit logging-units/$unit"
        fi
        replace+=("$unit")
    fi
done
(cd "$root" && ant create_symlinks webcfg)
check_stopped
[[ -x "$root/chat/stationchat" ]] || fail "Missing chat/stationchat binary."
for exe in LoginServer TaskManager; do [[ -x "$root/exe/linux/bin/$exe" ]] || fail "Missing $exe binary."; done
if (( ${#replace[@]} )); then
    backup=$(mktemp -d "$HOME/swg-unit-backup.XXXXXX")
    echo "Previous units backed up in $backup"
    for unit in "${replace[@]}"; do cp -p "$units/$unit" "$backup/"; done
    for unit in "${replace[@]}"; do install -m 644 "logging-units/$unit" "$units/$unit"; done
fi
for unit in swg-taskmanager.service swg-login.service swg-stationchat.service swg-galaxy.target; do
    [[ -e "$units/$unit" ]] || install -m 644 "logging-units/$unit" "$units/$unit"
done
php -r '
$lines="";
foreach (["PATH","LD_LIBRARY_PATH","ORACLE_HOME","ORACLE_SID","TNS_ADMIN","NLS_LANG","JAVA_HOME","LANG","LC_ALL","SWG_CRS_DIR"] as $name) {
    $value=getenv($name);
    if ($value===false) continue;
    if (strpbrk($value,"\r\n")!==false) exit(1);
    $lines.=$name."=\"".addcslashes($value,"\\\"")."\"\n";
}
$tmp=tempnam(dirname($argv[1]),"swg-launch-");
if (!file_put_contents($tmp,$lines) || !rename($tmp,$argv[1])) exit(1);
' "$HOME/.config/swg-logging.env"
systemctl --user daemon-reload
systemctl --user start swg-galaxy.target
systemctl --user is-active swg-stationchat.service
systemctl --user is-active swg-login.service
systemctl --user is-active swg-taskmanager.service
echo "Game units started. Check ~/swg-main/output.log and WordPress for a fresh pulse."
restart_monitor
