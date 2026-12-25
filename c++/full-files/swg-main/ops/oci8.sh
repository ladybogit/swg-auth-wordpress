#!/bin/bash
set -euo pipefail
fail() { echo "$*" >&2; exit 1; }
php=/usr/bin/php
probe() {
    "$php" "$@" -r 'if (!extension_loaded("oci8") || !function_exists("oci_connect")) exit(1);
        echo "OCI8 ",phpversion("oci8")," / Oracle Client ",oci_client_version(),PHP_EOL;'
}
probe && exit 0
echo "OCI8 missing from local PHP CLI. Skip OCI8 for PostgreSQL. Use pgsql on the game host and pdo_pgsql for WordPress."
[[ ${1:-} != --scan ]] || exit 1
read -r -p "Install or enable OCI8 here using sudo? [y/N] " answer
[[ $answer == [yY] ]] || exit 0
version=$("$php" -r 'echo PHP_MAJOR_VERSION,".",PHP_MINOR_VERSION;')
ext=$("$php" -r 'echo ini_get("extension_dir");')
ini=$("$php" -r 'echo PHP_CONFIG_FILE_SCAN_DIR;')
[[ $ext == /* && -d $ext && $ini == /* && -d $ini ]] || fail "Check PHP extension_dir and php --ini."
if [[ ! -f "$ext/oci8.so" ]] && command -v zypper >/dev/null; then
    sudo zypper install "php${version%%.*}-oci8" || echo "Package installation did not complete."
    probe && exit 0
fi
if [[ ! -f "$ext/oci8.so" ]]; then
    case "$version" in
        7.4) release=2.2.0 ;;
        8.0) release=3.0.1 ;;
        8.1) release=3.2.1 ;;
        8.[2-5]) release=3.4.0 ;;
        *) fail "Check PECL for a release supporting PHP $version." ;;
    esac
    read -r -p "Download OCI8 $release from PECL and compile locally? [y/N] " answer
    [[ $answer == [yY] ]] || fail "Build cancelled."
    for tool in phpize php-config curl gcc make autoconf tar; do
        command -v "$tool" >/dev/null || fail "Missing $tool. Install PHP development and build tools."
    done
    [[ $(php-config --version) == "$("$php" -r 'echo PHP_VERSION;')" ]] || fail "PHP development version mismatch."
    read -r -p "Oracle Instant Client Basic + SDK directory (absolute path): " client
    [[ $client == /* && -f "$client/libclntsh.so" && -f "$client/sdk/include/oci.h" ]] || fail "Install matching Oracle Instant Client Basic and SDK together first."
    build=$(mktemp -d)
    trap 'rm -rf -- "$build"' EXIT
    cd "$build"
    curl --proto '=https' -fsSL "https://pecl.php.net/get/oci8-$release.tgz" -o source.tgz
    tar -xzf source.tgz
    cd "oci8-$release"
    phpize
    ./configure --with-php-config="$(command -v php-config)" --with-oci8="instantclient,$client"
    make
    probe -d "extension=$PWD/modules/oci8.so" || fail "Check Oracle library loader paths before installing."
    sudo install -m 755 modules/oci8.so "$ext/oci8.so"
    probe && exit 0
fi
probe -d extension=oci8.so || fail "Check the installed OCI8 module and Oracle library paths."
file="$ini/50-swg-oci8.ini"
sudo sh -c 'set -C; echo extension=oci8.so > "$1"' sh "$file"
if ! probe; then
    sudo rm -- "$file"
    fail "OCI8 failed verification. Check php --ini."
fi
