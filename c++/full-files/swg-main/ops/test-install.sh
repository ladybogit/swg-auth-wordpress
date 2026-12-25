#!/bin/bash
# Exercise the interactive flow in a temporary home with stubbed host commands.
set -euo pipefail
cd "$(dirname "$0")"
sandbox=$(mktemp -d)
trap 'rm -rf -- "$sandbox"' EXIT
export HOME="$sandbox/home"
mkdir -p "$HOME/swg-main/exe/linux" "$sandbox/pkg"
source ./package.sh
for f in "${files[@]}" xampp-public.crt; do
    mkdir -p "$sandbox/pkg/$(dirname "$f")"
    cp "$f" "$sandbox/pkg/$f"
done
cd "$sandbox/pkg"
for f in install.sh uninstall.sh; do
    sed -i -e '/^cd /d' -e '/^\[\[ $(id -un)/d' -e '/^\[\[ -x \/usr\/bin\/php/d' -e 's|/usr/bin/php|mock_php|g' "$f"
done
run_script() (
    mock_php() { if [[ $1 == check.php ]]; then cp "$2" "$3"; fi; }
    nano() { if [[ $2 == */swg-monitor.env ]]; then echo SWG_OPS_KEY=12345678901234567890123456789012 > "$2"; fi; }
    install() {
        while (( $# > 2 )); do shift; done
        local dest=$2
        mkdir -p "$(dirname "$dest")"
        cp "$1" "$dest"
    }
    systemctl() { [[ $2 != start || ${simulate_failure:-0} == 0 ]]; }
    bash() { [[ $1 == oci8.sh ]]; }
    sleep() { :; }
    flock() { :; }
    chmod() { :; }
    local script=$1
    set --
    set -eE
    source "./$script"
)
run_script install.sh <<< $'\n\n'
live="$HOME/swg-main/ops"
[[ -f $live/monitor.json && -f $live/uninstall.sh ]]
echo previous > "$live/monitor.php"
set +e
simulate_failure=1 run_script install.sh <<< $'\n\n'
result=$?
set -e
[[ $result != 0 && $(<"$live/monitor.php") == previous ]]
: > "$HOME/swg-main/swg-ops/request"
set +e
run_script uninstall.sh <<< UNINSTALL
result=$?
set -e
[[ $result != 0 && -f $live/monitor.php ]]
rm "$HOME/swg-main/swg-ops/request"
run_script uninstall.sh <<< UNINSTALL
[[ ! -e $live/monitor.php && -f $live/monitor.json && -f $HOME/.config/swg-monitor.env ]]
echo "Installer smoke test passed."
