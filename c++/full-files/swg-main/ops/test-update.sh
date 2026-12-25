#!/bin/bash
# Exercise a staged update with the systemd restart replaced in the isolated copy only.
set -euo pipefail
cd "$(dirname "$0")"
base=$(mktemp -d)
trap 'rm -rf -- "$base"' EXIT
umask 077
mkdir -p "$base/swg-main/ops" "$base/swg-monitor-next" "$base/spool"
for file in monitor.php host-health.php swg-live-cfg.php cfg-write.php pg-health.php; do
    if [[ -f $file ]]; then cp "$file" "$base/swg-main/ops/"; fi
done
cd "$base/swg-main/ops"
sed -i 's@/usr/bin/systemctl --user --no-block restart swg-monitor.service@/usr/bin/true@' host-health.php
if grep -q systemctl host-health.php; then exit 1; fi
cp *.php "$base/swg-monitor-next/"
echo '{}' > monitor.json
cd "$base/spool"
php <<'PHP'
<?php
$root=dirname(getcwd()).'/swg-main';
$src=dirname($root).'/swg-monitor-next';
require $root.'/ops/monitor.php';
require $root.'/ops/host-health.php';
$cfg=['root'=>$root];
function verify_update($ok){if (!$ok) throw new Exception('Unexpected monitor update result');}
$old=ops_candidate($root.'/ops');
verify_update($old && $old===ops_candidate($src));
file_put_contents($src.'/monitor.php',"\n// release fixture\n",FILE_APPEND);
$new=ops_candidate($src);
verify_update($new!==$old && !ops_install_candidate($cfg,$old));
verify_update(!ops_install_candidate(['monitorOnly'=>true]+$cfg,$new));
verify_update(ops_install_candidate($cfg,$new));
verify_update(ops_candidate($root.'/ops')===$new);
$backups=glob(dirname($root).'/swg-monitor-backup.*');
verify_update(count($backups)===1 && ops_candidate($backups[0])===$old && is_file($backups[0].'/monitor.json'));
file_put_contents($src.'/monitor.php',"\nif (",FILE_APPEND);
verify_update(!ops_install_candidate($cfg,ops_candidate($src)) && ops_candidate($root.'/ops')===$new);
echo "Staged monitor update and backup checks passed\n";
PHP
