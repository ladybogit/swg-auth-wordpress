#!/bin/bash
set -euo pipefail
umask 077
cd "$(dirname "$0")"
fail() { echo "$*" >&2; exit 1; }
[[ $(id -un) == swg && $HOME == /home/swg ]] || fail "Run as swg without sudo."
ops="$HOME/swg-main/ops"
spool="$HOME/swg-main/swg-ops"
units="$HOME/.config/systemd/user"
unit=swg-monitor.service
key="$HOME/.config/swg-monitor.env"
[[ -d "$HOME/swg-main/exe/linux" ]] || fail "Missing SWG installation."
[[ -s "$key" ]] && grep -Eq '^SWG_OPS_KEY=[a-zA-Z0-9_-]{32,}$' "$key" || fail "Set SWG_OPS_KEY in ~/.config/swg-monitor.env first."
chmod 600 "$key"
mkdir -p "$ops" "$spool" "$units"
chmod 700 "$spool"
[[ ! -L "$units/$unit" ]] || fail "Review linked monitor unit before installing."
if [[ -e "$units/$unit" ]] && ! cmp -s "$units/$unit" "logging-units/$unit" && ! cmp -s "$units/$unit" "systemd/$unit" &&
    ! cmp -s "$units/$unit" <(sed '/^EnvironmentFile=-.*swg-logging.env$/d' "logging-units/$unit"); then
    fail "Review the custom monitor unit before migration. Compare it to logging-units/$unit."
fi
for f in monitor.php pg-health.php check.php logging-profile.php swg-live-cfg.php cfg-write.php; do /usr/bin/php -l "$f"; done
stage=$(mktemp -d "$HOME/swg-install.XXXXXX")
trap 'rm -f "$stage/monitor.json"; rmdir "$stage"' EXIT
config=monitor.shadhowfire.json
if [[ -f "$ops/monitor.json" ]]; then config="$ops/monitor.json"; fi
/usr/bin/php check.php "$config" "$stage/monitor.json"
check_idle() {
    for f in request receipt inflight; do [[ ! -e "$spool/$f" ]] || fail "Review pending $f before updating."; done
    if [[ -s "$spool/state.json" ]]; then
        /usr/bin/php -r 'require "monitor.php"; $j=json_decode(file_get_contents($argv[1]),true,32,JSON_THROW_ON_ERROR); if ($j && !ops_terminal($j)) exit(1);' "$spool/state.json" || fail "Wait for the pending restart to finish."
    fi
}
check_idle
backup=$(mktemp -d "$HOME/swg-ops-backup.XXXXXX")
echo "Backup: $backup"
files=(monitor.php pg-health.php swg-live-cfg.php cfg-write.php monitor.json logging-control.sh logging-profile.php check.php install.sh
       monitor.shadhowfire.json monitor.example.json swg-monitor.env.example
       README.md LOGGING-SETUP.md SETUP.md test-control.php logging-units/swg-stationchat.service systemd/swg-stationchat.service)
if [[ ! -e "$ops/xampp-public.crt" ]]; then files+=(xampp-public.crt); fi
for dir in systemd logging-units; do
    for f in swg-login.service swg-taskmanager.service swg-galaxy.target swg-monitor.service; do files+=("$dir/$f"); done
done
for f in "${files[@]}"; do
    [[ -f "$f" || $f == monitor.json ]] || fail "Package missing $f"
done
for f in "${files[@]}"; do
    if [[ -e "$ops/$f" ]]; then mkdir -p "$backup/$(dirname "$f")"; cp -p "$ops/$f" "$backup/$f"; fi
done
if [[ -e "$units/$unit" ]]; then cp -p "$units/$unit" "$backup/$unit"; fi
running=0
if systemctl --user is-active --quiet "$unit"; then
    running=1
    systemctl --user stop "$unit"
fi
rollback() {
    trap - ERR
    set +e
    systemctl --user stop "$unit"
    for f in "${files[@]}"; do
        if [[ -f "$backup/$f" ]]; then cp -p "$backup/$f" "$ops/$f"; else rm -f "$ops/$f"; fi
    done
    if [[ -f "$backup/$unit" ]]; then cp -p "$backup/$unit" "$units/$unit"; else systemctl --user disable "$unit"; rm -f "$units/$unit"; fi
    systemctl --user daemon-reload
    if (( running )); then systemctl --user start "$unit"; fi
    echo "Monitor installation failed. Check the backup in $backup."
    exit 1
}
trap rollback ERR
for f in "${files[@]}"; do
    if [[ $f == monitor.json ]]; then
        install -m 600 "$stage/monitor.json" "$ops/monitor.json"
    elif [[ ! "$f" -ef "$ops/$f" ]]; then
        install -D -m 600 "$f" "$ops/$f"
    fi
done
install -m 644 "logging-units/$unit" "$units/$unit"
systemctl --user daemon-reload
systemctl --user start "$unit"
sleep 6
systemctl --user is-active --quiet "$unit"
systemctl --user enable "$unit"
trap - ERR
echo "Monitor installed. No game processes were started or stopped."
echo "Only after the galaxy is fully stopped, run: bash ~/swg-main/ops/logging-control.sh start"
