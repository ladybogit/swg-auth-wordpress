# Shared by install.sh and uninstall.sh
files=(monitor.php host-health.php pg-health.php swg-live-cfg.php cfg-write.php logging-control.sh logging-profile.php check.php
       install.sh uninstall.sh package.sh oci8.sh recover-monitor.php check-expansion-access.sh check-script-alerts.sh
       monitor.shadhowfire.json monitor.example.json swg-monitor.env.example
       README.md LOGGING-SETUP.md SETUP.md test-control.php test-hook.cpp
       logging-units/swg-recovery.service logging-units/swg-recovery.timer)
for dir in systemd logging-units; do
    for f in swg-login.service swg-taskmanager.service swg-galaxy.target swg-monitor.service swg-stationchat.service; do
        files+=("$dir/$f")
    done
done
check_idle() {
    local f
    for f in request receipt inflight; do [[ ! -e "$spool/$f" ]] || fail "Review pending $f before updating."; done
    if [[ -s "$spool/state.json" ]]; then
        /usr/bin/php -r 'require "monitor.php"; $j=json_decode(file_get_contents($argv[1]),true,32,JSON_THROW_ON_ERROR); if ($j && !ops_terminal($j)) exit(1);' "$spool/state.json" || fail "Wait for the pending restart to finish."
    fi
}
