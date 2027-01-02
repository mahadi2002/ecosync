# Real devices over MQTT (SCRUM-93)

A proof of concept: the same rules that switch simulated devices can switch a real smart plug. It is free (no hardware needed to try it) and small on purpose.

## Architecture

```
RuleEngine / DeviceToggleService
        |  changeState()                      (the only place a device state is written)
        v
DeviceStateRepository --commit--> StateChangeListener  = DriverDispatcher
                                        |  devices.driver ?
                                        v
                                  DriverResolver
                     NULL -> SimulatedDriver (does nothing; the database is the truth)
                  'mqtt' -> MqttDriver --> Publisher --> MosquittoPublisher --> mosquitto_pub
```

- **Adapter:** `App\Devices\DeviceDriver::apply(int $deviceId, string $state)`.
- **Hook:** `DeviceStateRepository::changeState()` tells an optional listener after a successful commit. Every change (rule decisions and manual toggles) goes through it, so there is one call site. The repository runs no process; `DriverDispatcher` does the lookup and the call. The savings replay does not get the listener, so a report never switches a real plug.
- **Publisher:** `MosquittoPublisher` runs `mosquitto_pub` with an argument array (no shell). Host must match `^[A-Za-z0-9.-]{1,253}$`, port 1-65535, payload `ON` or `OFF`, topic `cmnd/ecosync-<int>/POWER`. It waits at most 1 second and returns false on a non-zero exit or a missing binary. Tests use a `FakePublisher`.
- **Database:** migration `005_device_driver.sql` adds `devices.driver` (`NULL` = simulated, `'mqtt'`) and the alert type `DEVICE_UNREACHABLE`. The seed leaves every driver `NULL`.

## Topic map

| Device state | Topic | Payload |
|---|---|---|
| ON | `cmnd/ecosync-<deviceId>/POWER` | `ON` |
| THROTTLED | same | `ON` (a plug has no partial power) |
| OFF | same | `OFF` |
| PAUSED | same | `OFF` |

`<deviceId>` is `devices.id`.

## Try it with a local Mosquitto broker

```
sudo apt-get install -y mosquitto mosquitto-clients     # or: brew install mosquitto
mosquitto -p 1883                                       # terminal 1 (a default install may already run it)
mosquitto_sub -t 'cmnd/#' -v                            # terminal 2: shows what EcoSync sends
```

Put `MQTT_HOST=127.0.0.1` and `MQTT_PORT=1883` in `.env` (these are the defaults). Mark one device:

```
UPDATE devices SET driver = 'mqtt' WHERE name = 'Lights-301';
```

Toggle it on the dashboard or let a rule switch it. Terminal 2 prints lines like `cmnd/ecosync-2/POWER OFF`.

## A Tasmota or Shelly plug

A plug running Tasmota listens on `cmnd/<its MQTT topic>/POWER` and understands `ON` and `OFF` ([Tasmota MQTT docs](https://tasmota.github.io/docs/MQTT/)). Set the plug's Topic to `ecosync-<deviceId>` (for example `ecosync-2`) and point its MQTT settings at your broker. Nothing else to configure. A Shelly plug that supports its MQTT/Tasmota-compatible mode can be set up the same way; otherwise a small bridge that translates the topic is needed (not part of this PoC).

## Sending readings from a sensor (CR-001)

Switching (above) is one direction. In the other, a meter, a smart plug's power monitor or a room sensor tells EcoSync what is happening:

1. The owner of the place creates a key for one of their devices or rooms on the Rooms page (**Connect a sensor**). It is shown once. A key belongs to that one device or room by its id, so it can never write to another place, even when both have a device of the same name. An account can have 100 working keys and make 30 an hour. The owner also sees and revokes the keys of rooms that are set aside. Keys stop working while the owner's account is not active, and `bin/assign-space-owner.php --replace` revokes them all.
2. The sensor posts to `api/readings.php` with `Authorization: Bearer <key>`, for example every minute:
   `{"device": "AC-301", "watts": 1480}` or `{"zone": "Room 301", "occupied": true}`. The name must be the device's or room's name now, so that a key put into the wrong sensor is noticed. After a rename, change it in the sensor too: the Rooms page says so when the renamed one has a key. A room sensor may repeat itself: only a change is logged.
3. In live mode (`APP_MODE=live`), the device or zone stops following the scenario while its sensor keeps reporting, and the dashboard tags it **Sensor**. After ten minutes of silence a warning is raised, a device is shown as silent (**Sensor silent**) and no energy is counted for it until it reports again, and a room goes back to the simulated day. Revoking a device's last key makes it a device without a meter again.

**In simulation mode** (`APP_MODE=simulation`, the public site today) every place but the UIU building follows the real time ([CR-007](changes/CR-007-two-clocks.md)). A meter there works as in live mode: its readings go into the totals, the rules and the reports. The UIU building plays a simulated day, so what a real meter there sends is counted on the real clock, in a table of its own (`meter_readings`, migration 037). The dashboard shows it on the device as **Measured today, real time**, and the key list on the Rooms page shows the same kWh. Each reading counts until the next one, for at most ten minutes. This energy is never added to the simulated totals and does not reach the rules or the reports, and starting the simulated day again does not remove it. In live mode both clocks are the same, so the reading also goes into the totals and the reports.

The full contract (fields, limits, error codes) is in [api.md, "Readings API"](api.md#readings-api).

### Or over MQTT (SCRUM-100)

Many smart plugs speak MQTT already. `bin/mqtt-bridge.php` subscribes to the broker and stores what sensors publish, with the same value checks as the API:

| Topic | Payload |
|---|---|
| `ecosync/place-<id>/<device name>/watts` | a number (`1480`), or a Tasmota SENSOR message (`{"ENERGY":{"Power":1480}}`) |
| `ecosync/place-<id>/<room name>/occupied` | `1`/`0`, `true`/`false` or `ON`/`OFF` |

`place-<id>` is the place's number, because two places can each have an "AC". The Rooms page shows the whole topic with each new key, and so do `php bin/sensor-key.php create device "AC" --place=7` and `list`. The older topics without a place (`ecosync/<device name>/watts`) still work and always mean the UIU building. A name used twice inside one place is refused, never guessed, and a name with `/`, `+` or `#` cannot be a topic: no topic is shown for these, with the reason, and the device uses the API or gets its own name. Readings for a place whose owner is not active are refused.

Anything else is logged and dropped. On the live server the broker gives each sensor its own login on port 8883 (TLS), and the ACL in `deploy/mosquitto/ecosync.acl` lets it publish only to its own topic, so a plug cannot report for another. A plug that is switched too needs one more line, `topic read cmnd/ecosync-<device id>/#`, or it never hears a command; the examples in the file show it.

The bridge keeps running when the database goes away: readings wait in memory with the time they arrived (up to 20,000, one per device and minute), it tries again after 1, 2, 5, 10 and then every 30 seconds, and stores them when the database is back. Readings still waiting when the bridge itself is stopped are lost, and the log says how many.

For a Tasmota plug, set its MQTT host to the server, its login, and a rule that publishes `ENERGY.Power` to `ecosync/place-<id>/<device>/watts` (or point its telemetry topic there). Try it locally:

```
mosquitto -p 1883 &
php bin/mqtt-bridge.php &
mosquitto_pub -t ecosync/place-1/AC-301/watts -m 1480
```

### A solar inverter (SCRUM-124)

A place's solar inverter can report what its panels give, which replaces the estimate from the panel size and the sunlight. It uses the sensor key of any device or room in that place (made under **Connect a sensor** as above) and posts to `api/solar-readings.php`, for example every minute:

```
curl -X POST https://<server>/api/solar-readings.php \
  -H "Authorization: Bearer esk_..." -H "Content-Type: application/json" \
  -d '{"site": "UIU campus", "watts": 1850}'
```

- `site` must be the name of the place the key's device or room belongs to, else 401.
- `watts`: from 0 to 3 x the place's solar size (5 MW when no size is set), never above 10 MW (the database's limit), else 400. `at` is optional, as for `api/readings.php` (ISO 8601 with an offset, at most 1 minute ahead and 1 hour old).
- No session and no CSRF; `X-Sensor-Key` works where a server strips `Authorization`. The same limits as `api/readings.php`: 2 KB body (413), 60 requests a minute per key (429), wrong or revoked key (401).
- A reading from the last 10 minutes makes the dashboard's Solar panel **measured**. In the reports, each reading counts until the next one, for at most 10 minutes, split at the hour; the minutes of an hour no reading covers are estimated from the panel size and the sunlight.
- **Not for the UIU building in simulation mode.** A reading is stored at its `at` (or the time it arrived) on the real clock, the same as `api/readings.php`. The reports' load and sunlight follow the clock of the place: the real one everywhere in live mode (`APP_MODE=live`), and in simulation mode in every place but the UIU building. There the readings land on the real date and do not line up with the simulated day.

## Safety notes

- **The database is the truth.** The state is saved first; the driver only mirrors it afterwards.
- **A driver failure never rolls back** the change. EcoSync raises one `DEVICE_UNREACHABLE` alert (WARNING) per device per day, and the real plug may not match the dashboard until it is back.
- **Fails safe for critical loads:** the MQTT driver never sends `OFF` (or `PAUSED`) for a `safety_critical` device, even if the database says OFF (for example the owner of the place switched it by hand). The plug stays on.
- **The current state is sent.** After a change the dispatcher re-reads the device's state from the database and sends that, so two changes close together cannot leave the plug on the older one.
- **A dead broker costs one second, not one per device.** After the first failed publish in a request, later devices are not tried; each still gets its `DEVICE_UNREACHABLE` alert.
- **A safety-critical device asked to go OFF raises an alert and the plug stays on.** The alert (type `DEVICE_UNREACHABLE`, once per device per day) says "<device> was left ON at the plug: EcoSync never cuts power to a safety-critical device over MQTT. Switch it off at the device."
- Errors that are not a driver failure (a database error, a missing migration) are written to the PHP error log, not reported as "did not answer".
- Nothing connects to a broker unless a device has `driver = 'mqtt'`.

## Rehearsal without a plug (SCRUM-114)

`tests/rehearsal/plug-rehearsal.sh` runs the whole loop on one machine. `tests/rehearsal/tasmota-plug.php` stands in for
the plug and speaks the same MQTT as a Tasmota plug set up as below:
- it obeys `cmnd/ecosync-<id>/POWER`;
- it answers on `stat/ecosync-<id>/POWER`;
- it reports `{"ENERGY":{"Power":W}}` on `ecosync/<device>/watts` (0 W while off).

```
DB_USER=ecotest DB_PASS=ecotest bash tests/rehearsal/plug-rehearsal.sh
```

It builds a throwaway database (`ecosync_plug`) and starts its own broker on port 18830. It does not touch `.env`.

1. **Simulation (SCRUM-114 AC 1).** Lights-301 gets `driver = 'mqtt'`. The script steps the clock until the "Lights
   off in empty zones" rule switches it off, then checks that the plug got `OFF`.
2. **Live mode (AC 2).** It runs one live tick (the clock moves to real time) and starts `bin/mqtt-bridge.php`. It
   switches Lights-301 on by hand, then checks that the plug got `ON`, that its watts were stored for the live day,
   and that the dashboard marks Lights-301 `"source":"SENSOR"` with `"energy_basis":"measured"`.

Run on 20 December 2026 (three runs in a row, all passed):

```
Lights-301 is OFF, changed at simulated 00:30 by RULE Lights off in empty zones
The plug got: POWER OFF
PASS AC 1: the empty-room rule switched the plug off over MQTT
Part 2: live mode. Switching Lights-301 on by hand, as on the dashboard
Dashboard: Lights-301 {"state":"ON","source":"SENSOR","energy_basis":"measured"}
Latest reading stored from the plug, live day 2026-12-20: 240.00 W at 09:34
What went over the wire:
    cmnd/ecosync-2/POWER OFF
    stat/ecosync-2/POWER OFF
    ecosync/Lights-301/watts {"ENERGY":{"Power":0}}
    cmnd/ecosync-2/POWER ON
    stat/ecosync-2/POWER ON
    ecosync/Lights-301/watts {"ENERGY":{"Power":240}}
```

This proves EcoSync's side of the loop. It does not prove a particular plug model: that needs a real plug.

## Checklist for a real plug (after the course)

SCRUM-114 closed on 20 December 2026 without a plug (no budget). The rehearsal above is its evidence. This checklist is
for whoever buys one later.

Choose a plug that runs Tasmota, either pre-flashed or flashable, with a power monitor, so it can report watts as
well as switch. A plug without a power monitor can still be switched, but it can't meet AC 2.

1. Put the plug and the demo laptop on the same Wi-Fi, and run the broker on the laptop (`mosquitto -p 1883`).
2. In the plug's web page (Tasmota **Console**), give the commands one at a time. `2` is the device's
   `devices.id` and `192.168.x.y` is the laptop's address:

   ```
   Topic ecosync-2
   ```

   ```
   MqttHost 192.168.x.y
   ```

   ```
   MqttPort 1883
   ```

3. Have the plug send its power where the bridge listens. **Check this on the plug: these rule commands are from the
   Tasmota rules documentation and were not tried on hardware.**

   ```
   Rule1 ON Energy#Power DO Publish ecosync/place-1/Lights-301/watts %value% ENDON
   ```

   ```
   Rule1 1
   ```

   ```
   TelePeriod 10
   ```

4. Mark the device: `UPDATE devices SET driver = 'mqtt' WHERE name = 'Lights-301';`.
5. Watch the traffic with `mosquitto_sub -v -t 'cmnd/#' -t 'stat/#' -t 'ecosync/#'`. Then:
   - switch Lights-301 on the dashboard, and the plug should click and answer on `stat/ecosync-2/POWER`;
   - start `php bin/mqtt-bridge.php` with `APP_MODE=live`, and the dashboard should show Lights-301 with the
     **Sensor** tag;
   - for AC 1 in simulation mode, Step the clock to 00:30 on the UIU weekday, and the lights rule should switch the
     plug off.
6. Record a 30-second clip of the plug switching, for the demo and the report.

## Not done

- A real plug: everything above was rehearsed with the stand-in, not with hardware (SCRUM-114).
- Broker login and TLS. `mosquitto_pub` runs without credentials on a plain port. **A real deployment must enable broker authentication and TLS** (and keep the broker off the open internet) before any device is trusted with it.
- Retained messages, a command queue or retry when the broker is down (one attempt, then an alert).
