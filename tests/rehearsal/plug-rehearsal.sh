#!/usr/bin/env bash
# SCRUM-114 rehearsal: EcoSync and a smart plug over MQTT, end to end, with tests/rehearsal/tasmota-plug.php
# standing in for the plug. With a real Tasmota plug, skip the emulator and follow docs/real-devices.md.
#
#   DB_USER=ecotest DB_PASS=ecotest bash tests/rehearsal/plug-rehearsal.sh
#
# It needs MariaDB/MySQL, mosquitto and mosquitto-clients, and builds a throwaway database (default ecosync_plug).
# Your .env is not touched: the rehearsal's settings are loaded first through PHP's auto_prepend_file.
# Part 1 (simulation): the "Lights off in empty zones" rule switches Lights-301 off, and the plug gets OFF.  (AC 1)
# Part 2 (live mode):  the plug's power reaches EcoSync, and the dashboard marks Lights-301 as Sensor.     (AC 2)
set -euo pipefail

ROOT=$(cd "$(dirname "$0")/../.." && pwd)
DB_NAME=${DB_NAME:-ecosync_plug}
DB_USER=${DB_USER:-root}
DB_PASS=${DB_PASS:-}
MQTT_PORT=${MQTT_PORT:-18830}
APP_PORT=${APP_PORT:-8095}
DEVICE=Lights-301
B="http://127.0.0.1:$APP_PORT"
WORK=$(mktemp -d)
PIDS=()
# The plug and the bridge each run a mosquitto_sub child: stop the children first, then the process.
cleanup() { for p in "${PIDS[@]}"; do pkill -P "$p" 2>/dev/null || true; kill "$p" 2>/dev/null || true; done; rm -rf "$WORK"; }
trap cleanup EXIT
say() { printf '%s %s\n' "$(date +%H:%M:%S)" "$*"; }
fail() { say "FAIL: $*"; exit 1; }
sql() { mysql -N -u "$DB_USER" ${DB_PASS:+-p"$DB_PASS"} "$DB_NAME" -e "$1"; }

# Settings for this run only, loaded before .env (the first value wins).
write_env() { # $1 = simulation | live
  printf 'DB_HOST=127.0.0.1\nDB_PORT=3306\nDB_NAME=%s\nDB_USER=%s\nDB_PASS=%s\nMQTT_HOST=127.0.0.1\nMQTT_PORT=%s\nAPP_MODE=%s\n' \
    "$DB_NAME" "$DB_USER" "$DB_PASS" "$MQTT_PORT" "$1" > "$WORK/env"
}
printf '<?php\nrequire_once %s;\n\\App\\Env::load(%s);\n' "'$ROOT/src/Env.php'" "'$WORK/env'" > "$WORK/prepend.php"
PHPX=(php -d "auto_prepend_file=$WORK/prepend.php")

say "Fresh database $DB_NAME"
mysql -u "$DB_USER" ${DB_PASS:+-p"$DB_PASS"} -e "DROP DATABASE IF EXISTS $DB_NAME; CREATE DATABASE $DB_NAME"
sql "SOURCE $ROOT/database/schema.sql" && sql "SOURCE $ROOT/database/seed.sql"
ID=$(sql "SELECT id FROM devices WHERE name = '$DEVICE'")
WATTS=$(sql "SELECT rated_watt FROM devices WHERE name = '$DEVICE'")
sql "UPDATE devices SET driver = 'mqtt' WHERE id = $ID"
say "$DEVICE is device $ID ($WATTS W), driver mqtt: EcoSync sends cmnd/ecosync-$ID/POWER"

mosquitto -p "$MQTT_PORT" > "$WORK/broker.log" 2>&1 & PIDS+=($!)
sleep 1
mosquitto_sub -p "$MQTT_PORT" -v -t 'cmnd/#' -t 'stat/#' -t 'ecosync/#' > "$WORK/wire.log" 2>&1 & PIDS+=($!)
php "$ROOT/tests/rehearsal/tasmota-plug.php" --id="$ID" --device="$DEVICE" --watts="$WATTS" --port="$MQTT_PORT" --every=5 > "$WORK/plug.log" 2>&1 & PIDS+=($!)

write_env simulation
"${PHPX[@]}" -S "127.0.0.1:$APP_PORT" -t "$ROOT/public" > "$WORK/app.log" 2>&1 & PIDS+=($!)
sleep 1

J="$WORK/cookies"
csrf() { curl -s -c "$J" -b "$J" "$B/api/auth/me.php" | php -r 'echo json_decode(stream_get_contents(STDIN), true)["data"]["csrf_token"];'; }
post() { curl -s -c "$J" -b "$J" -H "X-CSRF-Token: $(csrf)" -H 'Content-Type: application/json' -d "$2" "$B/$1"; }
post api/auth/login.php '{"email":"superadmin@ecosync.local","password":"EcoSync@2026"}' > /dev/null
state() { sql "SELECT state FROM devices WHERE id = $ID"; }

# ---- Part 1: a rule switches the plug off (simulation) ----
say "Part 1: simulation. $DEVICE is $(state); the plug says: $(tail -n 1 "$WORK/plug.log")"
post api/simulation/control.php '{"action":"reset"}' > /dev/null
for step in 1 2 3 4 5 6; do
  post api/simulation/control.php '{"action":"step"}' > /dev/null
  [ "$(state)" = OFF ] && break
done
WHY=$(sql "SELECT CONCAT('at simulated ', DATE_FORMAT(l.sim_time, '%H:%i'), ' by ', l.source, ' ', COALESCE(r.name, '')) FROM device_state_log l LEFT JOIN rules r ON r.id = l.rule_id WHERE l.device_id = $ID ORDER BY l.id DESC LIMIT 1")
say "$DEVICE is $(state), changed $WHY"
sleep 2
grep -q 'POWER OFF' "$WORK/plug.log" || fail "the plug never got OFF (plug log: $(cat "$WORK/plug.log"))"
say "The plug got: $(grep 'POWER' "$WORK/plug.log" | tail -n 1 | cut -d' ' -f2-)"
say "PASS AC 1: the empty-room rule switched the plug off over MQTT"

# ---- Part 2: the plug's own power reaches the dashboard (live mode) ----
write_env live
"${PHPX[@]}" "$ROOT/bin/live-tick.php" > "$WORK/tick.log" 2>&1 # what cron runs every minute on a live server: the clock is now real time
"${PHPX[@]}" "$ROOT/bin/mqtt-bridge.php" > "$WORK/bridge.log" 2>&1 & PIDS+=($!)
sleep 1
say "Part 2: live mode. Switching $DEVICE on by hand, as on the dashboard"
post "api/devices/toggle.php?id=$ID" '{"state":"ON"}' > /dev/null
sleep 8 # the plug reports at once on a change, then every 5 s
grep -q 'POWER ON' "$WORK/plug.log" || fail "the plug never got ON"
DASH=$(curl -s -b "$J" "$B/api/dashboard.php" | php -r '
  $d = json_decode(stream_get_contents(STDIN), true)["data"];
  foreach ($d["zones"] as $z) foreach ($z["devices"] as $v) if ($v["name"] === $argv[1])
    echo json_encode(["state" => $v["state"], "source" => $v["source"], "energy_basis" => $v["energy_basis"] ?? null]);' "$DEVICE")
say "Dashboard: $DEVICE $DASH"
DAY=$(grep -o 'clock [0-9-]*' "$WORK/tick.log" | cut -d' ' -f2) # the live day, from the tick
LAST=$(sql "SELECT CONCAT(watts, ' W at ', DATE_FORMAT(sim_time, '%H:%i')) FROM energy_readings WHERE device_id = $ID AND DATE(sim_time) = '$DAY' ORDER BY sim_time DESC LIMIT 1")
say "Latest reading stored from the plug, live day $DAY: ${LAST:-none}"
[ -n "$LAST" ] || fail "no reading from the plug was stored for $DAY (bridge log: $(tail -n 3 "$WORK/bridge.log"))"
echo "$DASH" | grep -q '"source":"SENSOR"' || fail "the dashboard does not mark $DEVICE as Sensor (bridge log: $(tail -n 3 "$WORK/bridge.log"))"
say "PASS AC 2: the dashboard shows $DEVICE as Sensor, from the plug's own power readings"

say "What went over the wire:"
sed 's/^/    /' "$WORK/wire.log" | head -n 12
say "PASS"
