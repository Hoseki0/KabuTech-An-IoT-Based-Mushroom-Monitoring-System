<?php

namespace App\Http\Controllers;

use App\Models\GrowSetting;
use App\Models\SensorData;
use App\Services\FruitingStartPredictionService;
use App\Services\HarvestPredictionService;
use App\Services\IncubationPredictionService;
use App\Services\MushroomSpeciesCatalog;
use App\Services\PredictiveAnalysisService;
use Carbon\Carbon;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class GrowSettingsController extends Controller
{
    public function show(): JsonResponse
    {
        $settings = GrowSetting::singleton();
        $key = MushroomSpeciesCatalog::isValidKey($settings->mushroom_type)
            ? $settings->mushroom_type
            : MushroomSpeciesCatalog::defaultKey();
        $profile = MushroomSpeciesCatalog::profile($key)
            ?? MushroomSpeciesCatalog::profile(MushroomSpeciesCatalog::defaultKey());

        $effectiveTempMin = $settings->temp_min_override !== null ? (float) $settings->temp_min_override : (float) $profile['temp_min'];
        $effectiveTempMax = $settings->temp_max_override !== null ? (float) $settings->temp_max_override : (float) $profile['temp_max'];
        $effectiveHumMin  = $settings->hum_min_override !== null ? (float) $settings->hum_min_override : (float) $profile['hum_min'];
        $effectiveHumMax  = $settings->hum_max_override !== null ? (float) $settings->hum_max_override : (float) $profile['hum_max'];

        $effectiveProfile = array_merge($profile, [
            'temp_min' => $effectiveTempMin,
            'temp_max' => $effectiveTempMax,
            'hum_min'  => $effectiveHumMin,
            'hum_max'  => $effectiveHumMax,
        ]);

        $latest = SensorData::latest('recorded_at')->first();
        $env = $this->environmentStatus($latest, $effectiveProfile);

        // Live Temperature & Humidity Sensor Checking status
        $isFresh = $latest && $latest->recorded_at && now()->diffInSeconds($latest->recorded_at) <= 180;
        $hasTemp = $latest && $latest->temperature !== null;
        $hasHum  = $latest && $latest->humidity !== null;

        $sensorCheck = [
            'checked_at'         => now()->toIso8601String(),
            'last_reading_at'    => $latest?->recorded_at?->toIso8601String(),
            'is_live'            => (bool) $isFresh,
            'temp_sensor_ok'     => (bool) $hasTemp,
            'temp_sensor_status' => $hasTemp ? ($isFresh ? 'Active & Normal' : 'Standby (Saved Reading)') : 'No Reading Yet',
            'temperature'        => $hasTemp ? round((float) $latest->temperature, 1) : null,
            'hum_sensor_ok'      => (bool) $hasHum,
            'hum_sensor_status'  => $hasHum ? ($isFresh ? 'Active & Normal' : 'Standby (Saved Reading)') : 'No Reading Yet',
            'humidity'           => $hasHum ? round((float) $latest->humidity, 1) : null,
        ];

        $incubationPred = IncubationPredictionService::predict($settings->incubation_started_at, $key);
        $harvestPred    = HarvestPredictionService::predict($settings->fruiting_started_at, $key);
        $fruitingStartPred = $settings->fruiting_started_at ? null : FruitingStartPredictionService::predict($key);

        $speciesForecast     = PredictiveAnalysisService::analyzeSpecies($key);
        $weatherForecast     = PredictiveAnalysisService::fetchWeatherForecast(false);
        $forecastAccuracyPct = (int) ($speciesForecast['accuracy_percent'] ?? 90);

        $activePhase     = 'none';
        $growthProgress  = 0;
        $confidenceScore = 88;
        $dailyVelocity   = 1.0;

        if ($harvestPred !== null) {
            $activePhase     = 'fruiting';
            $growthProgress  = (int) ($harvestPred['growth_progress_percent'] ?? 0);
            $confidenceScore = (int) ($harvestPred['confidence_score'] ?? 88);
            $dailyVelocity   = (float) ($harvestPred['daily_growth_velocity'] ?? 1.0);
        } elseif ($incubationPred !== null) {
            $activePhase     = 'incubation';
            $growthProgress  = (int) ($incubationPred['growth_progress_percent'] ?? 0);
            $confidenceScore = (int) ($incubationPred['confidence_score'] ?? 90);
            $dailyVelocity   = 1.0;
        }

        $tempEfficiency = null;
        $humEfficiency  = null;
        $envEfficiency  = null;

        if ($harvestPred !== null && isset($harvestPred['temp_efficiency_percent'])) {
            $tempEfficiency = (float) $harvestPred['temp_efficiency_percent'];
            $humEfficiency  = (float) $harvestPred['hum_efficiency_percent'];
            $envEfficiency  = (float) $harvestPred['climate_efficiency_percent'];
        } elseif ($latest && $latest->temperature !== null && $latest->humidity !== null) {
            $optTemp   = ($effectiveTempMin + $effectiveTempMax) / 2.0;
            $tempRange = max(1.0, ($effectiveTempMax - $effectiveTempMin) / 2.0);
            $currTemp  = (float) $latest->temperature;
            $currHum   = (float) $latest->humidity;

            if ($currTemp >= $effectiveTempMin && $currTemp <= $effectiveTempMax) {
                $tempEfficiency = round(100.0 - (abs($currTemp - $optTemp) / $tempRange) * 15.0, 1);
            } else {
                $dist = ($currTemp < $effectiveTempMin) ? ($effectiveTempMin - $currTemp) : ($currTemp - $effectiveTempMax);
                $tempEfficiency = max(10.0, round(85.0 - ($dist * 12.0), 1));
            }

            if ($currHum >= $effectiveHumMin && $currHum <= $effectiveHumMax) {
                $optHum = ($effectiveHumMin + $effectiveHumMax) / 2.0;
                $humEfficiency = round(100.0 - (abs($currHum - $optHum) / max(1.0, ($effectiveHumMax - $effectiveHumMin) / 2.0)) * 10.0, 1);
            } elseif ($currHum < $effectiveHumMin) {
                $humEfficiency = max(10.0, round(90.0 - (($effectiveHumMin - $currHum) * 3.5), 1));
            } else {
                $humEfficiency = max(70.0, round(95.0 - (($currHum - $effectiveHumMax) * 2.0), 1));
            }
            $envEfficiency = round(($tempEfficiency * 0.5) + ($humEfficiency * 0.5), 1);
        }

        return response()->json([
            'mushroom_type'             => $key,
            'mushroom_label'            => $profile['label'],
            'species_catalog'           => MushroomSpeciesCatalog::all(),
            'fruiting_locked'           => $settings->fruiting_started_at !== null,
            'incubation_targets'        => [
                'temp_min' => $profile['incubation_temp_min'] ?? null,
                'temp_max' => $profile['incubation_temp_max'] ?? null,
                'hum_min'  => $profile['incubation_hum_min'] ?? null,
                'hum_max'  => $profile['incubation_hum_max'] ?? null,
            ],
            'targets'                   => [
                'temp_min' => $effectiveTempMin,
                'temp_max' => $effectiveTempMax,
                'hum_min'  => $effectiveHumMin,
                'hum_max'  => $effectiveHumMax,
                'species_default_temp_min' => (float) $profile['temp_min'],
                'species_default_temp_max' => (float) $profile['temp_max'],
                'species_default_hum_min'  => (float) $profile['hum_min'],
                'species_default_hum_max'  => (float) $profile['hum_max'],
                'has_custom_range'         => $settings->temp_min_override !== null || $settings->hum_min_override !== null,
            ],
            'incubation_started_at'     => $settings->incubation_started_at?->toIso8601String(),
            'incubation_prediction'     => $incubationPred,
            'fruiting_started_at'       => $settings->fruiting_started_at?->toIso8601String(),
            'fruiting_start_prediction' => $fruitingStartPred,
            'prediction'                => $harvestPred,
            'weather_forecast'          => $weatherForecast,
            'environment'               => $env,
            'sensor_check'              => $sensorCheck,
            'forecast_summary'          => [
                'active_phase'                  => $activePhase,
                'growth_progress_percent'       => $growthProgress,
                'prediction_confidence_percent' => $confidenceScore,
                'forecast_accuracy_percent'     => $forecastAccuracyPct,
                'daily_growth_velocity'         => $dailyVelocity,
                'forecast_margin_days'          => $speciesForecast['forecast_margin_days'] ?? 0.45,
                'historical_batches'            => $speciesForecast['historical_batches'] ?? 0,
                'temp_efficiency_percent'       => $tempEfficiency,
                'hum_efficiency_percent'        => $humEfficiency,
                'climate_efficiency_percent'    => $envEfficiency,
                'weather_api_connected'         => (bool) ($weatherForecast['connected'] ?? false),
            ],
            'latest'                    => $latest ? [
                'temperature' => $latest->temperature !== null ? (float) $latest->temperature : null,
                'humidity'    => $latest->humidity !== null ? (float) $latest->humidity : null,
                'recorded_at' => $latest->recorded_at?->toIso8601String(),
            ] : null,
        ]);
    }

    public function update(Request $request): JsonResponse
    {
        $validKeys = implode(',', MushroomSpeciesCatalog::keys());
        $validated = $request->validate([
            'mushroom_type'         => 'sometimes|string|in:' . $validKeys,
            'incubation_started_at' => 'nullable|date',
            'fruiting_started_at'   => 'nullable|date',
            'clear_incubation'      => 'sometimes|boolean',
            'clear_fruiting'        => 'sometimes|boolean',
            'temp_min_override'     => 'nullable|numeric|between:5,50',
            'temp_max_override'     => 'nullable|numeric|between:5,50',
            'hum_min_override'      => 'nullable|numeric|between:20,100',
            'hum_max_override'      => 'nullable|numeric|between:20,100',
            'reset_ranges'          => 'sometimes|boolean',
        ]);

        $settings = GrowSetting::singleton();

        if (array_key_exists('mushroom_type', $validated)) {
            $settings->mushroom_type = $validated['mushroom_type'];
        }

        // Once in Fruiting Phase, block switching back to Incubation unless fruiting cycle is explicitly ended
        if (!empty($validated['clear_fruiting'])) {
            $settings->fruiting_started_at = null;
        } elseif (array_key_exists('fruiting_started_at', $validated)) {
            $settings->fruiting_started_at = $validated['fruiting_started_at']
                ? Carbon::parse($validated['fruiting_started_at'])
                : null;
        }

        if (!empty($validated['clear_incubation'])) {
            $settings->incubation_started_at = null;
        } elseif (array_key_exists('incubation_started_at', $validated) && !$settings->fruiting_started_at) {
            $settings->incubation_started_at = $validated['incubation_started_at']
                ? Carbon::parse($validated['incubation_started_at'])
                : null;
        }

        if (!empty($validated['reset_ranges'])) {
            $settings->temp_min_override = null;
            $settings->temp_max_override = null;
            $settings->hum_min_override  = null;
            $settings->hum_max_override  = null;
        } else {
            foreach (['temp_min_override', 'temp_max_override', 'hum_min_override', 'hum_max_override'] as $field) {
                if (array_key_exists($field, $validated)) {
                    $settings->{$field} = $validated[$field] !== null && $validated[$field] !== ''
                        ? (float) $validated[$field]
                        : null;
                }
            }
        }

        $settings->save();

        return $this->show();
    }

    /**
     * @param array<string, mixed> $profile
     * @return array{status: string, messages: list<string>}
     */
    private function environmentStatus(?SensorData $latest, array $profile): array
    {
        if ($latest === null) {
            return ['status' => 'unknown', 'messages' => ['No sensor readings yet.']];
        }

        $messages = [];
        $t = $latest->temperature !== null ? (float) $latest->temperature : null;
        $h = $latest->humidity !== null ? (float) $latest->humidity : null;

        $tOk = $t !== null && $t >= $profile['temp_min'] && $t <= $profile['temp_max'];
        $hOk = $h !== null && $h >= $profile['hum_min'] && $h <= $profile['hum_max'];

        if ($t === null) {
            $messages[] = 'Temperature unavailable.';
        } elseif ($t < $profile['temp_min']) {
            $messages[] = sprintf('Temperature low (%.1f °C; target %.0f–%.0f °C).', $t, $profile['temp_min'], $profile['temp_max']);
        } elseif ($t > $profile['temp_max']) {
            $messages[] = sprintf('Temperature high (%.1f °C; target %.0f–%.0f °C).', $t, $profile['temp_min'], $profile['temp_max']);
        }

        if ($h === null) {
            $messages[] = 'Humidity unavailable.';
        } elseif ($h < $profile['hum_min']) {
            $messages[] = sprintf('Humidity low (%.0f%%; target %.0f–%.0f%%).', $h, $profile['hum_min'], $profile['hum_max']);
        } elseif ($h > $profile['hum_max']) {
            $messages[] = sprintf('Humidity high (%.0f%%; target %.0f–%.0f%%).', $h, $profile['hum_min'], $profile['hum_max']);
        }

        if ($tOk && $hOk) {
            return ['status' => 'in_range', 'messages' => ['Within target range for ' . $profile['label'] . '.']];
        }

        return ['status' => count($messages) ? 'attention' : 'unknown', 'messages' => $messages];
    }

    /** On-demand API Predictive Harvest Forecast endpoint. */
    public function getHarvestPrediction(Request $request): JsonResponse
    {
        $settings = GrowSetting::singleton();
        $mushroomKey = $request->query('mushroom_type', $settings->mushroom_type);
        if (!MushroomSpeciesCatalog::isValidKey($mushroomKey)) {
            $mushroomKey = MushroomSpeciesCatalog::defaultKey();
        }

        $fruitingStartedAt = null;
        if ($request->has('fruiting_started_at')) {
            $fruitingStartedAt = Carbon::parse($request->query('fruiting_started_at'));
        } elseif ($settings->fruiting_started_at) {
            $fruitingStartedAt = $settings->fruiting_started_at;
        }

        if (!$fruitingStartedAt) {
            return response()->json([
                'success'    => false,
                'message'    => 'Fruiting start date not set.',
                'prediction' => null,
            ]);
        }

        $boxId = $request->query('box_id');
        $flushNumber = max(1, (int) $request->query('flush_number', 1));
        $substrateWeight = $request->has('substrate_weight_grams') ? (float) $request->query('substrate_weight_grams') : null;

        $prediction = PredictiveAnalysisService::predict(
            $fruitingStartedAt,
            $mushroomKey,
            $boxId,
            $flushNumber,
            $substrateWeight
        );

        return response()->json([
            'success'    => true,
            'prediction' => $prediction,
        ]);
    }

    /** API Predictive Analysis & Live External Weather Forecast Metadata. */
    public function getPredictiveAnalysis(Request $request): JsonResponse
    {
        $forceRefresh = $request->has('refresh') && $request->boolean('refresh');
        if ($forceRefresh) {
            PredictiveAnalysisService::clearCache();
        }

        $weatherForecast = PredictiveAnalysisService::fetchWeatherForecast($forceRefresh);
        $speciesProfiles = [];
        foreach (MushroomSpeciesCatalog::keys() as $sKey) {
            $speciesProfiles[$sKey] = PredictiveAnalysisService::analyzeSpecies($sKey);
        }

        return response()->json([
            'success'                  => true,
            'species_profiles'         => $speciesProfiles,
            'weather_forecast'         => $weatherForecast,
            'base_growth_temp_celsius' => PredictiveAnalysisService::BASE_GROWTH_TEMP_CELSIUS,
            'description'              => 'Multi-Source API Predictive Analysis (Open-Meteo 7-Day Weather Forecast API + Chamber Sensors + Historical Harvest Analytics)',
        ]);
    }
}
