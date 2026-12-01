<?php

namespace App\Services;

use App\Models\MushroomType;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Schema;

/**
 * Dynamic Mushroom Species Catalog (combines built-in species with Admin-added mushroom types).
 */
final class MushroomSpeciesCatalog
{
    public const KEYS = [
        'oyster_white',
        'oyster_brown',
    ];

    public const LEGACY_ALIASES = [
        'oyster_mushroom' => 'oyster_white',
    ];

    private const CACHE_KEY = 'kabutech_mushroom_catalog_v1';

    /**
     * Built-in fallback species profiles.
     *
     * @return array<string, array<string, mixed>>
     */
    public static function builtins(): array
    {
        return [
            'oyster_white' => [
                'id'                  => null,
                'key'                 => 'oyster_white',
                'label'               => 'White Oyster Mushroom',
                'incubation_temp_min' => 24.0,
                'incubation_temp_max' => 27.0,
                'incubation_hum_min'  => 60.0,
                'incubation_hum_max'  => 75.0,
                'temp_min'            => 15.0,
                'temp_max'            => 24.0,
                'hum_min'             => 80.0,
                'hum_max'             => 95.0,
                'incubation_days_min' => 10,
                'incubation_days_max' => 21,
                'pin_days_min'        => 3,
                'pin_days_max'        => 10,
                'harvest_days_min'    => 5,
                'harvest_days_max'    => 14,
                'is_system'           => true,
            ],
            'oyster_brown' => [
                'id'                  => null,
                'key'                 => 'oyster_brown',
                'label'               => 'Brown Oyster Mushroom',
                'incubation_temp_min' => 25.0,
                'incubation_temp_max' => 30.0,
                'incubation_hum_min'  => 65.0,
                'incubation_hum_max'  => 80.0,
                'temp_min'            => 22.0,
                'temp_max'            => 30.0,
                'hum_min'             => 85.0,
                'hum_max'             => 95.0,
                'incubation_days_min' => 14,
                'incubation_days_max' => 28,
                'pin_days_min'        => 4,
                'pin_days_max'        => 10,
                'harvest_days_min'    => 5,
                'harvest_days_max'    => 12,
                'is_system'           => true,
            ],
        ];
    }

    /**
     * All active mushroom profiles (built-ins merged with non-archived DB mushroom_types).
     *
     * @return array<string, array<string, mixed>>
     */
    public static function all(): array
    {
        return Cache::remember(self::CACHE_KEY, 600, function () {
            $catalog = self::builtins();

            try {
                if (Schema::hasTable('mushroom_types')) {
                    $rows = MushroomType::orderBy('id')->get();
                    if ($rows->count() > 0) {
                        $dbCatalog = [];
                        foreach ($rows as $row) {
                            $dbCatalog[$row->key] = [
                                'id'                  => $row->id,
                                'key'                 => $row->key,
                                'label'               => $row->label,
                                'incubation_temp_min' => (float) $row->incubation_temp_min,
                                'incubation_temp_max' => (float) $row->incubation_temp_max,
                                'incubation_hum_min'  => (float) $row->incubation_hum_min,
                                'incubation_hum_max'  => (float) $row->incubation_hum_max,
                                'temp_min'            => (float) $row->temp_min,
                                'temp_max'            => (float) $row->temp_max,
                                'hum_min'             => (float) $row->hum_min,
                                'hum_max'             => (float) $row->hum_max,
                                'incubation_days_min' => (int) $row->incubation_days_min,
                                'incubation_days_max' => (int) $row->incubation_days_max,
                                'pin_days_min'        => (int) $row->pin_days_min,
                                'pin_days_max'        => (int) $row->pin_days_max,
                                'harvest_days_min'    => (int) $row->harvest_days_min,
                                'harvest_days_max'    => (int) $row->harvest_days_max,
                                'is_system'           => (bool) $row->is_system,
                            ];
                        }
                        return $dbCatalog;
                    }
                }
            } catch (\Throwable $e) {
                // Fallback to built-ins if DB is not yet migrated
            }

            return $catalog;
        });
    }

    /**
     * @return list<string>
     */
    public static function keys(): array
    {
        return array_keys(self::all());
    }

    public static function clearCache(): void
    {
        Cache::forget(self::CACHE_KEY);
    }

    public static function normalizeKey(?string $key): string
    {
        $key = (string) $key;
        $key = self::LEGACY_ALIASES[$key] ?? $key;

        return self::isValidKey($key) ? $key : self::defaultKey();
    }

    public static function profile(?string $key): ?array
    {
        if ($key === null || $key === '') {
            return null;
        }
        $key = self::LEGACY_ALIASES[$key] ?? $key;

        return self::all()[$key] ?? null;
    }

    public static function defaultKey(): string
    {
        $keys = self::keys();
        return in_array('oyster_white', $keys, true) ? 'oyster_white' : ($keys[0] ?? 'oyster_white');
    }

    public static function isValidKey(?string $key): bool
    {
        if ($key === null || $key === '') {
            return false;
        }
        $key = self::LEGACY_ALIASES[$key] ?? $key;
        return array_key_exists($key, self::all());
    }

    /**
     * Format box/greenhouse ID strictly as Greenhouse A, Greenhouse B, or Greenhouse C.
     */
    public static function greenhouseLabel(?string $boxId): string
    {
        $clean = strtolower(trim((string) $boxId));
        return match ($clean) {
            'box_a', 'incubator_a', 'a', '' => 'Greenhouse A',
            'box_b', 'incubator_b', 'b'     => 'Greenhouse B',
            'box_c', 'incubator_c', 'c'     => 'Greenhouse C',
            default                         => 'Greenhouse ' . strtoupper(str_replace(['box_', 'incubator_', '_'], ['', '', ' '], $clean)),
        };
    }

    public static function greenhouseCode(?string $boxId): string
    {
        $clean = strtolower(trim((string) $boxId));
        return match ($clean) {
            'box_a', 'incubator_a', 'a', '' => 'A',
            'box_b', 'incubator_b', 'b'     => 'B',
            'box_c', 'incubator_c', 'c'     => 'C',
            default                         => strtoupper(str_replace(['box_', 'incubator_', '_'], '', $clean)),
        };
    }
}
