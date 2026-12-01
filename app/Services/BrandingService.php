<?php

namespace App\Services;

use App\Models\SystemSetting;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Schema;

class BrandingService
{
    private const CACHE_KEY = 'kabutech_system_branding_v1';

    public const PRESETS = [
        'emerald' => [
            'label'        => 'Emerald Farm (Default)',
            'primary'      => '#10b981',
            'primary_dark' => '#059669',
            'accent'       => '#34d399',
            'rgb'          => '16, 185, 129',
        ],
        'forest' => [
            'label'        => 'Forest Canopy',
            'primary'      => '#16a34a',
            'primary_dark' => '#15803d',
            'accent'       => '#4ade80',
            'rgb'          => '22, 163, 74',
        ],
        'ocean' => [
            'label'        => 'Ocean Breeze',
            'primary'      => '#0284c7',
            'primary_dark' => '#0369a1',
            'accent'       => '#38bdf8',
            'rgb'          => '2, 132, 199',
        ],
        'amber' => [
            'label'        => 'Golden Harvest',
            'primary'      => '#d97706',
            'primary_dark' => '#b45309',
            'accent'       => '#fbbf24',
            'rgb'          => '217, 119, 6',
        ],
        'violet' => [
            'label'        => 'Royal Spore',
            'primary'      => '#7c3aed',
            'primary_dark' => '#6d28d9',
            'accent'       => '#a78bfa',
            'rgb'          => '124, 58, 237',
        ],
    ];

    /**
     * Get global branding settings (theme color, default mode, farm name, logo).
     *
     * @return array<string, mixed>
     */
    public static function get(string $baseUrl = ''): array
    {
        $raw = Cache::remember(self::CACHE_KEY, 600, function () {
            try {
                if (!Schema::hasTable('system_settings')) {
                    return [];
                }
                return SystemSetting::whereIn('key', [
                    'brand_name',
                    'theme_preset',
                    'theme_custom_hex',
                    'default_theme_mode',
                    'custom_logo_data',
                ])->pluck('value', 'key')->all();
            } catch (\Throwable $e) {
                return [];
            }
        });

        $brandName   = !empty($raw['brand_name']) ? (string) $raw['brand_name'] : "Fiona's Mushroom Farm";
        $presetKey   = !empty($raw['theme_preset']) && isset(self::PRESETS[$raw['theme_preset']])
            ? (string) $raw['theme_preset']
            : 'emerald';
        $customHex   = !empty($raw['theme_custom_hex']) && preg_match('/^#[0-9a-fA-F]{6}$/', (string) $raw['theme_custom_hex'])
            ? strtolower((string) $raw['theme_custom_hex'])
            : null;
        $modeRaw     = (string) ($raw['default_theme_mode'] ?? 'dark');
        $defaultMode = in_array($modeRaw, ['light', 'dark'], true) ? $modeRaw : 'dark';

        $preset = self::PRESETS[$presetKey];
        $primaryHex     = $customHex ?: $preset['primary'];
        $primaryDarkHex = $customHex ? self::darkenHex($customHex, 18) : $preset['primary_dark'];
        $accentHex      = $customHex ?: $preset['accent'];
        $rgb            = $customHex ? self::hexToRgbString($customHex) : $preset['rgb'];

        $defaultLogo = rtrim($baseUrl, '/') . '/images/mushroom-logo.jpg';
        $logoUrl     = !empty($raw['custom_logo_data']) ? (string) $raw['custom_logo_data'] : $defaultLogo;

        return [
            'brand_name'         => $brandName,
            'theme_preset'       => $presetKey,
            'theme_custom_hex'   => $customHex ?? '',
            'default_theme_mode' => $defaultMode,
            'primary_hex'        => $primaryHex,
            'primary_dark_hex'   => $primaryDarkHex,
            'accent_hex'         => $accentHex,
            'primary_rgb'        => $rgb,
            'logo_url'           => $logoUrl,
            'has_custom_logo'    => !empty($raw['custom_logo_data']),
            'presets'            => self::PRESETS,
        ];
    }

    public static function clearCache(): void
    {
        Cache::forget(self::CACHE_KEY);
    }

    private static function hexToRgbString(string $hex): string
    {
        $hex = ltrim($hex, '#');
        $r = hexdec(substr($hex, 0, 2));
        $g = hexdec(substr($hex, 2, 2));
        $b = hexdec(substr($hex, 4, 2));
        return "{$r}, {$g}, {$b}";
    }

    private static function darkenHex(string $hex, int $percent): string
    {
        $hex = ltrim($hex, '#');
        $factor = max(0.0, (100 - $percent) / 100.0);
        $r = (int) round(hexdec(substr($hex, 0, 2)) * $factor);
        $g = (int) round(hexdec(substr($hex, 2, 2)) * $factor);
        $b = (int) round(hexdec(substr($hex, 4, 2)) * $factor);
        return sprintf('#%02x%02x%02x', $r, $g, $b);
    }
}
