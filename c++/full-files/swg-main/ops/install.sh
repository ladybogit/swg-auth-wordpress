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
case ${1:-install} in
    uninstall|--uninstall) exec bash uninstall.sh ;;
    install) ;;
    *) fail "Usage: bash install.sh [uninstall]" ;;
esac
command -v nano >/dev/null || fail "Install nano first (sudo zypper install nano)."
[[ -x /usr/bin/php ]] || fail "Install PHP CLI first."
bash oci8.sh
stage=$(mktemp -d "$HOME/swg-install.XXXXXX")
trap 'rm -rf -- "$stage"' EXIT
edit_step() {
    echo "### $1"
    echo "$2"
    nano -I "$stage/$3"
    read -r -p "Press Enter to continue or type q to cancel: " reply
    [[ -z "$reply" ]] || fail "Cancelled before deployment."
}
[[ ! -L "$key" ]] || fail "Review linked environment file."
env_source=swg-monitor.env.example
if [[ -f "$key" ]]; then env_source="$key"; fi
install -m 600 "$env_source" "$stage/swg-monitor.env"
edit_step "Monitor environment" "Set SWG_OPS_KEY from WordPress Secret Keys for this galaxy." swg-monitor.env
[[ -s "$stage/swg-monitor.env" ]] && grep -Eq '^SWG_OPS_KEY=[a-zA-Z0-9_-]{32,}$' "$stage/swg-monitor.env" || fail "Expected SWG_OPS_KEY with at least 32 letters, digits, underscores or hyphens."
mkdir -p "$ops" "$spool" "$units"
chmod 700 "$spool"
[[ ! -L "$units/$unit" ]] || fail "Review linked monitor unit before installing."
if [[ -e "$units/$unit" ]] && ! cmp -s "$units/$unit" "logging-units/$unit" && ! cmp -s "$units/$unit" "systemd/$unit" &&
    ! cmp -s "$units/$unit" <(sed '/^EnvironmentFile=-.*swg-logging.env$/d' "logging-units/$unit"); then
    fail "Review the custom monitor unit before migration. Compare it to logging-units/$unit."
fi
for f in monitor.php host-health.php pg-health.php check.php logging-profile.php swg-live-cfg.php cfg-write.php; do /usr/bin/php -l "$f"; done
config=monitor.shadhowfire.json
if [[ -f "$ops/monitor.json" ]]; then config="$ops/monitor.json"; fi
install -m 600 "$config" "$stage/monitor.json"
edit_step "ops/monitor.json" "Review galaxy, HTTPS URL, certificate, game root and bins." monitor.json
/usr/bin/php check.php "$stage/monitor.json" "$stage/profile.json"
cat > "$stage/startup.conf" <<'EOF'
# The installer enables and starts the monitor.
# Set START_GAME=yes only for a fully stopped galaxy.
# The guarded launcher will run after monitor verification.
START_GAME=no
EOF
edit_step "Game server and monitor" "Choose whether to launch the game after setup." startup.conf
choice=$(grep -Ev '^[[:space:]]*(#|$)' "$stage/startup.conf" || true)
[[ $choice == START_GAME=no || $choice == START_GAME=yes ]] || fail "Expected one START_GAME=yes or START_GAME=no line."
exec 9>"$spool/control.lock"
flock -w 5 9 || fail "Another operation is in progress."
source ./package.sh
check_idle
backup=$(mktemp -d "$HOME/swg-ops-backup.XXXXXX")
echo "Backup: $backup"
files+=(monitor.json)
if [[ ! -e "$ops/xampp-public.crt" ]]; then files+=(xampp-public.crt); fi
if [[ -f "$key" ]]; then cp -p "$key" "$backup/swg-monitor.env"; fi
for f in "${files[@]}"; do
    [[ ! -L "$ops/$f" ]] || fail "Review linked $f."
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
    trap - ERR INT TERM
    set +e
    systemctl --user stop "$unit"
    for f in "${files[@]}"; do
        if [[ -f "$backup/$f" ]]; then cp -p "$backup/$f" "$ops/$f"; else rm -f "$ops/$f"; fi
    done
    if [[ -f "$backup/swg-monitor.env" ]]; then cp -p "$backup/swg-monitor.env" "$key"; else rm -f "$key"; fi
    if [[ -f "$backup/$unit" ]]; then cp -p "$backup/$unit" "$units/$unit"; else systemctl --user disable "$unit"; rm -f "$units/$unit"; fi
    systemctl --user daemon-reload
    if (( running )); then systemctl --user start "$unit"; fi
    echo "Monitor installation failed. Check the backup in $backup."
    exit 1
}
trap rollback ERR INT TERM
install -m 600 "$stage/swg-monitor.env" "$key"
for f in "${files[@]}"; do
    if [[ $f == monitor.json ]]; then
        install -m 600 "$stage/profile.json" "$ops/monitor.json"
    elif [[ ! "$f" -ef "$ops/$f" ]]; then
        install -D -m 600 "$f" "$ops/$f"
    fi
done
install -m 644 "logging-units/$unit" "$units/$unit"
systemctl --user daemon-reload
exec 9>&-
systemctl --user start "$unit"
sleep 6
systemctl --user is-active --quiet "$unit"
systemctl --user enable "$unit"
trap - ERR INT TERM
if [[ $choice == START_GAME=yes ]]; then
    echo "Monitor installed. Running guarded game start."
    bash "$ops/logging-control.sh" start
    exit
fi
echo "Monitor installed. No game processes were started or stopped."
echo "Only after the galaxy is fully stopped, run: bash ~/swg-main/ops/logging-control.sh start"
