<?php

namespace App\Services;

use App\Models\SensorData;
use App\Models\SystemNotification;
use Carbon\Carbon;
use GuzzleHttp\Client;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

/**
 * Detects IoT hardware problems and notifies users (bell menu + Web Push).
 *
 * Checks:
 *  - ESP32 sensor node offline (no readings received)
 *  - SHT31 sensor fault (frozen / saturated / impossible values)
 *  - Misting relay not following the manual command
 *  - Fan relay not following the manual command
 *  - Weak Wi-Fi signal on the ESP32
 *  - ESP32-CAM offline (only when $includeCamera = true)
 *
 * Each problem alerts once, then is throttled. A "back to normal" message is
 * sent once when a problem clears.
 */
final class DeviceHealthService
{
    private const OFFLINE_AFTER_SECONDS   = 120;   // no data for 2 min = offline
    private const REMIND_EVERY_SECONDS    = 1800;  // re-alert every 30 min while still broken
    private const RELAY_GRACE_SECONDS     = 20;    // time the ESP32 gets to apply a command
    private const WEAK_RSSI_DBM           = -85;

    /** @return array<string, bool> problem key => currently failing */
    public function check(bool $includeCamera = false): array
    {
        $status = [];

        $latest = SensorData::latest('recorded_at')->first();

        $status['esp32_offline'] = $this->checkOffline($latest);

        // Remaining checks need a recent reading
        if ($latest && !$status['esp32_offline']) {
            $status['sensor_fault']  = $this->checkSensorFault();
            $status['misting_relay'] = $this->checkRelay('misting_control', 'misting_system', 'Misting pump relay', $latest);
            $status['fan_relay']     = $this->checkRelay('fan_control', 'fan_system', 'Exhaust fan relay', $latest);
            $status['weak_wifi']     = $this->checkWifi();
        }

        if ($includeCamera) {
            $status['camera_offline'] = $this->checkCamera();
        }

        return $status;
    }

    private function checkOffline(?SensorData $latest): bool
    {
        if (!$latest || !$latest->recorded_at) {
            return $this->problem('esp32_offline', 'Sensor readings paused',
                'No sensor readings have been received yet. Make sure the chamber sensor unit is powered on.');
        }

        $age = now()->diffInSeconds($latest->recorded_at, true);
        if ($age > self::OFFLINE_AFTER_SECONDS) {
            $mins = (int) round($age / 60);
            $last = Carbon::parse($latest->recorded_at)->timezone('Asia/Manila')->format('M d, g:i A');
            return $this->problem('esp32_offline', 'Sensor readings paused',
                "No new readings for {$mins} min (last reading {$last}). Check chamber power.");
        }

        return $this->resolved('esp32_offline', 'Sensor readings active',
            'Automatic chamber readings are arriving normally.');
    }

    private function checkSensorFault(): bool
    {
        $rows = SensorData::latest('recorded_at')->take(12)->get(['temperature', 'humidity']);
        if ($rows->count() < 12) {
            return false;
        }

        $temps = $rows->pluck('temperature')->filter(fn ($v) => $v !== null)->map(fn ($v) => round((float) $v, 2));
        $hums  = $rows->pluck('humidity')->filter(fn ($v) => $v !== null)->map(fn ($v) => round((float) $v, 2));

        $reason = null;
        if ($temps->isEmpty() || $hums->isEmpty()) {
            $reason = 'The chamber sensor sent empty readings.';
        } elseif ($temps->contains(fn ($t) => $t < -10 || $t > 60) || $hums->contains(fn ($h) => $h < 0 || $h > 100)) {
            $reason = 'The chamber sensor reported unusual values — check the sensor placement and cable.';
        } elseif ($hums->every(fn ($h) => $h >= 99.9)) {
            $reason = 'Humidity has been at 100% for the last minute — the sensor may have mist water on it.';
        } elseif ($temps->unique()->count() === 1 && $hums->unique()->count() === 1) {
            $reason = 'Temperature and humidity have not changed for the last 12 readings.';
        }

        if ($reason) {
            return $this->problem('sensor_fault', 'Check chamber sensor', $reason);
        }

        return $this->resolved('sensor_fault', 'Chamber sensor normal',
            'Temperature and humidity readings look healthy again.');
    }

    private function checkRelay(string $table, string $column, string $label, SensorData $latest): bool
    {
        $key = "{$column}_relay";
        $control = DB::table($table)->where('id', 1)->first();

        // Only manual mode has a fixed expected state
        if (!$control || ($control->desired_mode ?? 'auto') !== 'manual') {
            return $this->resolved($key, "{$label} responding", "{$label} is following commands again.");
        }

        $commandAt = $control->updated_at ? Carbon::parse($control->updated_at) : null;
        if ($commandAt && now()->diffInSeconds($commandAt, true) < self::RELAY_GRACE_SECONDS) {
            return false; // still within grace period
        }

        $expected = (bool) $control->desired_on;
        $recent = SensorData::latest('recorded_at')
            ->when($commandAt, fn ($q) => $q->where('recorded_at', '>=', $commandAt))
            ->take(3)
            ->pluck($column);

        if ($recent->count() < 3) {
            return false;
        }

        if ($recent->every(fn ($v) => (bool) $v !== $expected)) {
            $want = $expected ? 'ON' : 'OFF';
            return $this->problem($key, "{$label} check needed",
                "Set to {$want} in Manual mode, but the switch has not updated yet. Check chamber power.");
        }

        return $this->resolved($key, "{$label} responding", "{$label} is following commands again.");
    }

    private function checkWifi(): bool
    {
        $avg = SensorData::latest('recorded_at')->take(12)->whereNotNull('wifi_rssi')->pluck('wifi_rssi')->avg();
        if ($avg !== null && $avg < self::WEAK_RSSI_DBM) {
            return $this->problem('weak_wifi', 'Weak wireless signal',
                'Move the Wi-Fi router closer to the mushroom chamber for steadier readings.');
        }

        return $this->resolved('weak_wifi', 'Wireless signal normal', 'Signal strength is back to normal.');
    }

    private function checkCamera(): bool
    {
        $raw = trim((string) config('iot.camera_stream_url', ''));
        if ($raw === '') {
            return false; // camera not configured
        }
        if (!str_starts_with($raw, 'http')) {
            $raw = 'http://' . $raw;
        }
        $parts = parse_url($raw);
        $host = $parts['host'] ?? null;
        if (!$host) {
            return false;
        }

        $online = false;
        try {
            $res = (new Client(['connect_timeout' => 2, 'timeout' => 3, 'http_errors' => false]))
                ->get(($parts['scheme'] ?? 'http') . '://' . $host . '/status');
            $online = $res->getStatusCode() === 200;
        } catch (\Throwable $e) {
            $online = false;
        }

        if (!$online) {
            return $this->problem('camera_offline', 'Chamber camera unavailable',
                'The chamber camera is not responding right now. Check that the camera is powered on.');
        }

        return $this->resolved('camera_offline', 'Chamber camera active', 'The live chamber camera is available again.');
    }

    /** Record a problem; notify on first detection and then every REMIND_EVERY_SECONDS. */
    private function problem(string $key, string $title, string $body): bool
    {
        $stateKey  = "device_health:state:{$key}";
        $remindKey = "device_health:remind:{$key}";

        Cache::forever($stateKey, 'failing');

        if (Cache::add($remindKey, true, self::REMIND_EVERY_SECONDS)) {
            $this->notify("device_{$key}", $title, $body);
        }

        return true;
    }

    /** Clear a problem; send a single recovery notice if it was previously failing. */
    private function resolved(string $key, string $title, string $body): bool
    {
        $stateKey = "device_health:state:{$key}";

        if (Cache::get($stateKey) === 'failing') {
            Cache::forget($stateKey);
            Cache::forget("device_health:remind:{$key}");
            $this->notify("device_{$key}_ok", $title, $body);
        }

        return false;
    }

    private function notify(string $type, string $title, string $body): void
    {
        SystemNotification::query()->create([
            'type'  => $type,
            'title' => $title,
            'body'  => $body,
        ]);

        try {
            WebPushService::sendToAll($title, $body, $type);
        } catch (\Throwable $e) {
            // never let push delivery failures break the health check
        }
    }
}
