#!/bin/sh
set -eu
umask 077
cd "$(dirname "$0")"
ops="$HOME/swg-main/ops"
dir="$HOME/swg-main/swg-ops"
[ "$(id -un)" = swg ] && [ "$HOME" = /home/swg ] || { echo "Run as swg without sudo."; exit 1; }
[ "$PWD" != "$ops" ] || { echo "Extract into a separate directory."; exit 1; }
systemctl --user is-active --quiet swg-monitor.service || { echo "Start the existing monitor first."; exit 1; }
php -l monitor.php
backup=$(mktemp -d "$HOME/swg-monitor-backup.XXXXXX")
echo "Backup: $backup"
cp "$ops/monitor.php" "$ops/monitor.json" "$backup/"
php -r '
$c=json_decode(file_get_contents($argv[1]),false,32,JSON_THROW_ON_ERROR);
if (!is_object($c) || empty($c->url) || !empty((array)($c->restart??[])) || !empty($c->managedRespawn)) {
    fwrite(STDERR,"Unexpected configuration or existing restart actions. No changes made.\n"); exit(1);
}
$c->monitorOnly=false;
if (!file_put_contents($argv[2],json_encode($c,JSON_THROW_ON_ERROR|JSON_PRETTY_PRINT|JSON_UNESCAPED_SLASHES)."\n")) exit(1);
' "$ops/monitor.json" "$backup/updated.json"
install -m 600 monitor.php "$ops/monitor.php"
install -m 600 "$backup/updated.json" "$ops/monitor.json"
systemctl --user restart swg-monitor.service
sleep 6
if ! systemctl --user is-active --quiet swg-monitor.service; then
    echo "Monitor failed. Restoring previous monitor files."
    install -m 600 "$backup/monitor.php" "$backup/monitor.json" "$ops/"
    systemctl --user restart swg-monitor.service
    exit 1
fi
echo "Monitor updated. No game services restarted."
if [ -f "$dir/pulse" ] && [ "$(( $(date +%s) - $(stat -c %Y "$dir/pulse") ))" -lt 15 ]; then
    echo "Recent CentralServer pulse found. Refresh WordPress Server monitor."
else
    echo "No recent pulse in $dir. Planet controls will stay disabled until the pulse arrives."
    for pid in $(pgrep -x CentralServer || true); do
        if grep -aFq SWG_OPS_DIR "/proc/$pid/exe"; then
            echo "CentralServer $pid contains the SWG_OPS_DIR setting."
        else
            echo "Cannot confirm the patch in the running CentralServer $pid."
        fi
        if ! grep -azxq "SWG_OPS_DIR=$dir" "/proc/$pid/environ"; then
            echo "Check the startup script. CentralServer needs SWG_OPS_DIR=$dir in its launch environment."
        else
            echo "CentralServer directory matches. Check permissions and the SwgOps tick hook."
        fi
    done
fi
