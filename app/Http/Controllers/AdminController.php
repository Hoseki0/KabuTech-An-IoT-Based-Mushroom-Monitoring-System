<?php

namespace App\Http\Controllers;

use App\Models\Admin;
use App\Models\Batch;
use App\Models\BoxSetting;
use App\Models\CameraSnapshot;
use App\Models\GrowSetting;
use App\Models\HarvestLog;
use App\Models\MushroomType;
use App\Models\SensorData;
use App\Models\SystemSetting;
use App\Models\User;
use App\Services\BrandingService;
use App\Services\MushroomSpeciesCatalog;
use App\Services\PredictiveAnalysisService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;

class AdminController extends Controller
{
    public function index()
    {
        $base = rtrim(request()->getSchemeAndHttpHost() . request()->getBaseUrl(), '/');
        $users            = User::query()->orderBy('id')->paginate(20);
        $admins           = Admin::query()->orderBy('id')->get();
        $mushroomTypes    = MushroomType::query()->orderBy('id')->get();
        $harvestInventory = HarvestLog::orderBy('harvested_at', 'desc')->orderBy('id', 'desc')->get();
        $growSettings     = GrowSetting::singleton();
        $branding         = BrandingService::get($base);
        $speciesCatalog   = MushroomSpeciesCatalog::all();

        $whiteTotalGrams = (float) $harvestInventory->where('mushroom_type', 'oyster_white')->sum('weight_grams');
        $brownTotalGrams = (float) $harvestInventory->where('mushroom_type', 'oyster_brown')->sum('weight_grams');
        $otherTotalGrams = (float) $harvestInventory->whereNotIn('mushroom_type', ['oyster_white', 'oyster_brown'])->sum('weight_grams');
        $totalGrams      = (float) $harvestInventory->sum('weight_grams');

        $inventorySummary = [
            'white_grams' => round($whiteTotalGrams, 1),
            'white_kg'    => round($whiteTotalGrams / 1000, 2),
            'brown_grams' => round($brownTotalGrams, 1),
            'brown_kg'    => round($brownTotalGrams / 1000, 2),
            'other_grams' => round($otherTotalGrams, 1),
            'other_kg'    => round($otherTotalGrams / 1000, 2),
            'total_grams' => round($totalGrams, 1),
            'total_kg'    => round($totalGrams / 1000, 2),
            'count'       => $harvestInventory->count(),
        ];

        $archived = [
            'accounts'  => User::onlyTrashed()->orderBy('deleted_at', 'desc')->get(),
            'harvests'  => HarvestLog::onlyTrashed()->orderBy('deleted_at', 'desc')->get(),
            'batches'   => Batch::onlyTrashed()->orderBy('deleted_at', 'desc')->get(),
            'mushrooms' => MushroomType::onlyTrashed()->orderBy('deleted_at', 'desc')->get(),
            'boxes'     => BoxSetting::onlyTrashed()->orderBy('deleted_at', 'desc')->get(),
            'snapshots' => CameraSnapshot::onlyTrashed()->orderBy('deleted_at', 'desc')->get(),
        ];
        $archivedTotalCount = collect($archived)->sum(fn ($items) => $items->count());

        return view('admin.index', compact(
            'users',
            'admins',
            'mushroomTypes',
            'speciesCatalog',
            'harvestInventory',
            'inventorySummary',
            'growSettings',
            'branding',
            'archived',
            'archivedTotalCount'
        ));
    }

    /** Admin-only account creation */
    public function storeAccount(Request $request)
    {
        $validated = $request->validate([
            'name'     => 'required|string|max:255',
            'email'    => 'required|string|email|max:255|unique:users,email|unique:admins,email',
            'role'     => 'required|string|in:admin,farmer',
            'password' => 'required|string|min:6|max:128',
        ]);

        User::create([
            'name'        => $validated['name'],
            'email'       => $validated['email'],
            'role'        => $validated['role'],
            'password'    => Hash::make($validated['password']),
            'is_verified' => true,
            'is_active'   => true,
        ]);

        $roleLabel = $validated['role'] === 'admin' ? 'Admin' : 'Farmer';
        return back()->with('status', "Created {$roleLabel} account for \"{$validated['name']}\" ({$validated['email']}).");
    }

    /** Edit existing account details */
    public function updateAccount(Request $request, User $user)
    {
        $validated = $request->validate([
            'name'  => 'required|string|max:255',
            'email' => 'required|string|email|max:255|unique:users,email,' . $user->id,
            'role'  => 'required|string|in:admin,farmer',
        ]);

        $user->update([
            'name'        => $validated['name'],
            'email'       => $validated['email'],
            'role'        => $validated['role'],
            'is_verified' => true,
        ]);

        return back()->with('status', "Updated account details for \"{$user->name}\".");
    }

    /** Activate or deactivate an account */
    public function toggleActive(User $user)
    {
        $newState = ! $user->isActive();
        $user->update([
            'is_active'   => $newState,
            'is_verified' => $newState ? true : $user->is_verified,
        ]);

        $stateLabel = $newState ? 'activated' : 'deactivated';
        return back()->with('status', "Account \"{$user->name}\" has been {$stateLabel}.");
    }

    /** Reset an account's password */
    public function resetPassword(Request $request, User $user)
    {
        $validated = $request->validate([
            'new_password' => 'required|string|min:6|max:128',
        ]);

        $user->update([
            'password'    => Hash::make($validated['new_password']),
            'is_verified' => true,
            'is_active'   => true,
        ]);

        return back()->with('status', "Password reset successfully for \"{$user->name}\".");
    }

    /** Verify / unverify an account */
    public function verify(User $user)
    {
        $user->update(['is_verified' => ! $user->is_verified]);

        $label = $user->is_verified ? 'verified' : 'unverified';
        return back()->with('status', "Account \"{$user->name}\" has been {$label}.");
    }

    /** Archive an account (soft-delete instead of permanent delete) */
    public function destroyUser(User $user)
    {
        $name = $user->name;
        $user->delete();
        return back()->with('status', "Account \"{$name}\" moved to Archive.");
    }

    /** Public/authenticated JSON list of all active mushroom types */
    public function getMushroomTypes(): JsonResponse
    {
        return response()->json([
            'success' => true,
            'data'    => array_values(MushroomSpeciesCatalog::all()),
            'catalog' => MushroomSpeciesCatalog::all(),
        ]);
    }

    /** Add a new mushroom variety (supports both Admin form redirect and Dashboard AJAX JSON) */
    public function storeMushroomType(Request $request)
    {
        $validated = $request->validate([
            'label'               => 'required|string|max:120',
            'temp_min'            => 'required|numeric|between:5,45',
            'temp_max'            => 'required|numeric|between:5,45|gte:temp_min',
            'hum_min'             => 'required|numeric|between:30,100',
            'hum_max'             => 'required|numeric|between:30,100|gte:hum_min',
            'incubation_temp_min' => 'nullable|numeric|between:5,45',
            'incubation_temp_max' => 'nullable|numeric|between:5,45',
            'harvest_days_min'    => 'nullable|integer|min:2|max:45',
            'harvest_days_max'    => 'nullable|integer|min:3|max:60',
        ]);

        $baseKey = Str::slug($validated['label'], '_');
        if ($baseKey === '') {
            $baseKey = 'mushroom_' . strtolower(Str::random(5));
        }
        $key = $baseKey;
        $suffix = 2;
        while (MushroomType::withTrashed()->where('key', $key)->exists()) {
            $key = $baseKey . '_' . $suffix++;
        }

        $incTempMin = isset($validated['incubation_temp_min']) ? (float) $validated['incubation_temp_min'] : max(20.0, (float) $validated['temp_min'] + 2.0);
        $incTempMax = isset($validated['incubation_temp_max']) ? (float) $validated['incubation_temp_max'] : min(32.0, (float) $validated['temp_max'] + 2.0);

        $created = MushroomType::create([
            'key'                 => $key,
            'label'               => trim($validated['label']),
            'incubation_temp_min' => $incTempMin,
            'incubation_temp_max' => max($incTempMin, $incTempMax),
            'incubation_hum_min'  => 65.0,
            'incubation_hum_max'  => 80.0,
            'temp_min'            => (float) $validated['temp_min'],
            'temp_max'            => (float) $validated['temp_max'],
            'hum_min'             => (float) $validated['hum_min'],
            'hum_max'             => (float) $validated['hum_max'],
            'incubation_days_min' => 12,
            'incubation_days_max' => 22,
            'pin_days_min'        => 3,
            'pin_days_max'        => 8,
            'harvest_days_min'    => (int) ($validated['harvest_days_min'] ?? 5),
            'harvest_days_max'    => (int) ($validated['harvest_days_max'] ?? 10),
            'is_system'           => false,
        ]);

        MushroomSpeciesCatalog::clearCache();
        PredictiveAnalysisService::clearCache();

        if ($request->expectsJson()) {
            return response()->json([
                'success' => true,
                'message' => "Added mushroom variety \"{$created->label}\".",
                'data'    => $created,
                'catalog' => MushroomSpeciesCatalog::all(),
            ], 201);
        }

        return back()->with('status', "Added mushroom variety \"{$created->label}\" ({$created->temp_min}–{$created->temp_max} °C, {$created->hum_min}–{$created->hum_max}% RH).");
    }

    /** Archive a custom mushroom variety */
    public function archiveMushroomType(Request $request, string $id)
    {
        $type = MushroomType::find($id);
        if (! $type) {
            if ($request->expectsJson()) {
                return response()->json(['success' => false, 'message' => 'Mushroom type not found.'], 404);
            }
            return back()->withErrors(['mushroom' => 'Mushroom variety not found.']);
        }

        if ($type->is_system) {
            if ($request->expectsJson()) {
                return response()->json(['success' => false, 'message' => 'Default mushroom varieties cannot be archived.'], 422);
            }
            return back()->withErrors(['mushroom' => 'Default mushroom varieties cannot be archived.']);
        }

        $label = $type->label;
        $type->delete();
        MushroomSpeciesCatalog::clearCache();
        PredictiveAnalysisService::clearCache();

        if ($request->expectsJson()) {
            return response()->json(['success' => true, 'message' => "Archived \"{$label}\"."]);
        }

        return back()->with('status', "Mushroom variety \"{$label}\" moved to Archive.");
    }

    /** Get system branding + temperature/humidity min-max range settings (JSON API) */
    public function getSystemSettings(Request $request): JsonResponse
    {
        $base = rtrim($request->getSchemeAndHttpHost() . $request->getBaseUrl(), '/');
        $grow = GrowSetting::singleton();
        $profile = MushroomSpeciesCatalog::profile($grow->mushroom_type)
            ?? MushroomSpeciesCatalog::profile(MushroomSpeciesCatalog::defaultKey());

        return response()->json([
            'success'  => true,
            'branding' => BrandingService::get($base),
            'ranges'   => [
                'mushroom_type'     => $grow->mushroom_type,
                'temp_min_override' => $grow->temp_min_override,
                'temp_max_override' => $grow->temp_max_override,
                'hum_min_override'  => $grow->hum_min_override,
                'hum_max_override'  => $grow->hum_max_override,
                'effective_temp_min'=> $grow->temp_min_override ?? ($profile['temp_min'] ?? 20.0),
                'effective_temp_max'=> $grow->temp_max_override ?? ($profile['temp_max'] ?? 26.0),
                'effective_hum_min' => $grow->hum_min_override ?? ($profile['hum_min'] ?? 80.0),
                'effective_hum_max' => $grow->hum_max_override ?? ($profile['hum_max'] ?? 95.0),
            ],
        ]);
    }

    /** Update customizable theme, logo, and temperature/humidity min-max range */
    public function updateSystemSettings(Request $request)
    {
        $validated = $request->validate([
            'brand_name'         => 'nullable|string|max:80',
            'theme_preset'       => 'nullable|string|in:emerald,forest,ocean,amber,violet',
            'theme_custom_hex'   => ['nullable', 'string', 'regex:/^(#[0-9a-fA-F]{6})?$/'],
            'default_theme_mode' => 'nullable|string|in:dark,light',
            'logo_file'          => 'nullable|file|mimes:jpg,jpeg,png,webp,svg|max:2048',
            'reset_logo'         => 'nullable|boolean',
            'temp_min_override'  => 'nullable|numeric|between:5,50',
            'temp_max_override'  => 'nullable|numeric|between:5,50',
            'hum_min_override'   => 'nullable|numeric|between:20,100',
            'hum_max_override'   => 'nullable|numeric|between:20,100',
            'reset_ranges'       => 'nullable|boolean',
        ]);

        $currentUser = auth('admin')->user() ?? auth('web')->user();
        $isAdmin = $currentUser && $currentUser->isAdmin();

        // Branding & Logo changes (Admin or system settings)
        if ($isAdmin) {
            if (!empty($validated['brand_name'])) {
                SystemSetting::set('brand_name', trim($validated['brand_name']));
            }
            if (!empty($validated['theme_preset'])) {
                SystemSetting::set('theme_preset', $validated['theme_preset']);
            }
            if (array_key_exists('theme_custom_hex', $validated)) {
                SystemSetting::set('theme_custom_hex', $validated['theme_custom_hex'] ?: '');
            }
            if (!empty($validated['default_theme_mode'])) {
                SystemSetting::set('default_theme_mode', $validated['default_theme_mode']);
            }
            if (!empty($validated['reset_logo'])) {
                SystemSetting::set('custom_logo_data', '');
            } elseif ($request->hasFile('logo_file')) {
                $file = $request->file('logo_file');
                $mime = $file->getMimeType() ?: 'image/png';
                $b64  = base64_encode(file_get_contents($file->getRealPath()));
                SystemSetting::set('custom_logo_data', "data:{$mime};base64,{$b64}");
            }
            BrandingService::clearCache();
        } elseif (!empty($validated['theme_preset']) || !empty($validated['default_theme_mode'])) {
            // Allow theme color/mode adjustment from Settings module as well
            if (!empty($validated['theme_preset'])) {
                SystemSetting::set('theme_preset', $validated['theme_preset']);
            }
            if (array_key_exists('theme_custom_hex', $validated)) {
                SystemSetting::set('theme_custom_hex', $validated['theme_custom_hex'] ?: '');
            }
            if (!empty($validated['default_theme_mode'])) {
                SystemSetting::set('default_theme_mode', $validated['default_theme_mode']);
            }
            BrandingService::clearCache();
        }

        // Temperature & Humidity Min/Max Range Settings
        $grow = GrowSetting::singleton();
        if (!empty($validated['reset_ranges'])) {
            $grow->temp_min_override = null;
            $grow->temp_max_override = null;
            $grow->hum_min_override  = null;
            $grow->hum_max_override  = null;
            $grow->save();
        } elseif (
            array_key_exists('temp_min_override', $validated) ||
            array_key_exists('temp_max_override', $validated) ||
            array_key_exists('hum_min_override', $validated) ||
            array_key_exists('hum_max_override', $validated)
        ) {
            $tMin = isset($validated['temp_min_override']) && $validated['temp_min_override'] !== '' ? (float) $validated['temp_min_override'] : null;
            $tMax = isset($validated['temp_max_override']) && $validated['temp_max_override'] !== '' ? (float) $validated['temp_max_override'] : null;
            $hMin = isset($validated['hum_min_override']) && $validated['hum_min_override'] !== '' ? (float) $validated['hum_min_override'] : null;
            $hMax = isset($validated['hum_max_override']) && $validated['hum_max_override'] !== '' ? (float) $validated['hum_max_override'] : null;

            if ($tMin !== null && $tMax !== null && $tMin > $tMax) {
                [$tMin, $tMax] = [$tMax, $tMin];
            }
            if ($hMin !== null && $hMax !== null && $hMin > $hMax) {
                [$hMin, $hMax] = [$hMax, $hMin];
            }

            $grow->temp_min_override = $tMin;
            $grow->temp_max_override = $tMax;
            $grow->hum_min_override  = $hMin;
            $grow->hum_max_override  = $hMax;
            $grow->save();
        }

        if ($request->expectsJson()) {
            $base = rtrim($request->getSchemeAndHttpHost() . $request->getBaseUrl(), '/');
            return response()->json([
                'success'  => true,
                'message'  => 'System settings saved successfully.',
                'branding' => BrandingService::get($base),
                'ranges'   => [
                    'temp_min_override' => $grow->temp_min_override,
                    'temp_max_override' => $grow->temp_max_override,
                    'hum_min_override'  => $grow->hum_min_override,
                    'hum_max_override'  => $grow->hum_max_override,
                ],
            ]);
        }

        return back()->with('status', 'System theme, logo, and climate range settings updated.');
    }

    /** Add a harvested mushroom entry to the inventory (records Farmer Name & Greenhouse A/B/C). */
    public function storeInventory(Request $request)
    {
        $validKeys = implode(',', MushroomSpeciesCatalog::keys());
        $validated = $request->validate([
            'mushroom_type' => 'required|string|in:' . $validKeys,
            'batch_name'    => 'required|string|max:128',
            'incubator'     => 'nullable|string|in:box_a,box_b,box_c',
            'farmer_name'   => 'nullable|string|max:128',
            'flush_number'  => 'required|integer|min:1|max:10',
            'qty'           => 'required|numeric|min:0.1',
            'unit'          => 'required|string|in:g,kg',
            'quality'       => 'nullable|string|max:32',
        ]);

        $weightGrams = $validated['unit'] === 'kg'
            ? round((float) $validated['qty'] * 1000, 2)
            : round((float) $validated['qty'], 2);

        $substrateGrams = 4000.00;
        $bePercentage   = round(($weightGrams / $substrateGrams) * 100, 2);

        $latestSensor = SensorData::latest('recorded_at')->first();
        $activeAdmin  = auth('admin')->user() ?? auth('web')->user();
        $farmerName   = !empty($validated['farmer_name'])
            ? trim($validated['farmer_name'])
            : ($activeAdmin?->name ?? 'Admin');

        HarvestLog::create([
            'batch_id'               => 'BATCH-' . strtoupper(substr(uniqid(), -5)),
            'batch_name'             => $validated['batch_name'],
            'mushroom_type'          => MushroomSpeciesCatalog::normalizeKey($validated['mushroom_type']),
            'incubator'              => $validated['incubator'] ?? 'box_a',
            'farmer_name'            => $farmerName,
            'user_id'                => auth('web')->id(),
            'flush_number'           => (int) $validated['flush_number'],
            'weight_grams'           => $weightGrams,
            'substrate_weight_grams' => $substrateGrams,
            'biological_efficiency'  => $bePercentage,
            'temperature'            => $latestSensor && $latestSensor->temperature !== null ? round((float) $latestSensor->temperature, 1) : null,
            'humidity'               => $latestSensor && $latestSensor->humidity !== null ? round((float) $latestSensor->humidity, 1) : null,
            'quality'                => $validated['quality'] ?? 'Grade A',
            'notes'                  => 'Logged via Admin Harvested Mushroom Inventory.',
            'harvested_at'           => now(),
        ]);

        PredictiveAnalysisService::clearCache();

        $speciesLabel = MushroomSpeciesCatalog::profile($validated['mushroom_type'])['label'] ?? 'Mushroom';
        return back()->with('status', "Added harvested {$speciesLabel} ({$weightGrams} g by {$farmerName}) to inventory.");
    }

    /** Archive a harvested mushroom entry from the inventory (soft-delete). */
    public function destroyInventory(string $id)
    {
        $log = HarvestLog::find($id);
        if ($log) {
            $log->delete();
            PredictiveAnalysisService::clearCache();
        }

        return back()->with('status', 'Harvested mushroom entry moved to Archive.');
    }

    /** Restore any soft-archived item from the Admin Archive Panel */
    public function restoreArchived(string $type, string $id)
    {
        $restoredLabel = 'Entry';

        switch ($type) {
            case 'account':
                $item = User::onlyTrashed()->find($id);
                if ($item) {
                    $restoredLabel = "Account \"{$item->name}\"";
                    $item->restore();
                }
                break;
            case 'harvest':
                $item = HarvestLog::onlyTrashed()->find($id);
                if ($item) {
                    $restoredLabel = "Harvest batch \"{$item->batch_name}\"";
                    $item->restore();
                    PredictiveAnalysisService::clearCache();
                }
                break;
            case 'batch':
                $item = Batch::onlyTrashed()->find($id);
                if ($item) {
                    $restoredLabel = "Batch \"{$item->batch_code}\"";
                    $item->restore();
                }
                break;
            case 'mushroom':
                $item = MushroomType::onlyTrashed()->find($id);
                if ($item) {
                    $restoredLabel = "Mushroom variety \"{$item->label}\"";
                    $item->restore();
                    MushroomSpeciesCatalog::clearCache();
                    PredictiveAnalysisService::clearCache();
                }
                break;
            case 'box':
                $item = BoxSetting::onlyTrashed()->find($id);
                if ($item) {
                    $restoredLabel = "Greenhouse \"{$item->name}\"";
                    $item->restore();
                }
                break;
            case 'snapshot':
                $item = CameraSnapshot::onlyTrashed()->find($id);
                if ($item) {
                    $restoredLabel = 'Camera snapshot';
                    $item->restore();
                }
                break;
            default:
                return back()->withErrors(['archive' => 'Unknown archive item type.']);
        }

        return back()->with('status', "{$restoredLabel} restored from Archive.");
    }

    /** Admin-only: assign or update mushroom quality grade on a harvest inventory record */
    public function gradeInventory(Request $request, int $id)
    {
        $validated = $request->validate([
            'quality' => 'required|string|in:Pending Grading,Grade A,Grade B,Grade C,Rejected',
        ]);

        $log = HarvestLog::find($id);
        if (! $log) {
            return back()->withErrors(['inventory' => 'Harvest record not found.']);
        }

        $log->quality = $validated['quality'];
        $log->save();

        PredictiveAnalysisService::clearCache();

        return back()->with('status', "Updated quality grade for \"{$log->batch_name}\" to {$log->quality}.");
    }
}
