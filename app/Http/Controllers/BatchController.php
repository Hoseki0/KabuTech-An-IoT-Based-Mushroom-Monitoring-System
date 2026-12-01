<?php

namespace App\Http\Controllers;

use App\Models\Batch;
use App\Models\BoxSetting;
use App\Services\MushroomSpeciesCatalog;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class BatchController extends Controller
{
    /** List active and recent substrate batches */
    public function index(Request $request): JsonResponse
    {
        $status = $request->query('status', 'active');
        $query = Batch::orderBy('created_at', 'desc');

        if ($status !== 'all') {
            $query->where('status', $status);
        }

        $batches = $query->get()->map(function ($batch) {
            $daysInStage = 0;
            if ($batch->stage === 'inoculation' && $batch->inoculation_date) {
                $daysInStage = now()->diffInDays($batch->inoculation_date);
            } elseif ($batch->stage === 'fruiting' && $batch->fruiting_start_date) {
                $daysInStage = now()->diffInDays($batch->fruiting_start_date);
            } else {
                $daysInStage = now()->diffInDays($batch->created_at);
            }

            $boxId = BoxSettingController::normalizeBoxId($batch->box_id);

            return [
                'id'                    => $batch->id,
                'batch_code'            => $batch->batch_code,
                'box_id'                => $boxId,
                'greenhouse_code'       => MushroomSpeciesCatalog::greenhouseCode($boxId),
                'greenhouse_label'      => MushroomSpeciesCatalog::greenhouseLabel($boxId),
                'mushroom_type'         => $batch->mushroom_type,
                'mushroom_label'        => MushroomSpeciesCatalog::profile($batch->mushroom_type)['label'] ?? $batch->mushroom_type,
                'stage'                 => $batch->stage,
                'fruiting_locked'       => $batch->stage === 'fruiting',
                'bag_count'             => $batch->bag_count,
                'inoculation_date'      => $batch->inoculation_date ? $batch->inoculation_date->toDateString() : null,
                'fruiting_start_date'   => $batch->fruiting_start_date ? $batch->fruiting_start_date->toDateString() : null,
                'expected_harvest_date' => $batch->expected_harvest_date ? $batch->expected_harvest_date->toDateString() : null,
                'notes'                 => $batch->notes,
                'status'                => $batch->status,
                'days_in_stage'         => $daysInStage,
            ];
        });

        return response()->json(['success' => true, 'data' => $batches]);
    }

    /** Create a new batch */
    public function store(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'batch_code'            => 'required|string|max:64|unique:batches,batch_code',
            'box_id'                => 'nullable|string|max:32',
            'mushroom_type'         => 'required|string|max:64',
            'stage'                 => 'required|string|in:inoculation,incubation,fruiting,spent',
            'bag_count'             => 'required|integer|min:1|max:5',
            'inoculation_date'      => 'nullable|date',
            'fruiting_start_date'   => 'nullable|date',
            'expected_harvest_date' => 'nullable|date',
            'notes'                 => 'nullable|string',
        ]);

        $boxId = BoxSettingController::normalizeBoxId($validated['box_id'] ?? 'box_a');
        $speciesKey = MushroomSpeciesCatalog::normalizeKey($validated['mushroom_type']);

        $batch = Batch::create([
            'batch_code'            => $validated['batch_code'],
            'box_id'                => $boxId,
            'mushroom_type'         => $speciesKey,
            'stage'                 => $validated['stage'],
            'bag_count'             => $validated['bag_count'],
            'inoculation_date'      => $validated['inoculation_date'] ?? now()->toDateString(),
            'fruiting_start_date'   => $validated['stage'] === 'fruiting'
                ? ($validated['fruiting_start_date'] ?? now()->toDateString())
                : ($validated['fruiting_start_date'] ?? null),
            'expected_harvest_date' => $validated['expected_harvest_date'] ?? null,
            'notes'                 => $validated['notes'] ?? null,
            'status'                => 'active',
        ]);

        if ($validated['stage'] === 'fruiting') {
            $this->lockGreenhouseIntoFruiting($boxId, $speciesKey);
        }

        return response()->json(['success' => true, 'message' => 'Fruiting bag batch registered successfully', 'data' => $batch], 201);
    }

    /** Update batch details or growth stage (locks stage once Fruiting Phase starts) */
    public function update(Request $request, $id): JsonResponse
    {
        $batch = Batch::find($id);
        if (!$batch) {
            return response()->json(['success' => false, 'message' => 'Batch not found'], 404);
        }

        $validated = $request->validate([
            'box_id'                => 'nullable|string|max:32',
            'mushroom_type'         => 'nullable|string|max:64',
            'stage'                 => 'nullable|string|in:inoculation,incubation,fruiting,spent',
            'bag_count'             => 'nullable|integer|min:1|max:5',
            'inoculation_date'      => 'nullable|date',
            'fruiting_start_date'   => 'nullable|date',
            'expected_harvest_date' => 'nullable|date',
            'notes'                 => 'nullable|string',
            'status'                => 'nullable|string|in:active,archived,completed',
        ]);

        // Enforce Fruiting Phase Lock: once in fruiting, cannot revert to inoculation/incubation
        if ($batch->stage === 'fruiting' && isset($validated['stage']) && in_array($validated['stage'], ['inoculation', 'incubation'], true)) {
            return response()->json([
                'success' => false,
                'message' => 'Growth phase is locked in Fruiting Phase and cannot revert to Incubation.',
            ], 422);
        }

        if (isset($validated['box_id'])) {
            $validated['box_id'] = BoxSettingController::normalizeBoxId($validated['box_id']);
        }
        if (isset($validated['stage']) && $validated['stage'] === 'fruiting' && !$batch->fruiting_start_date) {
            $validated['fruiting_start_date'] = now()->toDateString();
        }

        $batch->update(array_filter($validated, fn ($val) => $val !== null));

        if ($batch->stage === 'fruiting') {
            $this->lockGreenhouseIntoFruiting($batch->box_id, $batch->mushroom_type);
        }

        return response()->json(['success' => true, 'message' => 'Batch updated', 'data' => $batch]);
    }

    /** Soft-archive a batch (replaces permanent delete) */
    public function destroy($id): JsonResponse
    {
        $batch = Batch::find($id);
        if (!$batch) {
            return response()->json(['success' => false, 'message' => 'Batch not found'], 404);
        }

        $batch->update(['status' => 'archived']);
        $batch->delete();

        return response()->json(['success' => true, 'message' => 'Batch moved to Archive']);
    }

    private function lockGreenhouseIntoFruiting(string $boxId, string $speciesKey): void
    {
        $normalizedBox = BoxSettingController::normalizeBoxId($boxId);
        $profile = MushroomSpeciesCatalog::profile($speciesKey)
            ?? MushroomSpeciesCatalog::profile(MushroomSpeciesCatalog::defaultKey());

        BoxSetting::updateOrCreate(
            ['box_id' => $normalizedBox],
            [
                'name'            => BoxSettingController::DEFAULT_BOXES[$normalizedBox] ?? 'Greenhouse A',
                'mushroom_type'   => MushroomSpeciesCatalog::normalizeKey($speciesKey),
                'stage'           => 'fruiting',
                'fruiting_locked' => true,
                'temp_min'        => (float) $profile['temp_min'],
                'temp_max'        => (float) $profile['temp_max'],
                'hum_min'         => (float) $profile['hum_min'],
                'hum_max'         => (float) $profile['hum_max'],
            ]
        );
    }
}
