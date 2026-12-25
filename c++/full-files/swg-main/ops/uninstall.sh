#!/bin/bash
set -euo pipefail
umask 077
cd "$(dirname "$0")"
fail() { echo "$*" >&2; exit 1; }
[[ $(id -un) == swg && $HOME == /home/swg ]] || fail "Run as swg without sudo."
ops="$HOME/swg-main/ops"
spool="$HOME/swg-main/swg-ops"
units="$HOME/.config/systemd/user"
source ./package.sh
echo "This removes stock Ops units and archives installed scripts. Stop the galaxy first."
read -r -p "Type UNINSTALL to proceed: " reply
[[ $reply == UNINSTALL ]] || fail "Cancelled."
systemctl --user show-environment >/dev/null
exec 9>"$spool/control.lock"
flock -w 5 9 || fail "Another operation is in progress."
check_idle
managed=()
for unit in swg-recovery.timer swg-recovery.service swg-monitor.service swg-galaxy.target swg-login.service swg-taskmanager.service swg-stationchat.service; do
    path="$units/$unit"
    [[ -e "$path" || -L "$path" ]] || continue
    [[ ! -L "$path" ]] && cmp -s "$path" "logging-units/$unit" || fail "Review custom or linked $unit before removal."
    case "$unit" in
        swg-monitor.service|swg-recovery.*) ;;
        *) [[ $(systemctl --user show -p ActiveState --value "$unit") =~ ^(inactive|failed)$ ]] || fail "Stop $unit first." ;;
    esac
    managed+=("$unit")
done
backup=$(mktemp -d "$HOME/swg-ops-uninstall.XXXXXX")
echo "Backup: $backup"
for unit in "${managed[@]}"; do cp -p "$units/$unit" "$backup/"; done
for unit in "${managed[@]}"; do
    case "$unit" in
        swg-recovery.*|swg-monitor.service) systemctl --user stop "$unit" ;;
    esac
    systemctl --user disable "$unit"
    rm -- "$units/$unit"
done
systemctl --user daemon-reload
for f in "${files[@]}"; do
    [[ -f "$ops/$f" && ! -L "$ops/$f" ]] || continue
    mkdir -p "$backup/ops/$(dirname "$f")"
    mv -- "$ops/$f" "$backup/ops/$f"
done
echo "Ops removed. Kept monitor.json, certificate, environment, state, shared dependencies and game files."
