#!/usr/bin/env bash
# Builds a new board the way a user would (composer create-project carrier/app), from this
# checkout's skeleton/ and packages/framework/, then calls it over telnet and the web.
set -euo pipefail

root="$(cd "$(dirname "$0")/../.." && pwd)"
work="$(mktemp -d "${TMPDIR:-/tmp}/carrier-skeleton.XXXXXX")"
board="$work/board"
telnet_port="${SKELETON_TELNET_PORT:-2391}"
web_port="${SKELETON_WEB_PORT:-8091}"
server_pid=""

cleanup() {
    [[ -n "$server_pid" ]] && kill "$server_pid" 2>/dev/null || true
    [[ -n "${KEEP:-}" ]] && echo "kept $board" || rm -rf "$work"
}
trap cleanup EXIT

repo() { printf '{"type":"path","url":"%s","options":{"symlink":false}}' "$1"; }

echo "== create-project into $board"
# --repository only reaches the project download, so the framework's path repository is added to
# the new project before its dependencies are installed and its post-create scripts run.
composer create-project carrier/app "$board" --repository="$(repo "$root/skeleton")" \
    --stability=dev --no-install --no-scripts --no-interaction --no-progress
cd "$board"
composer config repositories.framework "$(repo "$root/packages/framework")"
composer install --no-interaction --no-progress 2>&1 | grep -vE '^\s+- (Installing|Downloading|Locking)' | tail -3
composer run-script post-create-project-cmd --no-interaction 2>&1 | sed 's/\x1b\[[0-9;]*m//g'
test -f app/Menus.php && test -f resources/web/index.html && test -f storage/carrier.sqlite
echo "== board and web installed, database migrated"

[[ "$(php carrier install board)" == *"already exist and were kept"* ]] || { echo "reinstalling board overwrote files"; exit 1; }
php carrier install games > /dev/null && php carrier install amber > /dev/null
test -f app/Doors/Glowcrawl.php && test -f doors/fortune/fortune.php && test -f resources/themes/amber/theme.php
[[ "$(php carrier about)" == *"glowcrawl, viper, hilo, fortune"* ]] || { echo "games kit doors were not discovered"; exit 1; }
echo "== games and amber installed; reinstalling keeps existing files"
php carrier install | sed 's/\x1b\[[0-9;]*m//g'

TELNET_ADDRESS="127.0.0.1:$telnet_port" WEB_ADDRESS="127.0.0.1:$web_port" SSH_ADDRESS=off RLOGIN_ADDRESS=off \
    php carrier serve > "$work/serve.log" 2>&1 &
server_pid=$!

for _ in $(seq 50); do
    curl -fsS -o /dev/null "http://127.0.0.1:$web_port/" 2>/dev/null && break
    sleep 0.2
done
[[ "$(curl -fsS "http://127.0.0.1:$web_port/")" == *xterm* ]] || { echo "web terminal did not answer"; cat "$work/serve.log"; exit 1; }
echo "== web terminal answers on :$web_port"

php "$root/tools/skeleton/smoke.php" "$root" "127.0.0.1:$telnet_port"
echo "== skeleton OK"
