<?php

namespace App\Http\Controllers;

use App\Models\HarvestLog;
use App\Models\SensorData;
use App\Models\User;
use App\Services\MushroomSpeciesCatalog;
use App\Services\PredictiveAnalysisService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class HarvestController extends Controller
{
    /** Get all harvest logs + summary statistics + distinct farmer list */
    public function index(): JsonResponse
    {
        $logs = HarvestLog::orderBy('harvested_at', 'desc')->orderBy('id', 'desc')->get();

        $totalWeightGrams = $logs->sum('weight_grams');
        $totalWeightKg    = round($totalWeightGrams / 1000, 2);
        $totalFlushes     = $logs->count();

        $logsWithBe = $logs->whereNotNull('biological_efficiency');
        $avgBe      = $logsWithBe->count() > 0 ? round($logsWithBe->avg('biological_efficiency'), 1) : 0;

        $speciesBreakdown = $logs->groupBy('mushroom_type')->map(function ($group) {
            return [
                'total_weight_grams' => $group->sum('weight_grams'),
                'total_weight_kg'    => round($group->sum('weight_grams') / 1000, 2),
                'harvest_count'      => $group->count(),
            ];
        });

        $loggedFarmers = $logs->pluck('farmer_name')->filter()->unique()->values()->all();
        $accountNames  = User::pluck('name')->filter()->unique()->values()->all();
        $farmersList   = array_values(array_unique(array_merge($loggedFarmers, $accountNames)));
        sort($farmersList);

        return response()->json([
            'success' => true,
            'farmers' => $farmersList,
            'summary' => [
                'total_weight_grams' => $totalWeightGrams,
                'total_weight_kg'    => $totalWeightKg,
                'total_flushes'      => $totalFlushes,
                'avg_be_percentage'  => $avgBe,
                'species_breakdown'  => $speciesBreakdown,
            ],
            'logs' => $logs->map(function ($log) {
                $speciesKey = $log->mushroom_type ?? MushroomSpeciesCatalog::defaultKey();
                $profile = MushroomSpeciesCatalog::profile($speciesKey)
                    ?? MushroomSpeciesCatalog::profile(MushroomSpeciesCatalog::defaultKey());

                $tempMin = $profile ? (float) $profile['temp_min'] : 20.0;
                $tempMax = $profile ? (float) $profile['temp_max'] : 26.0;
                $humMin  = $profile ? (float) $profile['hum_min'] : 80.0;
                $humMax  = $profile ? (float) $profile['hum_max'] : 95.0;

                $observedTemp = $log->temperature !== null ? round((float) $log->temperature, 1) : null;
                $observedHum  = $log->humidity !== null ? round((float) $log->humidity, 1) : null;

                $climateStatus = 'optimal';
                $climateNote   = 'Optimal';
                if ($observedTemp !== null && ($observedTemp < $tempMin || $observedTemp > $tempMax)) {
                    $climateStatus = 'suboptimal';
                    $climateNote   = ($observedTemp < $tempMin) ? "Cool ({$observedTemp}°C)" : "Warm ({$observedTemp}°C)";
                } elseif ($observedHum !== null && $observedHum < $humMin) {
                    $climateStatus = 'suboptimal';
                    $climateNote   = "Low Humidity ({$observedHum}%)";
                }

                $boxId = BoxSettingController::normalizeBoxId($log->incubator);

                return [
                    'id'                       => $log->id,
                    'batch_id'                 => $log->batch_id,
                    'batch_name'               => $log->batch_name,
                    'mushroom_type'            => $speciesKey,
                    'species_label'            => $profile['label'] ?? $speciesKey,
                    'incubator'                => $boxId,
                    'greenhouse_code'          => MushroomSpeciesCatalog::greenhouseCode($boxId),
                    'greenhouse_label'         => MushroomSpeciesCatalog::greenhouseLabel($boxId),
                    'farmer_name'              => $log->farmer_name ?: 'Farm Grower',
                    'flush_number'             => $log->flush_number,
                    'weight_grams'             => $log->weight_grams,
                    'weight_kg'                => round($log->weight_grams / 1000, 2),
                    'substrate_weight_grams'   => $log->substrate_weight_grams,
                    'biological_efficiency'    => $log->biological_efficiency,
                    'temperature'              => $observedTemp,
                    'humidity'                 => $observedHum,
                    'best_temp_min'            => $tempMin,
                    'best_temp_max'            => $tempMax,
                    'best_hum_min'             => $humMin,
                    'best_hum_max'             => $humMax,
                    'best_temp_label'          => "{$tempMin}–{$tempMax} °C",
                    'best_hum_label'           => "{$humMin}–{$humMax} %",
                    'climate_status'           => $climateStatus,
                    'climate_note'             => $climateNote,
                    'quality'                  => $log->quality ?? 'Klase A (Grade A)',
                    'notes'                    => $log->notes,
                    'harvested_at'             => $log->harvested_at ? $log->harvested_at->toIso8601String() : null,
                    'harvested_date_formatted' => $log->harvested_at ? $log->harvested_at->format('M d, Y') : null,
                ];
            }),
        ]);
    }

    /** Record a new harvest entry (tracks Farmer Name & Greenhouse A/B/C) */
    public function store(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'batch_id'               => 'nullable|string|max:64',
            'batch_name'             => 'required|string|max:128',
            'mushroom_type'          => 'required|string|max:64',
            'incubator'              => 'nullable|string|max:32',
            'farmer_name'            => 'nullable|string|max:128',
            'flush_number'           => 'required|integer|min:1|max:20',
            'weight_grams'           => 'required|numeric|min:0.1',
            'substrate_weight_grams' => 'nullable|numeric|min:0',
            'temperature'            => 'nullable|numeric|min:0|max:60',
            'humidity'               => 'nullable|numeric|min:0|max:100',
            'quality'                => 'nullable|string|max:32',
            'notes'                  => 'nullable|string|max:1000',
            'harvested_at'           => 'nullable|date',
        ]);

        $weightGrams    = (float) $validated['weight_grams'];
        $substrateGrams = isset($validated['substrate_weight_grams']) && $validated['substrate_weight_grams'] > 0
            ? (float) $validated['substrate_weight_grams']
            : null;

        $bePercentage = null;
        if ($substrateGrams && $substrateGrams > 0) {
            $bePercentage = round(($weightGrams / $substrateGrams) * 100, 2);
        }

        $temp = isset($validated['temperature']) && $validated['temperature'] !== ''
            ? (float) $validated['temperature']
            : null;
        $hum  = isset($validated['humidity']) && $validated['humidity'] !== ''
            ? (float) $validated['humidity']
            : null;

        if ($temp === null || $hum === null) {
            $recentSensor = SensorData::latest('recorded_at')->first();
            if ($recentSensor) {
                if ($temp === null && $recentSensor->temperature !== null) {
                    $temp = round((float) $recentSensor->temperature, 1);
                }
                if ($hum === null && $recentSensor->humidity !== null) {
                    $hum = round((float) $recentSensor->humidity, 1);
                }
            }
        }

        $currentUser = auth('web')->user() ?? auth('admin')->user();
        $farmerName  = !empty($validated['farmer_name'])
            ? trim($validated['farmer_name'])
            : ($currentUser?->name ?? 'Farm Grower');

        $boxId = BoxSettingController::normalizeBoxId($validated['incubator'] ?? 'box_a');

        $log = HarvestLog::create([
            'batch_id'               => $validated['batch_id'] ?? ('ANI-' . strtoupper(substr(uniqid(), -5))),
            'batch_name'             => $validated['batch_name'],
            'mushroom_type'          => MushroomSpeciesCatalog::normalizeKey($validated['mushroom_type']),
            'incubator'              => $boxId,
            'farmer_name'            => $farmerName,
            'user_id'                => auth('web')->id(),
            'flush_number'           => $validated['flush_number'],
            'weight_grams'           => $weightGrams,
            'substrate_weight_grams' => $substrateGrams,
            'biological_efficiency'  => $bePercentage,
            'temperature'            => $temp,
            'humidity'               => $hum,
            'quality'                => $validated['quality'] ?? 'Klase A (Grade A)',
            'notes'                  => $validated['notes'] ?? null,
            'harvested_at'           => isset($validated['harvested_at']) ? $validated['harvested_at'] : now(),
        ]);

        PredictiveAnalysisService::clearCache();

        return response()->json([
            'success' => true,
            'message' => 'Ani (harvest entry) recorded successfully!',
            'data'    => $log,
        ], 201);
    }

    /** Soft-archive a harvest log entry (replaces hard delete) */
    public function destroy($id): JsonResponse
    {
        $log = HarvestLog::find($id);
        if (! $log) {
            return response()->json(['success' => false, 'message' => 'Harvest entry not found'], 404);
        }

        $log->delete();
        PredictiveAnalysisService::clearCache();

        return response()->json(['success' => true, 'message' => 'Harvest entry moved to Archive']);
    }
}
