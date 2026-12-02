/*
 * =============================================================================
 * KABUTECH — SENSOR / MISTING FIRMWARE  (NO CAMERA — ESP32 DEVKIT ONLY)
 * =============================================================================
 * Hardware : Plain ESP32 Dev Module + SHT31 (I2C) + relays on GPIO 5, 23, 18, 19.
 * Sensor   : SHT31  →  SDA=GPIO21 (D21), SCL=GPIO22 (D22), VCC=3.3V, GND=GND
 * Relay    : GPIO 5 → IN1 pin. HIGH = misting ON.
 * Heat lamp: GPIO 19 → relay IN pin. HIGH = light ON (warms grow area
 *            when temperature falls below the ideal minimum).
 *
 * Mushroom profiles (temp/hum targets) come from the server via
 *   GET /api/misting/status   →  JSON field "targets"
 * Supporting species: oyster_white, oyster_brown
 *
 * Libraries (install via Arduino Library Manager):
 *   Adafruit SHT31, Adafruit Unified Sensor, Wire,
 *   ArduinoJson, WiFiManager (tzapu), ArduinoOTA (built-in)
 *
 * OTA password: kabutech
 *   Tools → Port → "kabutech-esp32 at <IP>"  (same LAN as the PC)
 * =============================================================================
 */

#ifndef ENABLE_OTA
#define ENABLE_OTA 1 // 1 = wireless uploads on; 0 = disable ArduinoOTA
#endif

#include <WiFi.h>
#include "soc/soc.h"
#include "soc/rtc_cntl_reg.h"
#if ENABLE_OTA
#include "freertos/FreeRTOS.h"
#include "freertos/task.h"
#include <ArduinoOTA.h>
#endif
#include <Adafruit_SHT31.h>
#include <ArduinoJson.h>
#include <HTTPClient.h>
#include <WiFiClientSecure.h>
#include <WiFiManager.h>
#include <Wire.h>

// ---------------------------------------------------------------------------
// CONFIGURATION
// ---------------------------------------------------------------------------
// Enter your Wi-Fi name & password below for direct connection.
// If left empty (""), it will use the WiFiManager portal "KABUTECH-ESP32-SETUP".
const char *WIFI_SSID     = "Deans_Office_5G_EXT";
const char *WIFI_PASSWORD = "D3@ns0ffice.5G@2026";

static char BASE_URL[128] =
    "https://kabutech-one.vercel.app";
static const char *FALLBACK_LAN_URLS[] = {
    "https://kabutech-one.vercel.app",
    "http://192.168.0.142:8000",
    "http://192.168.0.141:8000",
    "http://10.198.153.23:8000",
    "http://192.168.100.8:8000",
};

const char *POST_SENSOR_URL = "/api/sensor-data";
const char *LATEST_SENSOR_URL = "/api/sensor-data/latest";
const char *MISTING_STATUS_URL = "/api/misting/status";
const char *PING_URL = "/api/ping";

// Relay pin (HIGH = misting ON, LOW = misting OFF)
#define RELAY_PIN 5
#define RELAY_ON  HIGH
#define RELAY_OFF LOW

// Fan relay pin (Active-LOW: LOW = fan ON, HIGH = fan OFF) — connect 5V relay IN2 to GPIO 23
#define FAN_RELAY_PIN 23
#define FAN_RELAY_ON  LOW
#define FAN_RELAY_OFF HIGH

// Dedicated Peltier cooler + heatsink fan relay pin (Active-LOW: LOW = cooler ON, HIGH = cooler OFF) — connect relay IN3 to GPIO 18
#define PELTIER_RELAY_PIN 18
#define PELTIER_RELAY_ON  LOW
#define PELTIER_RELAY_OFF HIGH

// Heat light relay pin (HIGH = light ON) — incandescent / ceramic heat bulb
#define HEAT_LIGHT_PIN 19

// Hysteresis: light turns ON below temp_min, OFF once temp >= temp_min + this
const float HEAT_LIGHT_HYSTERESIS_C = 1.0f;

// Send sensor reading every 5 seconds, and poll manual relay commands every 3 seconds (fits Vercel Free Hobby limits 24/7)
const uint32_t UPDATE_INTERVAL_MS = 5000;
const uint32_t CONTROL_POLL_INTERVAL_MS = 3000;
static uint32_t lastControlPollTick = 0;

// BOOT button – hold ~3 s on power-up to erase saved Wi-Fi
#ifndef WIFI_CLEAR_PIN
#define WIFI_CLEAR_PIN 0
#endif

// ---------------------------------------------------------------------------
// MUSHROOM PROFILE DEFAULTS (per-species fallbacks if server unreachable)
// These mirror MushroomSpeciesCatalog.php on the Laravel side.
// ---------------------------------------------------------------------------
struct MushroomProfile {
  const char *key;
  const char *label;
  // Fruiting targets
  float temp_min, temp_max;
  float hum_min, hum_max;
  // Incubation targets
  float inc_temp_min, inc_temp_max;
  float inc_hum_min, inc_hum_max;
  // Auto-misting timing (ms)
  uint32_t fruiting_burst_ms;
  uint32_t fruiting_cooldown_ms;
  uint32_t incubation_burst_ms;
  uint32_t incubation_cooldown_ms;
};

static const MushroomProfile PROFILES[] = {
    // key               label                       f_t_min f_t_max f_h_min
    // f_h_max  i_t_min i_t_max i_h_min i_h_max  f_burst   f_cool    i_burst
    // i_cool
    {"oyster_white", "White Oyster Mushroom", 15.0f, 24.0f, 80.0f, 95.0f,
     24.0f, 27.0f, 60.0f, 75.0f, 5000UL, 45000UL, 4000UL, 45000UL},
    {"oyster_brown", "Brown Oyster Mushroom", 22.0f, 30.0f, 85.0f, 95.0f,
     25.0f, 30.0f, 65.0f, 80.0f, 5000UL, 40000UL, 4000UL, 40000UL},
};
static const size_t PROFILE_COUNT = sizeof(PROFILES) / sizeof(PROFILES[0]);

// Active profile index (default: oyster)
static size_t activeProfileIdx = 0;

// Server-supplied targets override local profile values when valid
static float serverTempMin = 0.0f;
static float serverTempMax = 0.0f;
static float serverHumMin = 0.0f;
static float serverHumMax = 95.0f;
static bool serverTargetsValid = false;

// ---------------------------------------------------------------------------
// MISTING STATE (IN1 / GPIO 5)
// ---------------------------------------------------------------------------
bool mistingStatus = false;
bool mistingAutoMode = true;         // true=auto (sensor-driven), false=manual (never auto-turn off!)
bool mistingServerDesiredOn = false; // manual command from dashboard
bool autoIncubation = false;         // false=fruiting, true=incubation

// ---------------------------------------------------------------------------
// SEPARATE FAN STATE (IN2 / GPIO 23)
// ---------------------------------------------------------------------------
bool fanStatus = false;
bool fanAutoMode = true;         // true=auto (ESP32 FAE & dehumidify), false=manual
bool fanServerDesiredOn = false; // manual command from dashboard

// FAE (Fresh Air Exchange) — auto interval cycling
// During fruiting, run fan for FAE_BURST_MS every FAE_INTERVAL_MS
const uint32_t FAE_BURST_MS = 2UL * 60UL * 1000UL;     // 2 minutes on
const uint32_t FAE_INTERVAL_MS = 15UL * 60UL * 1000UL; // every 15 minutes
static uint32_t fanLastCycleStartMs = 0;
static uint32_t fanBurstUntilMs = 0;

// ---------------------------------------------------------------------------
// PELTIER COOLER STATE (IN3 / GPIO 18)
// ---------------------------------------------------------------------------
bool coolerStatus = false;
bool coolerAutoMode = true;         // true=auto (ON > tempMax, OFF <= target), false=manual
bool coolerServerDesiredOn = false; // manual command from dashboard

// ---------------------------------------------------------------------------
// HEAT LIGHT STATE
// ---------------------------------------------------------------------------
bool heatLightStatus = false;

const char *mistingSource = "auto";
const char *mistingReason = "";

static uint32_t mistUntilMs = 0;
static uint32_t lastMistEndMs = 0;
static uint32_t mistStartMs = 0;
static uint64_t mistingTotalMs = 0;
static uint32_t mistingLastBurstMs = 0;

// ---------------------------------------------------------------------------
// SENSOR & PERSISTENT NETWORK CLIENTS (kept off loopTask stack for mbedTLS)
// ---------------------------------------------------------------------------
Adafruit_SHT31 sht31 = Adafruit_SHT31();
static bool sht31Ready = false;
static bool sht31SwappedPins = false;
static WiFiClient sharedPlainClient;
static WiFiClientSecure sharedSecureClient;
static HTTPClient sharedHttp;
static StaticJsonDocument<384> postDoc;
static StaticJsonDocument<1024> statusDoc;

static bool tryInitSht31() {
  // 1. Check raw pin state before I2C init (detects solder short to GND)
  Wire.end();
  pinMode(21, INPUT_PULLUP);
  pinMode(22, INPUT_PULLUP);
  delay(10);
  int sdaLevel = digitalRead(21);
  int sclLevel = digitalRead(22);

  // 2. Standard wiring: SDA = GPIO 21 (D21), SCL = GPIO 22 (D22)
  Wire.setPins(21, 22);
  Wire.begin(21, 22, 50000); // 50 kHz clock is extra tolerant of solder joint resistance
  delay(40);
  if (sht31.begin(0x44) || sht31.begin(0x45)) {
    Wire.setClock(50000);
    sht31Ready = true;
    sht31SwappedPins = false;
    Serial.println("  ✓ SHT31 detected on SDA=D21, SCL=D22!");
    return true;
  }

  // 3. Auto-fallback if SDA and SCL jumper wires are swapped (SDA=D22, SCL=D21)
  Wire.end();
  Wire.setPins(22, 21);
  Wire.begin(22, 21, 50000);
  delay(40);
  if (sht31.begin(0x44) || sht31.begin(0x45)) {
    Wire.setClock(50000);
    sht31Ready = true;
    sht31SwappedPins = true;
    Serial.println("  ✓ SHT31 detected with swapped pins (SDA=D22, SCL=D21)!");
    return true;
  }

  // Restore default SDA=21, SCL=22 and print exact physical pin diagnosis
  Wire.end();
  Wire.setPins(21, 22);
  Wire.begin(21, 22, 50000);
  sht31Ready = false;
  Serial.printf("  ! SHT31 I2C no reply (D21/SDA=%s, D22/SCL=%s) — check Pin 3 (SCL) solder joint on SHT31!\n",
                sdaLevel ? "HIGH-OK" : "LOW-SHORTED",
                sclLevel ? "HIGH-OK" : "LOW-SHORTED");
  return false;
}

// ---------------------------------------------------------------------------
// TIMING
// ---------------------------------------------------------------------------
uint32_t lastTick = 0;

// ---------------------------------------------------------------------------
// OTA BACKGROUND TASK
// ---------------------------------------------------------------------------
#if ENABLE_OTA
static bool otaDaemonStarted = false;
static void otaDaemonTask(void * /*param*/) {
  for (;;) {
    ArduinoOTA.handle();
    vTaskDelay(pdMS_TO_TICKS(25));
  }
}
#endif

// ---------------------------------------------------------------------------
// HELPERS — URL / HTTP
// ---------------------------------------------------------------------------
static void normalizeBaseUrl() {
  char *s = BASE_URL;
  size_t len = strlen(s);
  // Strip leading spaces
  size_t lead = 0;
  while (lead < len && s[lead] == ' ')
    lead++;
  if (lead > 0) {
    memmove(s, s + lead, len - lead + 1);
    len = strlen(s);
  }
  // Fix ttp:// typo
  if (strncmp(s, "ttp://", 6) == 0) {
    memmove(s + 1, s, len + 1);
    s[0] = 'h';
  }
}

static String buildUrl(const char *path) {
  String url(BASE_URL);
  if (url.length() && url.endsWith("/") && path[0] == '/')
    url.remove(url.length() - 1);
  url += path;
  return url;
}

static void addTunnelHeaders(HTTPClient &http, bool jsonBody) {
  http.addHeader("User-Agent", "KabuTech-ESP32/2.0");
  http.addHeader("Accept", "application/json");
  if (jsonBody)
    http.addHeader("Content-Type", "application/json");
  if (strstr(BASE_URL, "ngrok") != nullptr)
    http.addHeader("ngrok-skip-browser-warning", "true");
}

static bool parseHttpOrigin(String &host, uint16_t &port, bool &https) {
  normalizeBaseUrl();
  String b = String(BASE_URL);
  b.trim();
  https = false;
  if (b.startsWith("https://")) {
    https = true;
  } else if (!b.startsWith("http://")) {
    return false;
  }
  String rest = b.substring(https ? 8 : 7);
  const int slash = rest.indexOf('/');
  if (slash >= 0)
    rest = rest.substring(0, slash);
  const int colon = rest.indexOf(':');
  if (colon >= 0) {
    host = rest.substring(0, colon);
    port = (uint16_t)rest.substring(colon + 1).toInt();
  } else {
    host = rest;
    port = https ? 443 : 80;
  }
  return host.length() > 0;
}

static void apiHttpBegin(HTTPClient &http, const char *uriPath) {
  http.end();
  http.setReuse(false);
  http.setFollowRedirects(HTTPC_STRICT_FOLLOW_REDIRECTS);
  http.setUserAgent("ESP32-KabuTech/2.0");
  String host;
  uint16_t port = 80;
  bool tls = false;
  if (!parseHttpOrigin(host, port, tls)) {
    http.begin(buildUrl(uriPath));
    return;
  }
  if (tls) {
    sharedSecureClient.stop();
    sharedSecureClient.setInsecure();
    sharedSecureClient.setHandshakeTimeout(15);
    http.begin(sharedSecureClient, buildUrl(uriPath));
    return;
  }
  sharedPlainClient.stop();
  http.begin(sharedPlainClient, buildUrl(uriPath));
}

// ---------------------------------------------------------------------------
// PROFILE LOOKUP
// ---------------------------------------------------------------------------
static size_t findProfileIdx(const char *key) {
  for (size_t i = 0; i < PROFILE_COUNT; i++) {
    if (strcmp(PROFILES[i].key, key) == 0)
      return i;
  }
  return 0; // default white oyster
}

static const MushroomProfile &activeProfile() {
  return PROFILES[activeProfileIdx];
}

// ---------------------------------------------------------------------------
// MISTING LOGIC
// ---------------------------------------------------------------------------
static void applyMistingToRelay(bool on) {
  const bool was = mistingStatus;
  const uint32_t nowMs = millis();
  if (on && !mistingStatus) {
    mistStartMs = nowMs;
  }
  if (!on && mistingStatus) {
    const uint32_t burst = (mistStartMs > 0) ? (nowMs - mistStartMs) : 0;
    mistingLastBurstMs = burst;
    mistingTotalMs += burst;
    mistStartMs = 0;
  }
  mistingStatus = on;
  digitalWrite(RELAY_PIN, on ? RELAY_ON : RELAY_OFF);
  Serial.println(on ? "  [RELAY] Misting ON" : "  [RELAY] Misting OFF");
  if (was != on) {
    // ── RELAY SETTLE DELAY ────────────────────────────────────────────
    // Relay coil switching causes a voltage spike on the 5V rail.
    // This delay lets the rail recover before any WiFi/I2C activity.
    // Increase to 400–500ms if ESP32 still resets after relay toggles.
    // ─────────────────────────────────────────────────────────────────
    delay(300);
    if (!on) {
      // Extra delay when STOPPING misting — solenoid valve coils
      // produce a larger back-EMF spike than small relay coils alone.
      delay(300);
    }
  }
}

static void handleAutoMisting(float temperature, float humidity,
                              uint32_t nowMs) {
  const MushroomProfile &p = activeProfile();

  float tempMax, tempMin, humMin, humMax;
  uint32_t burstMs, cooldownMs;

  if (autoIncubation) {
    tempMin = serverTargetsValid ? serverTempMin : p.inc_temp_min;
    tempMax = serverTargetsValid ? serverTempMax : p.inc_temp_max;
    humMin = serverTargetsValid ? serverHumMin : p.inc_hum_min;
    humMax = serverTargetsValid ? serverHumMax : p.inc_hum_max;
    burstMs = p.incubation_burst_ms;
    cooldownMs = p.incubation_cooldown_ms;
  } else {
    tempMin = serverTargetsValid ? serverTempMin : p.temp_min;
    tempMax = serverTargetsValid ? serverTempMax : p.temp_max;
    humMin = serverTargetsValid ? serverHumMin : p.hum_min;
    humMax = serverTargetsValid ? serverHumMax : p.hum_max;
    burstMs = p.fruiting_burst_ms;
    cooldownMs = p.fruiting_cooldown_ms;
  }

  // Turn off burst when timer expires, manual leftover clears, OR humidity reaches humMax
  if (mistingStatus && (mistUntilMs == 0 || nowMs >= mistUntilMs || humidity >= humMax)) {
    applyMistingToRelay(false);
    mistUntilMs = 0;
    lastMistEndMs = nowMs;
    if (humidity >= humMax) {
      Serial.printf("  [AUTO] Misting stopped early — humidity %.1f%% reached max %.1f%%\n",
                    humidity, humMax);
    }
    return;
  }
  if (mistingStatus)
    return; // still bursting

  // Enforce full profile cooldown between bursts so mist settles & sensor updates
  if (lastMistEndMs > 0 && (nowMs - lastMistEndMs) < cooldownMs)
    return;

  // Hard humidity cap: never mist when humidity is already at or above humMax
  if (humidity >= humMax) {
    return;
  }

  const bool tooHot = temperature > tempMax;
  const bool tooCold =
      temperature < tempMin; // informational — misting won't warm
  const bool tooDry = humidity < humMin;
  // Only allow evaporative mist cooling for high temp if humidity still has headroom (< humMax - 3%)
  const bool canCoolWithMist = tooHot && (humidity < (humMax - 3.0f));

  if (tooCold) {
    // Misting can't heat — the heat light (handleHeatLight) takes care of it
    Serial.printf(
        "  [AUTO] Temp %.1f°C below min %.1f°C — heat light engaged\n",
        temperature, tempMin);
  }

  if (tooDry || canCoolWithMist) {
    mistingSource = "auto";
    mistingReason = tooDry ? "too_dry" : "too_hot";
    applyMistingToRelay(true);
    mistUntilMs = nowMs + burstMs;
    Serial.printf("  [AUTO] Triggered: %s | burst=%lus | hum=%.1f%% (target %.1f–%.1f%%)\n",
                  mistingReason, burstMs / 1000, humidity, humMin, humMax);
  }
}

// ---------------------------------------------------------------------------
// HEAT LIGHT LOGIC
// ---------------------------------------------------------------------------
static void applyHeatLight(bool on) {
  if (on == heatLightStatus)
    return;
  heatLightStatus = on;
  digitalWrite(HEAT_LIGHT_PIN, on ? HIGH : LOW);
  delay(200); // settle after relay toggle
}

static void handleHeatLight(float temperature, float humidity) {
  const MushroomProfile &p = activeProfile();
  const float tempMin = serverTargetsValid
                            ? serverTempMin
                            : (autoIncubation ? p.inc_temp_min : p.temp_min);
  const float tempMax = serverTargetsValid
                            ? serverTempMax
                            : (autoIncubation ? p.inc_temp_max : p.temp_max);
  const float humMax  = autoIncubation ? p.inc_hum_max : p.hum_max;

  // Turn-off point: tempMin + hysteresis, but never past the ideal midpoint
  float offAt = tempMin + HEAT_LIGHT_HYSTERESIS_C;
  const float mid = (tempMin + tempMax) / 2.0f;
  if (offAt > mid)
    offAt = mid;

  const bool tooCold = (temperature < tempMin);
  // Dehumidify assist: if humidity exceeds humMax AND temp is safely below tempMax (-1.5°C margin)
  const bool tooHumidSafeToWarm = (humidity > humMax) && (temperature < (tempMax - 1.5f));

  if (!heatLightStatus && (tooCold || tooHumidSafeToWarm)) {
    applyHeatLight(true);
    if (tooCold) {
      Serial.printf("  [HEAT MAT] ON — temp %.1f°C < min %.1f°C\n", temperature, tempMin);
    } else {
      Serial.printf("  [HEAT MAT] ON (Dehumidify) — hum %.1f%% > max %.1f%% (temp %.1f°C safe)\n",
                    humidity, humMax, temperature);
    }
  } else if (heatLightStatus && !tooHumidSafeToWarm && (temperature >= offAt || temperature >= (tempMax - 1.0f))) {
    applyHeatLight(false);
    Serial.printf("  [HEAT MAT] OFF — climate recovered (temp %.1f°C, hum %.1f%%)\n",
                  temperature, humidity);
  }
}

// ---------------------------------------------------------------------------
// API — POST sensor data
// ---------------------------------------------------------------------------
static bool postSensorData(float temperature, float humidity, bool misting) {
  if (WiFi.status() != WL_CONNECTED)
    return false;

  postDoc.clear();
  postDoc["temperature"] = temperature;
  postDoc["humidity"] = humidity;
  postDoc["misting_system"] = misting;
  postDoc["fan_system"] = fanStatus;
  postDoc["cooler_system"] = coolerStatus;
  postDoc["active_low_v2"] = true;
  postDoc["wifi_rssi"] = WiFi.RSSI();
  postDoc["misting_source"] = mistingSource;
  postDoc["misting_reason"] = mistingReason;
  postDoc["misting_total_ms"] = (uint32_t)mistingTotalMs;
  postDoc["misting_last_burst_ms"] = mistingLastBurstMs;

  String payload;
  serializeJson(postDoc, payload);

  for (int attempt = 0; attempt < 3; attempt++) {
    if (WiFi.status() != WL_CONNECTED)
      return false;
    if (attempt > 0) {
      Serial.printf("  POST retry %d/3\n", attempt + 1);
      delay(400 * attempt);
    }

    apiHttpBegin(sharedHttp, POST_SENSOR_URL);
    addTunnelHeaders(sharedHttp, true);
    sharedHttp.setConnectTimeout(15000);
    sharedHttp.setTimeout(15000);
    const int code = sharedHttp.POST(payload);
    sharedHttp.getString();
    sharedHttp.end();
    Serial.printf("  POST /api/sensor-data -> %d\n", code);
    if (code > 0)
      return (code == 200 || code == 201);
  }
  return false;
}

// ---------------------------------------------------------------------------
// API — GET misting status + mushroom targets
// ---------------------------------------------------------------------------
static bool pollMistingStatus(bool *outOn, bool *outIsAuto) {
  if (WiFi.status() != WL_CONNECTED)
    return false;

  int code = -1;
  String body;
  for (int attempt = 0; attempt < 2; attempt++) {
    if (attempt > 0)
      delay(300);
    apiHttpBegin(sharedHttp, MISTING_STATUS_URL);
    addTunnelHeaders(sharedHttp, false);
    sharedHttp.setConnectTimeout(12000);
    sharedHttp.setTimeout(12000);
    code = sharedHttp.GET();
    if (code == 200)
      body = sharedHttp.getString();
    sharedHttp.end();
    if (code == 200)
      break;
  }

  Serial.printf("  GET /api/misting/status -> %d\n", code);
  if (code != 200)
    return false;

  statusDoc.clear();
  if (deserializeJson(statusDoc, body))
    return false;
  if (!statusDoc.containsKey("desired_on"))
    return false;

  *outOn = statusDoc["desired_on"].as<bool>();
  *outIsAuto = true;
  if (statusDoc.containsKey("desired_mode")) {
    const char *mode = statusDoc["desired_mode"].as<const char *>();
    *outIsAuto = (mode && strcmp(mode, "auto") == 0);
  }
  mistingServerDesiredOn = *outOn;
  mistingAutoMode = *outIsAuto;

  // Profile (incubation vs fruiting)
  if (statusDoc.containsKey("desired_profile")) {
    const char *prof = statusDoc["desired_profile"].as<const char *>();
    autoIncubation = (prof && strcmp(prof, "incubation") == 0);
  }

  // Mushroom species key
  if (statusDoc.containsKey("mushroom_type")) {
    const char *key = statusDoc["mushroom_type"].as<const char *>();
    if (key) {
      size_t idx = findProfileIdx(key);
      if (idx != activeProfileIdx) {
        activeProfileIdx = idx;
        Serial.printf("  [PROFILE] Switched to: %s\n",
                      PROFILES[activeProfileIdx].label);
      }
    }
  }

  // Server-supplied temp/hum targets (override local profile)
  serverTargetsValid = false;
  if (statusDoc.containsKey("targets") && statusDoc["targets"].is<JsonObject>()) {
    JsonObject t = statusDoc["targets"];
    float tmin = t["temp_min"] | -999.0f;
    float tmax = t["temp_max"] | -999.0f;
    float hmin = t["hum_min"] | -999.0f;
    float hmax = t["hum_max"] | 95.0f;
    if (tmin > -50.0f && tmax < 60.0f && tmax > tmin && hmin > 0.0f &&
        hmin < 100.0f) {
      serverTempMin = tmin;
      serverTempMax = tmax;
      serverHumMin = hmin;
      serverHumMax = (hmax > hmin && hmax <= 100.0f) ? hmax : 95.0f;
      serverTargetsValid = true;
    }
  }

  // Separate Fan override (IN2 / GPIO 23) from /api/misting/status
  if (statusDoc.containsKey("fan_desired_on"))
    fanServerDesiredOn = statusDoc["fan_desired_on"].as<bool>();
  if (statusDoc.containsKey("fan_desired_mode")) {
    const char *fm = statusDoc["fan_desired_mode"].as<const char *>();
    fanAutoMode = !(fm && strcmp(fm, "manual") == 0);
  }

  // Peltier Cooler override (IN3 / GPIO 18) from /api/misting/status
  if (statusDoc.containsKey("cooler_desired_on"))
    coolerServerDesiredOn = statusDoc["cooler_desired_on"].as<bool>();
  if (statusDoc.containsKey("cooler_desired_mode")) {
    const char *cm = statusDoc["cooler_desired_mode"].as<const char *>();
    coolerAutoMode = !(cm && strcmp(cm, "manual") == 0);
  }

  return true;
}

// ---------------------------------------------------------------------------
// Wi-Fi — portal (first boot) and reconnect
// ---------------------------------------------------------------------------
static WiFiManager wifiPortal;

static void maybeClearSavedWiFi() {
  pinMode(WIFI_CLEAR_PIN, INPUT_PULLUP);
  Serial.println("\n--- Wi-Fi setup ---");
  Serial.println(
      "Hold BOOT button ~3 s to erase saved Wi-Fi and reopen portal.");
  Serial.println();
  uint32_t heldMs = 0;
  const uint32_t tEnd = millis() + 6000;
  while (millis() < tEnd) {
    if (digitalRead(WIFI_CLEAR_PIN) == LOW) {
      heldMs += 50;
      if (heldMs >= 2800) {
        Serial.println("Clearing saved Wi-Fi...");
        wifiPortal.resetSettings();
        delay(400);
        ESP.restart();
      }
    } else {
      heldMs = 0;
    }
    delay(50);
  }
}

static void applyReliableDns() {
  // Keep router gateway DNS as primary (works on campus/guest Wi-Fi that blocks external UDP 53)
  // and set Cloudflare (1.1.1.1) as backup DNS (works on home ISPs that block tunnel domains).
  IPAddress gw = WiFi.gatewayIP();
  if (gw != IPAddress(0, 0, 0, 0)) {
    WiFi.STA.dnsIP(0, gw);
    WiFi.STA.dnsIP(1, IPAddress(1, 1, 1, 1));
  } else {
    WiFi.STA.dnsIP(0, IPAddress(1, 1, 1, 1));
    WiFi.STA.dnsIP(1, IPAddress(8, 8, 8, 8));
  }
}

static void connectWiFiWithPortal() {
  normalizeBaseUrl();
  WiFi.mode(WIFI_STA);
  WiFi.setSleep(false);
  // Lower TX power from 19.5dBm to 11dBm to prevent 3.3V USB/DHT11 current-spike brownout resets
  WiFi.setTxPower(WIFI_POWER_11dBm);

  // If WIFI_SSID is typed in the code, connect directly first:
  if (strlen(WIFI_SSID) > 0) {
    Serial.printf("Connecting directly to Wi-Fi: %s ...\n", WIFI_SSID);
    WiFi.begin(WIFI_SSID, WIFI_PASSWORD);
    const uint32_t tStart = millis();
    while (WiFi.status() != WL_CONNECTED && (millis() - tStart) < 20000) {
      delay(300);
      Serial.print(".");
    }
    Serial.println();
    if (WiFi.status() == WL_CONNECTED) {
      applyReliableDns();
      Serial.print("✓ Wi-Fi connected (Direct mode). IP: ");
      Serial.println(WiFi.localIP());
      Serial.print("  DNS: ");
      Serial.println(WiFi.dnsIP(0));
      Serial.print("  RSSI: ");
      Serial.print(WiFi.RSSI());
      Serial.println(" dBm");
      Serial.print("  Server: ");
      Serial.println(BASE_URL);
      return;
    }
    Serial.println("Direct Wi-Fi failed. Falling back to WiFiManager portal...");
  }

  maybeClearSavedWiFi();
  wifiPortal.setConfigPortalTimeout(600);
  wifiPortal.setConnectTimeout(30);
  wifiPortal.setWiFiAPChannel(1);
  wifiPortal.setAPCallback([](WiFiManager *) {
    Serial.println("\n====== WiFiManager CONFIG PORTAL ======");
    Serial.println("  Join Wi-Fi:  KABUTECH-ESP32-SETUP");
    Serial.println("  Browser:     http://192.168.4.1");
    Serial.println("=======================================\n");
  });

  WiFiManagerParameter serverParam("server",
                                   "Laravel BASE_URL  (LAN: http://IP:8000  OR "
                                   " ngrok https://xxx.ngrok-free.app)",
                                   BASE_URL, sizeof(BASE_URL));
  wifiPortal.addParameter(&serverParam);

  if (!wifiPortal.autoConnect("KABUTECH-ESP32-SETUP")) {
    Serial.println("WiFiManager failed — restarting...");
    delay(2000);
    ESP.restart();
  }

  const char *newBase = serverParam.getValue();
  if (newBase && newBase[0] != '\0')
    strlcpy(BASE_URL, newBase, sizeof(BASE_URL));
  normalizeBaseUrl();
  applyReliableDns();

  Serial.print("✓ Wi-Fi connected. IP: ");
  Serial.println(WiFi.localIP());
  Serial.print("  RSSI: ");
  Serial.print(WiFi.RSSI());
  Serial.println(" dBm");
  Serial.print("  Server: ");
  Serial.println(BASE_URL);
}

static void reconnectWiFi() {
  Serial.println("Wi-Fi lost. Reconnecting...");
  WiFi.mode(WIFI_STA);
  WiFi.setSleep(false);
  WiFi.reconnect();
  const uint32_t start = millis();
  while (WiFi.status() != WL_CONNECTED && (millis() - start) < 25000)
    delay(300);
  if (WiFi.status() != WL_CONNECTED) {
    Serial.println("Reconnect failed — restarting...");
    delay(1500);
    ESP.restart();
  }
  applyReliableDns();
  Serial.print("✓ Wi-Fi back. IP: ");
  Serial.println(WiFi.localIP());
}

// ---------------------------------------------------------------------------
// OTA
// ---------------------------------------------------------------------------
static void setupArduinoOta() {
#if ENABLE_OTA
  ArduinoOTA.setHostname("kabutech-esp32");
  ArduinoOTA.setPassword("kabutech");
  ArduinoOTA.onStart([]() { Serial.println("[OTA] Starting..."); })
      .onEnd([]() { Serial.println("\n[OTA] Done."); })
      .onProgress([](unsigned int p, unsigned int t) {
        Serial.printf("[OTA] %u%%\r", t ? (p * 100 / t) : 0);
      })
      .onError([](ota_error_t e) { Serial.printf("[OTA] Error[%u]\n", e); });
  ArduinoOTA.begin();

  otaDaemonStarted = (xTaskCreate(otaDaemonTask, "arduino_ota", 8192, nullptr,
                                  2, nullptr) == pdPASS);
  Serial.print("[OTA] Ready. Tools → Port → kabutech-esp32 at ");
  Serial.println(WiFi.localIP());
#else
  Serial.println("[OTA] Disabled.");
#endif
}

// ---------------------------------------------------------------------------
// REACHABILITY TEST
// ---------------------------------------------------------------------------
static bool pingUrlWorks(const char *candidateBase) {
  char saved[128];
  strlcpy(saved, BASE_URL, sizeof(saved));
  strlcpy(BASE_URL, candidateBase, sizeof(BASE_URL));
  normalizeBaseUrl();

  bool ok = false;
  for (int i = 0; i < 2; i++) {
    if (i > 0)
      delay(300);
    apiHttpBegin(sharedHttp, PING_URL);
    addTunnelHeaders(sharedHttp, false);
    sharedHttp.setConnectTimeout(12000);
    sharedHttp.setTimeout(12000);
    const int code = sharedHttp.GET();
    sharedHttp.end();
    Serial.printf("  GET %s/api/ping -> %d\n", BASE_URL, code);
    if (code == 200) {
      ok = true;
      break;
    }
  }

  if (!ok) {
    strlcpy(BASE_URL, saved, sizeof(BASE_URL));
  }
  return ok;
}

static void testLaravelReachable() {
  Serial.println("API: Testing /api/ping ...");
  if (pingUrlWorks(BASE_URL)) {
    Serial.printf("  ✓ Laravel reachable at %s\n", BASE_URL);
    return;
  }

  // Automatic fallback to local PC LAN IP if ngrok is blocked by router DNS
  for (size_t i = 0; i < sizeof(FALLBACK_LAN_URLS) / sizeof(FALLBACK_LAN_URLS[0]); i++) {
    Serial.printf("  Trying local LAN fallback: %s ...\n", FALLBACK_LAN_URLS[i]);
    if (pingUrlWorks(FALLBACK_LAN_URLS[i])) {
      Serial.printf("  ✓ Switched BASE_URL to reachable LAN server: %s\n", BASE_URL);
      return;
    }
  }

  Serial.println("  ✗ Laravel unreachable — check BASE_URL / Windows Firewall (allow-laravel-port-8000-firewall.bat).");
}

// ===========================================================================
// SETUP
// ===========================================================================
// Give loopTask 16 KB stack (placed after structs so Arduino auto-prototypes see MushroomProfile)
SET_LOOP_TASK_STACK_SIZE(16 * 1024);

void setup() {
  // Prevent transient 3.3V USB voltage dips during Wi-Fi RF calibration from triggering a reset loop
  WRITE_PERI_REG(RTC_CNTL_BROWN_OUT_REG, 0);

  Serial.begin(115200);
  delay(1000);

  Serial.println("\n========================================");
  Serial.println(" KABUTECH — SENSOR NODE (esp32.ino)");
  Serial.println(" Board : ESP32 DevKit");
  Serial.println(" Sensor: SHT31  (SDA=D21, SCL=D22, VCC=3V3, GND=GND)");
  Serial.println(" Relay : GPIO 5 (Misting), GPIO 23 (Fan), GPIO 18 (Cooler)");
  Serial.println("========================================\n");

  // --- SHT31 (non-blocking + auto-detects swapped SDA/SCL & pin levels) ---
  Serial.println("Initializing SHT31...");
  tryInitSht31();

  // --- Relay ---
  pinMode(RELAY_PIN, OUTPUT);
  digitalWrite(RELAY_PIN, RELAY_OFF);
  Serial.println("  ✓ Relay (GPIO 5) initialised — OFF");

  // --- Fan & Peltier cooler relays (Active-LOW: start HIGH = OFF) ---
  pinMode(FAN_RELAY_PIN, OUTPUT);
  digitalWrite(FAN_RELAY_PIN, FAN_RELAY_OFF);
  pinMode(PELTIER_RELAY_PIN, OUTPUT);
  digitalWrite(PELTIER_RELAY_PIN, PELTIER_RELAY_OFF);
  fanLastCycleStartMs = millis(); // start FAE cycle timer now
  Serial.println("  ✓ Fan relay (GPIO 23) & Peltier relay (GPIO 18) initialised — OFF (Active-LOW)");

  // --- Heat light relay ---
  pinMode(HEAT_LIGHT_PIN, OUTPUT);
  digitalWrite(HEAT_LIGHT_PIN, LOW);
  Serial.println("  ✓ Heat light relay (GPIO 19) initialised — OFF\n");

  // --- Wi-Fi + OTA ---
  connectWiFiWithPortal();
  setupArduinoOta();
  testLaravelReachable();

  Serial.printf("\nActive profile: %s (%s)\n", activeProfile().label,
                autoIncubation ? "incubation" : "fruiting");
  Serial.println("========================================\n");
}

// ===========================================================================
// LOOP
// ===========================================================================
void loop() {
#if ENABLE_OTA
  if (!otaDaemonStarted)
    ArduinoOTA.handle();
#endif

  if (WiFi.status() != WL_CONNECTED)
    reconnectWiFi();

  const uint32_t now = millis();

  // Fast 1.2s manual command poll between 5s telemetry ticks so dashboard button clicks respond rapidly
  if (now - lastTick < UPDATE_INTERVAL_MS) {
    if (now - lastControlPollTick >= CONTROL_POLL_INTERVAL_MS) {
      lastControlPollTick = now;
      bool fastOn = false, fastAuto = true;
      if (pollMistingStatus(&fastOn, &fastAuto)) {
        if (!fastAuto && fastOn != mistingStatus) {
          mistingSource = "manual";
          mistingReason = "";
          mistUntilMs = 0;
          applyMistingToRelay(fastOn);
          Serial.printf("  [FAST MANUAL] Misting (IN1/GPIO5) -> %s\n", fastOn ? "ON" : "OFF");
        }
        if (!fanAutoMode && fanServerDesiredOn != fanStatus) {
          fanStatus = fanServerDesiredOn;
          digitalWrite(FAN_RELAY_PIN, fanStatus ? FAN_RELAY_ON : FAN_RELAY_OFF);
          Serial.printf("  [FAST MANUAL] Separate Fan (IN2/GPIO23) -> %s\n", fanStatus ? "ON" : "OFF");
        }
        if (!coolerAutoMode && coolerServerDesiredOn != coolerStatus) {
          coolerStatus = coolerServerDesiredOn;
          digitalWrite(PELTIER_RELAY_PIN, coolerStatus ? PELTIER_RELAY_ON : PELTIER_RELAY_OFF);
          Serial.printf("  [FAST MANUAL] Peltier Cooler (IN3/GPIO18) -> %s\n", coolerStatus ? "ON" : "OFF");
        }
      }
    }
    return;
  }
  lastTick = now;
  lastControlPollTick = now;

  // --- Read SHT31 (with built-in anti-condensation heater pulse above 96% RH) ---
  static bool shtHeaterActive = false;
  static uint32_t lastHeaterOffMs = 0;
  static float lastAmbientTemp = NAN;

  if (shtHeaterActive && sht31Ready) {
    // Turn off internal heater after 1 cycle and let the die cool before reading
    sht31.heater(false);
    shtHeaterActive = false;
    lastHeaterOffMs = now;
    Serial.println("  [SHT31 HEATER] OFF — condensation purge complete");
    delay(400);
  }

  delay(150);
  if (!sht31Ready) {
    tryInitSht31();
  }
  float temperature = sht31Ready ? sht31.readTemperature() : NAN;
  float humidity = sht31Ready ? sht31.readHumidity() : NAN;
  if (isnan(temperature) || isnan(humidity)) {
    Serial.println("[SENSOR] SHT31 read failed — check SHT31 wiring (relays still active via fast poll)!");
    sht31Ready = false;
    return;
  }

  // If die is still slightly warm right after heater pulse, use last true ambient temp
  if (lastHeaterOffMs > 0 && (now - lastHeaterOffMs) < 10000 && !isnan(lastAmbientTemp)) {
    temperature = lastAmbientTemp;
  } else {
    lastAmbientTemp = temperature;
  }

  // Trigger a 5s internal SHT31 heater pulse if humidity saturates (>= 96% RH) to evaporate water droplets
  if (humidity >= 96.0f && !shtHeaterActive && (lastHeaterOffMs == 0 || (now - lastHeaterOffMs) >= 60000)) {
    sht31.heater(true);
    shtHeaterActive = true;
    Serial.println("  [SHT31 HEATER] ON (5s pulse) — evaporating condensation on sensor (>= 96% RH)");
  }

  Serial.println("----------------------------------------");
  Serial.printf("[SENSOR] Temp: %.2f°C  |  Humidity: %.2f%%\n", temperature,
                humidity);
  Serial.printf("[PROFILE] %s  |  Phase: %s\n", activeProfile().label,
                autoIncubation ? "Incubation" : "Fruiting");
  if (serverTargetsValid) {
    Serial.printf("[TARGETS] Temp %.1f–%.1f°C  |  Hum ≥%.1f%%  (from server)\n",
                  serverTempMin, serverTempMax, serverHumMin);
  } else {
    const MushroomProfile &p = activeProfile();
    float tmin = autoIncubation ? p.inc_temp_min : p.temp_min;
    float tmax = autoIncubation ? p.inc_temp_max : p.temp_max;
    float hmin = autoIncubation ? p.inc_hum_min : p.hum_min;
    Serial.printf(
        "[TARGETS] Temp %.1f–%.1f°C  |  Hum ≥%.1f%%  (local fallback)\n", tmin,
        tmax, hmin);
  }

  // --- Poll server for misting command + species targets ---
  bool serverOn = false, serverAuto = true;
  pollMistingStatus(&serverOn, &serverAuto);

  // --- Apply misting (IN1 / GPIO 5) ---
  // Persistent mistingAutoMode ensures Misting NEVER falls back to auto-turn-off in Manual mode
  // even if a single poll request times out or humidity reaches 95%
  if (!mistingAutoMode) {
    // MANUAL override from dashboard — stays ON until user explicitly turns it OFF
    mistingSource = "manual";
    mistingReason = "";
    mistUntilMs = 0;
    if (mistingServerDesiredOn != mistingStatus)
      applyMistingToRelay(mistingServerDesiredOn);
    Serial.printf("  [MISTING MANUAL (IN1/GPIO5)] Relay -> %s\n", mistingServerDesiredOn ? "ON" : "OFF");
  } else {
    // AUTO — decide based on current sensor + species profile
    mistingSource = "auto";
    handleAutoMisting(temperature, humidity, now);
  }

  // --- 1. Apply Separate Fan (IN2 / GPIO 23, Active-LOW) ---
  if (!fanAutoMode) {
    // MANUAL override from dashboard
    if (fanServerDesiredOn != fanStatus) {
      fanStatus = fanServerDesiredOn;
      digitalWrite(FAN_RELAY_PIN, fanStatus ? FAN_RELAY_ON : FAN_RELAY_OFF);
      delay(200);
      Serial.printf("  [SEPARATE FAN MANUAL (IN2/GPIO23)] -> %s\n", fanStatus ? "ON" : "OFF");
    }
  } else {
    // AUTO Fresh Air Exchange (FAE) & Excess Humidity Purge for Separate Fan (IN2 / GPIO 23)
    const MushroomProfile &p = activeProfile();
    float humMax = serverTargetsValid
                       ? serverHumMax
                       : (autoIncubation ? p.inc_hum_max : p.hum_max);
    bool wantFan = false;

    if (humidity > humMax) {
      wantFan = true; // purge excess humidity
    } else if (!autoIncubation) {
      // Fruiting FAE cycle: 2 minutes ON every 15 minutes
      if (fanBurstUntilMs > 0 && now < fanBurstUntilMs) {
        wantFan = true;
      } else if (now - fanLastCycleStartMs >= FAE_INTERVAL_MS) {
        fanLastCycleStartMs = now;
        fanBurstUntilMs = now + FAE_BURST_MS;
        wantFan = true;
      } else {
        fanBurstUntilMs = 0;
      }
    }

    if (wantFan != fanStatus) {
      fanStatus = wantFan;
      digitalWrite(FAN_RELAY_PIN, fanStatus ? FAN_RELAY_ON : FAN_RELAY_OFF);
      delay(200);
      Serial.printf("  [SEPARATE FAN AUTO (IN2/GPIO23)] -> %s\n", fanStatus ? "ON" : "OFF");
    }
  }

  // --- 2. Apply TEC1-12706 Peltier Cooler + Heatsink Fan (IN3 / GPIO 18, Active-LOW) ---
  if (!coolerAutoMode) {
    // MANUAL override from dashboard
    if (coolerServerDesiredOn != coolerStatus) {
      coolerStatus = coolerServerDesiredOn;
      digitalWrite(PELTIER_RELAY_PIN, coolerStatus ? PELTIER_RELAY_ON : PELTIER_RELAY_OFF);
      delay(200);
      Serial.printf("  [PELTIER COOLER MANUAL (IN3/GPIO18)] -> %s\n", coolerStatus ? "ON" : "OFF");
    }
  } else {
    // AUTO Thermostatic Cooling for TEC1-12706 Peltier Kit (IN3 / GPIO 18):
    // Turns ON when air temperature exceeds target tempMax,
    // and turns OFF as soon as air cools down to <= target tempMax (with 0.5°C hysteresis).
    const MushroomProfile &p = activeProfile();
    float tempMin = serverTargetsValid
                        ? serverTempMin
                        : (autoIncubation ? p.inc_temp_min : p.temp_min);
    float tempMax = serverTargetsValid
                        ? serverTempMax
                        : (autoIncubation ? p.inc_temp_max : p.temp_max);

    float coolOffTarget = max(tempMin, tempMax - 0.5f);

    if (!coolerStatus && temperature > tempMax) {
      coolerStatus = true;
      digitalWrite(PELTIER_RELAY_PIN, PELTIER_RELAY_ON);
      delay(200);
      Serial.printf("  [PELTIER COOLER AUTO (IN3/GPIO18)] ON — air temp %.1f°C > target max %.1f°C\n",
                    temperature, tempMax);
    } else if (coolerStatus && temperature <= coolOffTarget) {
      coolerStatus = false;
      digitalWrite(PELTIER_RELAY_PIN, PELTIER_RELAY_OFF);
      delay(200);
      Serial.printf("  [PELTIER COOLER AUTO (IN3/GPIO18)] OFF — air cooled to %.1f°C (<= target %.1f°C)\n",
                    temperature, coolOffTarget);
    }
  }

  // --- POST sensor reading (after relay state is applied) ---
  static uint8_t consecutiveSendFails = 0;
  bool ok = postSensorData(temperature, humidity, mistingStatus);
  Serial.println(ok ? "  [API] Data sent OK" : "  [API] Send failed");
  if (ok) {
    consecutiveSendFails = 0;
  } else if (++consecutiveSendFails >= 2) {
    consecutiveSendFails = 0;
    Serial.println("  [AUTO-FAILOVER] Server unreachable — searching LAN & Tunnel URLs...");
    testLaravelReachable();
  }

  // --- Apply heat mat / light (warms below min temp OR gently dehumidifies when hum > max and temp is safe) ---
  handleHeatLight(temperature, humidity);

  Serial.printf(
      "[STATUS] Misting: %s  |  Separate Fan (IN2): %s  |  Peltier Cooler (IN3): %s  |  Heat light: %s\n",
      mistingStatus ? "ON" : "OFF", fanStatus ? "ON" : "OFF",
      coolerStatus ? "ON" : "OFF", heatLightStatus ? "ON" : "OFF");
  Serial.println("----------------------------------------\n");
}
