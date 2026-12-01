# Hardware

| Folder | What it is | Status |
| :--- | :--- | :--- |
| `esp32/esp32.ino` | Main sensor + relay node (ESP32 DevKit) | **Active** |
| `esp32-cam/CameraWebServer_Fixed/` | ESP32-CAM live camera feed (see its own README) | **Active** |
| `_archive/blynk_test/` | Early Blynk test sketch | Not used |

## `esp32.ino` wiring (ESP32 DevKit)

| Part | ESP32 pin | Notes |
| :--- | :--- | :--- |
| SHT31 `VIN` | `3V3` | Use 3.3V, not 5V |
| SHT31 `GND` | `GND` | |
| SHT31 `SDA` | `D21` (GPIO 21) | |
| SHT31 `SCL` | `D22` (GPIO 22) | Leave `TX0`/`RX0` empty between SCL and SDA |
| Relay `IN1` – Misting | GPIO 5 | Active HIGH |
| Relay `IN2` – Separate fan | GPIO 23 | Active LOW |
| Relay `IN3` – Peltier cooler + fan | GPIO 18 | Active LOW |
| Heat light relay | GPIO 19 | Active HIGH |

**Libraries:** Adafruit SHT31, Adafruit Unified Sensor, ArduinoJson, WiFiManager (tzapu).
**Board:** ESP32 Dev Module, Partition Scheme *Huge APP*.

## Server URL

`BASE_URL` near the top of `esp32.ino` must match the current Cloudflare tunnel URL
(shown by `scripts/start-cloudflare.bat`). Free quick tunnels get a new URL on every
restart, so update `BASE_URL` and re-upload whenever the tunnel restarts.
