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

1. The Super Admin creates a key for the device or zone on the Zones page (**Sensor keys**). It is shown once.
2. The sensor posts to `api/readings.php` with `Authorization: Bearer <key>`, for example every minute:
   `{"device": "AC-301", "watts": 1480}` or `{"zone": "Room 301", "occupied": true}`.
3. In live mode (`APP_MODE=live`), the device or zone stops following the scenario while its sensor keeps reporting, and the dashboard tags it **Sensor**. Ten minutes of silence raise a warning and hand it back to the simulated day.

The full contract (fields, limits, error codes) is in the README, "Readings API".

### Or over MQTT (SCRUM-100)

Many smart plugs speak MQTT already. `bin/mqtt-bridge.php` subscribes to the broker and stores what sensors publish, with the same value checks as the API:

| Topic | Payload |
|---|---|
| `ecosync/<device name>/watts` | a number (`1480`), or a Tasmota SENSOR message (`{"ENERGY":{"Power":1480}}`) |
| `ecosync/<zone name>/occupied` | `1`/`0`, `true`/`false` or `ON`/`OFF` |

Anything else is logged and dropped. On the live server the broker gives each sensor its own login on port 8883 (TLS), and the ACL in `deploy/mosquitto/ecosync.acl` lets it publish only to its own topic, so a plug cannot report for another. For a Tasmota plug, set its MQTT host to the server, its login, and a rule that publishes `ENERGY.Power` to `ecosync/<device>/watts` (or point its telemetry topic there). Try it locally:

```
mosquitto -p 1883 &
php bin/mqtt-bridge.php &
mosquitto_pub -t ecosync/AC-301/watts -m 1480
```

## Safety notes

- **The database is the truth.** The state is saved first; the driver only mirrors it afterwards.
- **A driver failure never rolls back** the change. EcoSync raises one `DEVICE_UNREACHABLE` alert (WARNING) per device per day, and the real plug may not match the dashboard until it is back.
- **Fails safe for critical loads:** the MQTT driver never sends `OFF` (or `PAUSED`) for a `safety_critical` device, even if the database says OFF (for example a Super Admin switched it by hand). The plug stays on.
- **The current state is sent.** After a change the dispatcher re-reads the device's state from the database and sends that, so two changes close together cannot leave the plug on the older one.
- **A dead broker costs one second, not one per device.** After the first failed publish in a request, later devices are not tried; each still gets its `DEVICE_UNREACHABLE` alert.
- **A safety-critical device asked to go OFF raises an alert and the plug stays on.** The alert (type `DEVICE_UNREACHABLE`, once per device per day) says "<device> was left ON at the plug: EcoSync never cuts power to a safety-critical device over MQTT. Switch it off at the device."
- Errors that are not a driver failure (a database error, a missing migration) are written to the PHP error log, not reported as "did not answer".
- Nothing connects to a broker unless a device has `driver = 'mqtt'`.

## Not done

- Reading power or state back from the plug (the energy numbers stay simulated).
- Broker login and TLS. `mosquitto_pub` runs without credentials on a plain port. **A real deployment must enable broker authentication and TLS** (and keep the broker off the open internet) before any device is trusted with it.
- Retained messages, a command queue or retry when the broker is down (one attempt, then an alert).
