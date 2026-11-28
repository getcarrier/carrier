#!/usr/bin/env bash
# Rebuilds docs/images: seeds a scratch board, serves it on spare ports, logs two chatters in,
# then drives the web terminal with the `browse` CLI (real Chrome via its extension) through capture.js.
set -euo pipefail

cd "$(dirname "$0")/../.."
export DB_DATABASE=storage/screenshots.sqlite
OUT=/private/tmp/carrier-shots
WEB=127.0.0.1:8099
TELNET=127.0.0.1:2399

rm -f "$DB_DATABASE" && mkdir -p "$OUT" docs/images
php carrier migrate --fresh --seed > /dev/null
php tools/screenshots/seed-demo.php

php carrier serve --telnet="$TELNET" --ssh=off --rlogin=off --web="$WEB" --quiet &
pids=($!)
trap 'kill "${pids[@]}" 2>/dev/null || true' EXIT

until curl -sf "http://$WEB/api/status" > /dev/null; do sleep 0.3; done

php tools/screenshots/chatter.php "$TELNET" Phosphor \
    'anyone else remember the sound of a 2400 handshake?' \
    'the eeee-kssshhh part was the best bit' &
pids+=($!)
sleep 6
php tools/screenshots/chatter.php "$TELNET" Ghost \
    'every night of 1993' \
    '/me still has a US Robotics in the attic' &
pids+=($!)
sleep 8

browse execute --json "$(jq -n --rawfile code tools/screenshots/capture.js '{code: $code, timeoutMs: 900000}')"

cp "$OUT"/*.png docs/images/
(cd docs/images && magick -delay 230 -loop 0 matrix.png logon.png main-menu.png messages.png message-read.png \
    editor.png doors.png glowcrawl.png viper.png hilo.png teleconference.png main-menu-amber.png goodbye.png \
    -filter point -resize 50% -colors 32 -layers Optimize tour.gif)
echo "Copied $(ls "$OUT"/*.png | wc -l | tr -d ' ') screenshots to docs/images"
