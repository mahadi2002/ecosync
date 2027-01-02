# The lamp on the show table

A real lamp that EcoSync switches, for the project show on 18 January 2027. It answers "is this only a simulation?".
Everything runs on 5 V from USB. **Nothing on the table is connected to 220 V.**

If it does not work by **12 January**, we leave it out and say openly that the devices are simulated.

**State on 1 January 2027:** not built yet. EcoSync's side was rehearsed with a stand-in for the plug
([real-devices.md](../real-devices.md)), and the part that sends the command was tried on Windows. The steps for the board
come from the Tasmota documentation and have not been tried on hardware.

## How it works

EcoSync on the laptop → MQTT broker on the laptop → Wi-Fi → ESP8266 board → relay → lamp

**The lamp follows the copy of EcoSync on the laptop, not the live website.** The website's server cannot reach a broker
on our table. Say so if a judge asks.

## What to buy

| Part | Look for | Price seen on 1 January 2027 |
|---|---|---|
| ESP8266 board (NodeMCU) | "CP2102" in the name | BDT 332 to 535 |
| Relay module, 1 channel, 5 V | a yellow jumper marked H and L ("high/low level trigger") | BDT 80 to 170 |
| Jumper wires, female to female | 3 needed, buy 10 | ask the shop |
| USB LED lamp, 5 V | plugs straight into a USB port, no battery inside | ask the shop |
| USB extension cable | the cheapest one: it gets cut | ask the shop |
| Micro-USB **data** cable | some cables only charge and will not work | ask the shop |

Also needed: a phone charger with a free USB port for the lamp, a small screwdriver and tape. Buy a second board and a
second relay module if the budget allows: they are the parts most likely to fail on the day.

## Wiring (everything unplugged)

| Relay module | Goes to |
|---|---|
| DC+ (or VCC) | VIN on the board (VU on some boards) |
| DC- (or GND) | GND on the board |
| IN | D1 on the board |

1. Put the jumper of the relay module on **H**.
2. Open the outer cover of the extension cable in the middle and cut **only the red wire**. It is the 5 V one.
3. Put one end of the red wire in **COM** and the other in **NO**, and tighten the screws. Tape the opening.
4. Plug the lamp into the extension cable, and the cable into the phone charger. The board gets its own USB cable.

## Setting up the board (once)

1. Connect the board to the laptop. Open <https://tasmota.github.io/install/> in Chrome or Edge, choose **Tasmota**,
   and install it with **Erase** ticked. If no port appears, try another cable first, then the driver for the chip named
   on the board (CP2102 or CH340).
2. Turn on the laptop's **Mobile hotspot** and set its band to **2.4 GHz**. The ESP8266 cannot see 5 GHz.
3. Give the board the hotspot's name and password when the installer asks.
4. Open the board's web page (**Visit device**), then **Tools** and **Console**. Enter one line at a time and wait
   for each restart:

   ```
   Module 18
   ```

   ```
   GPIO5 224
   ```

   ```
   PowerOnState 0
   ```

   GPIO5 is the pin marked D1, and 224 means "Relay 1".
5. Enter `Power ON`. The relay clicks and the lamp lights. **Do not go on before this works.**

## Connecting it to EcoSync (on the laptop)

1. Install Mosquitto for Windows from <https://mosquitto.org/download/> and add its folder to PATH: EcoSync runs its
   `mosquitto_pub`.
2. Save this as `show.conf`. Use it only on our own hotspot, because it asks for no password:

   ```
   listener 1883
   allow_anonymous true
   ```

3. Start it with `mosquitto -c show.conf -v` and allow it in the Windows firewall when asked.
4. Choose the device that the lamp stands for and mark it in the laptop's database. It must not be a safety-critical
   one: EcoSync never switches those off.

   ```
   SELECT id, name, safety_critical FROM devices WHERE category = 'LIGHTING';
   UPDATE devices SET driver = 'mqtt' WHERE id = <id>;
   ```

5. In the board's Console, with the same `<id>`. The laptop's address on its own hotspot is normally 192.168.137.1;
   `ipconfig` shows it.

   ```
   Topic ecosync-<id>
   ```

   ```
   MqttHost 192.168.137.1
   ```

6. Switch the device on the dashboard. The lamp follows, and Mosquitto's window shows `cmnd/ecosync-<id>/POWER`.

## Before the show

- [ ] 20 switches in a row from the dashboard, and the lamp followed each one.
- [ ] A rule switched the lamp off by itself (step the clock of the UIU weekday until the lights rule acts).
- [ ] Everything unplugged and started again from nothing in under 5 minutes.
- [ ] The hotspot works without the university's Wi-Fi, for example with a phone connected by USB.
- [ ] A 30-second video of it working is on the laptop, in case it fails on the day.

## If it does not work

| What you see | Try |
|---|---|
| `Power ON` works but the dashboard does not | Is Mosquitto running? Is the Topic the right id? Is the firewall open? |
| The relay clicks but the lamp stays dark | The red wire is in COM and NO, not NC. Try the lamp straight in the charger. |
| The lamp is on when it should be off | The jumper is on H, and the wire is in NO. |
| No click at all | DC+ is on VIN or VU, not on 3V3. |
| The board is not on the hotspot | Set the band to 2.4 GHz and restart the board. |
| EcoSync says the device did not answer | The broker is not running, or `mosquitto_pub` is not on PATH. |
