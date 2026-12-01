<?php

namespace App\Http\Controllers;

use App\Models\Batch;
use App\Models\BoxSetting;
use App\Services\MushroomSpeciesCatalog;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class BoxSettingController extends Controller
{
    public const DEFAULT_BOXES = [
        'box_a' => 'Greenhouse A',
        'box_b' => 'Greenhouse B',
        'box_c' => 'Greenhouse C',
    ];

    /** Get greenhouse configuration settings */
    public function index(): JsonResponse
    {
        $settings = BoxSetting::all()->keyBy('box_id');
        $fruitingBoxIds = Batch::where('status', 'active')
            ->where('stage', 'fruiting')
            ->pluck('box_id')
            ->map(fn ($id) => self::normalizeBoxId($id))
            ->unique()
            ->all();

        $result = [];

        foreach (self::DEFAULT_BOXES as $boxId => $defaultName) {
            if (isset($settings[$boxId])) {
                $row = $settings[$boxId];
                $speciesKey = MushroomSpeciesCatalog::normalizeKey($row->mushroom_type);
                $profile = MushroomSpeciesCatalog::profile($speciesKey)
                    ?? MushroomSpeciesCatalog::profile(MushroomSpeciesCatalog::defaultKey());

                $isFruiting = ($row->stage === 'fruiting') || $row->fruiting_locked || in_array($boxId, $fruitingBoxIds, true);
                $displayName = self::DEFAULT_BOXES[$boxId];

                $result[$boxId] = [
                    'box_id'          => $boxId,
                    'code'            => MushroomSpeciesCatalog::greenhouseCode($boxId),
                    'name'            => $displayName,
                    'mushroom_type'   => $speciesKey,
                    'stage'           => $isFruiting ? 'fruiting' : ($row->stage ?: 'incubation'),
                    'fruiting_locked' => $isFruiting,
                    'temp_min'        => $isFruiting ? (float) $profile['temp_min'] : (float) ($row->temp_min ?? $profile['incubation_temp_min']),
                    'temp_max'        => $isFruiting ? (float) $profile['temp_max'] : (float) ($row->temp_max ?? $profile['incubation_temp_max']),
                    'hum_min'         => $isFruiting ? (float) $profile['hum_min'] : (float) ($row->hum_min ?? $profile['incubation_hum_min']),
                    'hum_max'         => $isFruiting ? (float) $profile['hum_max'] : (float) ($row->hum_max ?? $profile['incubation_hum_max']),
                    'misting_mode'    => $row->misting_mode ?? 'auto',
                ];
            } else {
                $defaultKey = MushroomSpeciesCatalog::defaultKey();
                $profile = MushroomSpeciesCatalog::profile($defaultKey);
                $isFruiting = in_array($boxId, $fruitingBoxIds, true);

                $result[$boxId] = [
                    'box_id'          => $boxId,
                    'code'            => MushroomSpeciesCatalog::greenhouseCode($boxId),
                    'name'            => $defaultName,
                    'mushroom_type'   => $defaultKey,
                    'stage'           => $isFruiting ? 'fruiting' : 'incubation',
                    'fruiting_locked' => $isFruiting,
                    'temp_min'        => (float) ($isFruiting ? $profile['temp_min'] : $profile['incubation_temp_min']),
                    'temp_max'        => (float) ($isFruiting ? $profile['temp_max'] : $profile['incubation_temp_max']),
                    'hum_min'         => (float) ($isFruiting ? $profile['hum_min'] : $profile['incubation_hum_min']),
                    'hum_max'         => (float) ($isFruiting ? $profile['hum_max'] : $profile['incubation_hum_max']),
                    'misting_mode'    => 'auto',
                ];
            }
        }

        return response()->json(['success' => true, 'data' => $result]);
    }

    /** Save or update greenhouse settings (enforces Fruiting Phase Lock & automatic fruiting temp targets) */
    public function update(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'box_id'           => 'required|string|in:box_a,box_b,box_c,a,b,c',
            'name'             => 'nullable|string|max:128',
            'mushroom_type'    => 'nullable|string|max:64',
            'stage'            => 'nullable|string|in:incubation,fruiting',
            'reset_phase_lock' => 'nullable|boolean',
            'temp_min'         => 'nullable|numeric|between:0,60',
            'temp_max'         => 'nullable|numeric|between:0,60',
            'hum_min'          => 'nullable|numeric|between:0,100',
            'hum_max'          => 'nullable|numeric|between:0,100',
            'misting_mode'     => 'nullable|string|in:auto,manual',
        ]);

        $boxId = self::normalizeBoxId($validated['box_id']);
        $standardName = self::DEFAULT_BOXES[$boxId] ?? 'Greenhouse A';
        $speciesKey = MushroomSpeciesCatalog::normalizeKey($validated['mushroom_type'] ?? null);
        $profile = MushroomSpeciesCatalog::profile($speciesKey)
            ?? MushroomSpeciesCatalog::profile(MushroomSpeciesCatalog::defaultKey());

        $existing = BoxSetting::withTrashed()->where('box_id', $boxId)->first();
        if ($existing && $existing->trashed()) {
            $existing->restore();
        }

        $hasActiveFruitingBatch = Batch::where('status', 'active')
            ->where('box_id', $boxId)
            ->where('stage', 'fruiting')
            ->exists();

        $wantsReset = !empty($validated['reset_phase_lock']) && !$hasActiveFruitingBatch;
        $wasLockedInFruiting = !$wantsReset && (
            ($existing && ($existing->stage === 'fruiting' || $existing->fruiting_locked)) ||
            $hasActiveFruitingBatch
        );

        // Once in Fruiting Phase, lock stage to fruiting and base target temp/humidity on fruiting requirements
        $finalStage = ($wasLockedInFruiting || ($validated['stage'] ?? '') === 'fruiting')
            ? 'fruiting'
            : 'incubation';
        $fruitingLocked = ($finalStage === 'fruiting');

        if ($finalStage === 'fruiting') {
            $tempMin = (float) $profile['temp_min'];
            $tempMax = (float) $profile['temp_max'];
            $humMin  = (float) $profile['hum_min'];
            $humMax  = (float) $profile['hum_max'];
        } else {
            $tempMin = isset($validated['temp_min']) ? (float) $validated['temp_min'] : (float) $profile['incubation_temp_min'];
            $tempMax = isset($validated['temp_max']) ? (float) $validated['temp_max'] : (float) $profile['incubation_temp_max'];
            $humMin  = isset($validated['hum_min']) ? (float) $validated['hum_min'] : (float) $profile['incubation_hum_min'];
            $humMax  = isset($validated['hum_max']) ? (float) $validated['hum_max'] : (float) $profile['incubation_hum_max'];
        }

        $boxSetting = BoxSetting::updateOrCreate(
            ['box_id' => $boxId],
            [
                'name'            => $standardName,
                'mushroom_type'   => $speciesKey,
                'stage'           => $finalStage,
                'fruiting_locked' => $fruitingLocked,
                'temp_min'        => $tempMin,
                'temp_max'        => $tempMax,
                'hum_min'         => $humMin,
                'hum_max'         => $humMax,
                'misting_mode'    => $validated['misting_mode'] ?? 'auto',
            ]
        );

        return response()->json([
            'success' => true,
            'message' => $fruitingLocked
                ? "{$standardName} locked in Fruiting Phase ({$tempMin}–{$tempMax} °C target)."
                : "Settings updated for {$standardName}.",
            'data'    => $boxSetting,
        ]);
    }

    /** Archive a custom greenhouse box (default A, B, C are permanent) */
    public function destroy(string $boxId): JsonResponse
    {
        $normalized = self::normalizeBoxId($boxId);
        if (array_key_exists($normalized, self::DEFAULT_BOXES)) {
            return response()->json(['success' => false, 'message' => 'Greenhouses A, B, and C are core chambers and cannot be archived.'], 422);
        }

        $setting = BoxSetting::where('box_id', $boxId)->first();
        if ($setting) {
            $setting->delete();
        }

        return response()->json(['success' => true, 'message' => 'Greenhouse moved to Archive']);
    }

    public static function normalizeBoxId(?string $raw): string
    {
        $clean = strtolower(trim((string) $raw));
        return match ($clean) {
            'box_b', 'incubator_b', 'b' => 'box_b',
            'box_c', 'incubator_c', 'c' => 'box_c',
            default                     => 'box_a',
        };
    }
}
