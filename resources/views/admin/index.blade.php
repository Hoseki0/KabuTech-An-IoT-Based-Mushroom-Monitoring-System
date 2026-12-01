@extends('layouts.admin')

@section('title', 'Admin Panel')

@section('content')
    {{-- ── 1. ADMIN & ACCOUNT MANAGEMENT ── --}}
    <div class="card glass-card mb-4 admin-section" id="admin-accounts">
        <div class="card-header d-flex flex-wrap align-items-center justify-content-between gap-2">
            <div>
                <span class="fw-semibold"><i class="fas fa-user-shield me-2 text-success"></i>Admin &amp; Account Management</span>
                <small class="text-muted ms-2">({{ $admins->count() + $users->total() }} active accounts)</small>
            </div>
            <button type="button" class="btn btn-sm btn-success" data-bs-toggle="collapse" data-bs-target="#createAccountCollapse" aria-expanded="false">
                <i class="fas fa-user-plus me-1"></i>Create Account
            </button>
        </div>

        {{-- Admin-Only Account Creation Form --}}
        <div class="collapse border-bottom border-secondary" id="createAccountCollapse">
            <div class="card-body">
                <div class="small fw-semibold text-success mb-2"><i class="fas fa-key me-1"></i>Create New Admin or Farmer Account</div>
                <form method="post" action="{{ route('admin.users.store') }}" class="row g-2 align-items-end">
                    @csrf
                    <div class="col-md-3 col-sm-6">
                        <label class="form-label small mb-1">Full Name</label>
                        <input type="text" name="name" class="form-control form-control-sm" placeholder="e.g. Juan Dela Cruz" required>
                    </div>
                    <div class="col-md-3 col-sm-6">
                        <label class="form-label small mb-1">Email Address</label>
                        <input type="email" name="email" class="form-control form-control-sm" placeholder="farmer@kabutech.local" required>
                    </div>
                    <div class="col-md-2 col-sm-6">
                        <label class="form-label small mb-1">Account Role</label>
                        <select name="role" class="form-select form-select-sm" required>
                            <option value="admin">Admin</option>
                            <option value="farmer" selected>Farmer</option>
                        </select>
                    </div>
                    <div class="col-md-3 col-sm-6">
                        <label class="form-label small mb-1">Initial Password</label>
                        <input type="password" name="password" class="form-control form-control-sm" minlength="6" placeholder="Min. 6 characters" required>
                    </div>
                    <div class="col-md-1 col-12">
                        <button type="submit" class="btn btn-sm btn-success w-100"><i class="fas fa-check me-1"></i>Add</button>
                    </div>
                </form>
            </div>
        </div>

        <div class="card-body p-0">
            <div class="table-responsive">
                <table class="table table-hover mb-0 align-middle">
                    <thead>
                        <tr>
                            <th>ID</th>
                            <th>Name</th>
                            <th>Email</th>
                            <th>Role</th>
                            <th>Status</th>
                            <th class="text-end">Management Actions</th>
                        </tr>
                    </thead>
                    <tbody>
                        {{-- Primary System Admins --}}
                        @foreach ($admins as $adm)
                            <tr>
                                <td class="text-muted small">A-{{ $adm->id }}</td>
                                <td class="fw-semibold">{{ $adm->name }}</td>
                                <td class="small text-muted">{{ $adm->email }}</td>
                                <td><span class="badge bg-success"><i class="fas fa-crown me-1"></i>Primary Admin</span></td>
                                <td><span class="badge badge-verified rounded-pill px-3 py-1"><i class="fas fa-circle-check me-1"></i>Active</span></td>
                                <td class="text-end"><small class="text-muted">Protected Root Admin</small></td>
                            </tr>
                        @endforeach

                        {{-- Managed Admin & Farmer Accounts --}}
                        @forelse ($users as $u)
                            <tr>
                                <td class="text-muted small">{{ $u->id }}</td>
                                <td class="fw-semibold">{{ $u->name }}</td>
                                <td class="small text-muted">{{ $u->email }}</td>
                                <td>
                                    @if ($u->isAdmin())
                                        <span class="badge bg-primary"><i class="fas fa-user-shield me-1"></i>Admin</span>
                                    @else
                                        <span class="badge bg-info text-dark"><i class="fas fa-seedling me-1"></i>Farmer</span>
                                    @endif
                                </td>
                                <td>
                                    @if (! $u->isActive())
                                        <span class="badge badge-inactive rounded-pill px-3 py-1"><i class="fas fa-ban me-1"></i>Deactivated</span>
                                    @elseif ($u->isVerified())
                                        <span class="badge badge-verified rounded-pill px-3 py-1"><i class="fas fa-circle-check me-1"></i>Active</span>
                                    @else
                                        <span class="badge badge-pending rounded-pill px-3 py-1"><i class="fas fa-clock me-1"></i>Pending</span>
                                    @endif
                                </td>
                                <td class="text-end">
                                    <div class="d-inline-flex flex-wrap gap-1 justify-content-end">
                                        {{-- Edit --}}
                                        <button type="button" class="btn btn-sm btn-outline-primary"
                                                onclick="openEditAccountModal({{ $u->id }}, '{{ addslashes($u->name) }}', '{{ addslashes($u->email) }}', '{{ $u->role ?? 'farmer' }}')"
                                                title="Edit account">
                                            <i class="fas fa-pen me-1"></i>Edit
                                        </button>

                                        {{-- Activate / Deactivate --}}
                                        <form method="post" action="{{ route('admin.users.toggle-active', $u) }}" class="d-inline">
                                            @csrf
                                            @method('PATCH')
                                            @if ($u->isActive())
                                                <button type="submit" class="btn btn-sm btn-outline-warning" title="Deactivate login access">
                                                    <i class="fas fa-user-slash me-1"></i>Deactivate
                                                </button>
                                            @else
                                                <button type="submit" class="btn btn-sm btn-outline-success" title="Activate login access">
                                                    <i class="fas fa-user-check me-1"></i>Activate
                                                </button>
                                            @endif
                                        </form>

                                        {{-- Reset Password --}}
                                        <button type="button" class="btn btn-sm btn-outline-info"
                                                onclick="openResetPasswordModal({{ $u->id }}, '{{ addslashes($u->name) }}')"
                                                title="Reset password">
                                            <i class="fas fa-key me-1"></i>Reset Password
                                        </button>

                                        {{-- Archive (Soft-Delete) --}}
                                        <form method="post" action="{{ route('admin.users.destroy', $u) }}" class="d-inline">
                                            @csrf
                                            @method('DELETE')
                                            <button type="submit" class="btn btn-sm btn-outline-secondary"
                                                    onclick="return confirm('Move account {{ addslashes($u->name) }} to Archive? You can restore it anytime from the Archive Panel.')">
                                                <i class="fas fa-box-archive me-1"></i>Archive
                                            </button>
                                        </form>
                                    </div>
                                </td>
                            </tr>
                        @empty
                            <tr>
                                <td colspan="6" class="text-center text-muted py-3">No additional accounts created yet. Click "Create Account" above to add an Admin or Farmer.</td>
                            </tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </div>
        @if ($users->hasPages())
            <div class="card-footer bg-transparent border-secondary">
                {{ $users->links() }}
            </div>
        @endif
    </div>

    {{-- ── 2. MUSHROOM SELECTION & VARIETIES MODULE ── --}}
    <div class="card glass-card mb-4 admin-section" id="admin-mushrooms">
        <div class="card-header d-flex flex-wrap align-items-center justify-content-between gap-2">
            <div>
                <span class="fw-semibold"><i class="fas fa-seedling me-2 text-success"></i>Mushroom Varieties &amp; Climate Targets</span>
                <small class="text-muted ms-2">({{ count($speciesCatalog) }} active varieties)</small>
            </div>
            <button type="button" class="btn btn-sm btn-success" data-bs-toggle="collapse" data-bs-target="#addMushroomTypeCollapse" aria-expanded="false">
                <i class="fas fa-plus me-1"></i>Add New Mushroom Type
            </button>
        </div>

        <div class="collapse border-bottom border-secondary" id="addMushroomTypeCollapse">
            <div class="card-body">
                <form method="post" action="{{ route('admin.mushrooms.store') }}" class="row g-2 align-items-end">
                    @csrf
                    <div class="col-md-3 col-sm-6">
                        <label class="form-label small mb-1">Mushroom Variety Name</label>
                        <input type="text" name="label" class="form-control form-control-sm" placeholder="e.g. Pink Oyster Mushroom" required>
                    </div>
                    <div class="col-md-2 col-6">
                        <label class="form-label small mb-1">Fruiting Temp Min (°C)</label>
                        <input type="number" step="0.5" name="temp_min" class="form-control form-control-sm" value="22" required>
                    </div>
                    <div class="col-md-2 col-6">
                        <label class="form-label small mb-1">Fruiting Temp Max (°C)</label>
                        <input type="number" step="0.5" name="temp_max" class="form-control form-control-sm" value="28" required>
                    </div>
                    <div class="col-md-2 col-6">
                        <label class="form-label small mb-1">Humidity Min (%)</label>
                        <input type="number" step="1" name="hum_min" class="form-control form-control-sm" value="80" required>
                    </div>
                    <div class="col-md-2 col-6">
                        <label class="form-label small mb-1">Humidity Max (%)</label>
                        <input type="number" step="1" name="hum_max" class="form-control form-control-sm" value="95" required>
                    </div>
                    <div class="col-md-1 col-12">
                        <button type="submit" class="btn btn-sm btn-success w-100"><i class="fas fa-plus me-1"></i>Save</button>
                    </div>
                </form>
            </div>
        </div>

        <div class="card-body p-0">
            <div class="table-responsive">
                <table class="table table-hover mb-0 align-middle">
                    <thead>
                        <tr>
                            <th>Mushroom Variety</th>
                            <th>Code</th>
                            <th>Fruiting Temp Range</th>
                            <th>Fruiting Humidity Range</th>
                            <th>Harvest Window</th>
                            <th class="text-end">Action</th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach ($mushroomTypes as $mt)
                            <tr>
                                <td class="fw-semibold">{{ $mt->label }}</td>
                                <td><code>{{ $mt->key }}</code></td>
                                <td>{{ number_format($mt->temp_min, 1) }} – {{ number_format($mt->temp_max, 1) }} °C</td>
                                <td>{{ number_format($mt->hum_min, 0) }} – {{ number_format($mt->hum_max, 0) }} % RH</td>
                                <td>{{ $mt->harvest_days_min }} – {{ $mt->harvest_days_max }} days</td>
                                <td class="text-end">
                                    @if ($mt->is_system)
                                        <span class="badge bg-secondary">Default Variety</span>
                                    @else
                                        <form method="post" action="{{ route('admin.mushrooms.archive', $mt->id) }}" class="d-inline">
                                            @csrf
                                            @method('DELETE')
                                            <button type="submit" class="btn btn-sm btn-outline-secondary" onclick="return confirm('Archive mushroom variety {{ addslashes($mt->label) }}?')">
                                                <i class="fas fa-box-archive me-1"></i>Archive
                                            </button>
                                        </form>
                                    @endif
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        </div>
    </div>

    {{-- ── 3. HARVESTED MUSHROOM INVENTORY (WITH FARMER NAME, GREENHOUSE A/B/C, VIEW & ARCHIVE) ── --}}
    <div class="card glass-card mb-4 admin-section" id="admin-inventory">
        <div class="card-header d-flex flex-wrap align-items-center justify-content-between gap-2">
            <div>
                <span class="fw-semibold"><i class="fas fa-basket-shopping me-2 text-success"></i>Harvested Mushroom Inventory</span>
                <small class="text-muted ms-2">({{ $inventorySummary['count'] ?? 0 }} records — {{ $inventorySummary['total_kg'] ?? 0 }} kg total)</small>
            </div>
            <button class="btn btn-sm btn-success" type="button" data-bs-toggle="collapse" data-bs-target="#addAdminInventoryCollapse" aria-expanded="false">
                <i class="fas fa-plus me-1"></i>Add Harvest Record
            </button>
        </div>

        <div class="card-body border-bottom border-secondary py-2">
            <div class="row g-2 text-center">
                <div class="col-md-4 col-6">
                    <div class="p-2 rounded border border-secondary">
                        <div class="small text-muted">White Oyster Harvested</div>
                        <div class="fw-bold text-success">{{ $inventorySummary['white_kg'] ?? 0 }} kg <small class="text-muted">({{ $inventorySummary['white_grams'] ?? 0 }} g)</small></div>
                    </div>
                </div>
                <div class="col-md-4 col-6">
                    <div class="p-2 rounded border border-secondary">
                        <div class="small text-muted">Brown Oyster Harvested</div>
                        <div class="fw-bold text-warning">{{ $inventorySummary['brown_kg'] ?? 0 }} kg <small class="text-muted">({{ $inventorySummary['brown_grams'] ?? 0 }} g)</small></div>
                    </div>
                </div>
                <div class="col-md-4 col-12">
                    <div class="p-2 rounded border border-secondary">
                        <div class="small text-muted">Total Harvested Stock</div>
                        <div class="fw-bold">{{ $inventorySummary['total_kg'] ?? 0 }} kg <small class="text-muted">({{ $inventorySummary['total_grams'] ?? 0 }} g)</small></div>
                    </div>
                </div>
            </div>
        </div>

        <div class="collapse border-bottom border-secondary" id="addAdminInventoryCollapse">
            <div class="card-body">
                <form method="post" action="{{ route('admin.inventory.store') }}" class="row g-2 align-items-end">
                    @csrf
                    <div class="col-md-2 col-sm-6">
                        <label class="form-label small mb-1">Mushroom Variety</label>
                        <select name="mushroom_type" class="form-select form-select-sm" required>
                            @foreach ($speciesCatalog as $sKey => $sp)
                                <option value="{{ $sKey }}">{{ $sp['label'] }}</option>
                            @endforeach
                        </select>
                    </div>
                    <div class="col-md-2 col-sm-6">
                        <label class="form-label small mb-1">Fruiting Bag Group</label>
                        <input type="text" name="batch_name" class="form-control form-control-sm" placeholder="e.g. Batch A1" required>
                    </div>
                    <div class="col-md-2 col-sm-6">
                        <label class="form-label small mb-1">Greenhouse</label>
                        <select name="incubator" class="form-select form-select-sm">
                            <option value="box_a">Greenhouse A</option>
                            <option value="box_b">Greenhouse B</option>
                            <option value="box_c">Greenhouse C</option>
                        </select>
                    </div>
                    <div class="col-md-2 col-sm-6">
                        <label class="form-label small mb-1">Farmer Name</label>
                        <input type="text" name="farmer_name" class="form-control form-control-sm" value="{{ (auth('admin')->user() ?? auth('web')->user())?->name }}" placeholder="Farmer name" required>
                    </div>
                    <div class="col-md-1 col-4">
                        <label class="form-label small mb-1">Pitas #</label>
                        <input type="number" name="flush_number" min="1" max="10" value="1" class="form-control form-control-sm" required>
                    </div>
                    <div class="col-md-1 col-4">
                        <label class="form-label small mb-1">Weight</label>
                        <input type="number" name="qty" step="0.1" min="0.1" placeholder="1850" class="form-control form-control-sm" required>
                    </div>
                    <div class="col-md-1 col-4">
                        <label class="form-label small mb-1">Unit</label>
                        <select name="unit" class="form-select form-select-sm" required>
                            <option value="g">g</option>
                            <option value="kg">kg</option>
                        </select>
                    </div>
                    <div class="col-md-1 col-12">
                        <button type="submit" class="btn btn-sm btn-success w-100"><i class="fas fa-check"></i></button>
                    </div>
                </form>
            </div>
        </div>

        <div class="card-body p-0">
            <div class="table-responsive">
                <table class="table table-hover mb-0 align-middle">
                    <thead>
                        <tr>
                            <th>Mushroom Variety</th>
                            <th>Batch / Fruiting Bags</th>
                            <th>Greenhouse</th>
                            <th>Harvested By (Farmer)</th>
                            <th>Pitas / Flush</th>
                            <th>Fresh Weight</th>
                            <th>Harvest Date</th>
                            <th class="text-end">Action</th>
                        </tr>
                    </thead>
                    <tbody>
                        @forelse ($harvestInventory ?? [] as $item)
                            @php
                                $spLabel = $speciesCatalog[$item->mushroom_type]['label'] ?? $item->mushroom_type;
                                $ghCode = \App\Services\MushroomSpeciesCatalog::greenhouseCode($item->incubator);
                                $farmerDisplay = $item->farmer_name ?: 'Farm Grower';
                            @endphp
                            <tr>
                                <td class="fw-semibold">{{ $spLabel }}</td>
                                <td>{{ $item->batch_name }}</td>
                                <td><span class="badge bg-success bg-opacity-25 text-success border border-success border-opacity-25">Greenhouse {{ $ghCode }}</span></td>
                                <td><i class="fas fa-user-tag me-1 text-info"></i><span class="fw-semibold">{{ $farmerDisplay }}</span></td>
                                <td>Pitas #{{ $item->flush_number }}</td>
                                <td class="fw-semibold">{{ number_format((float) $item->weight_grams, 1) }} g <small class="text-muted">({{ number_format((float) $item->weight_grams / 1000, 2) }} kg)</small></td>
                                <td class="small text-muted">{{ $item->harvested_at ? $item->harvested_at->format('M d, Y') : '' }}</td>
                                <td class="text-end">
                                    <div class="d-inline-flex gap-1">
                                        <button type="button" class="btn btn-sm btn-outline-info"
                                                onclick="openAdminHarvestView(@js([
                                                    'batch_name' => $item->batch_name,
                                                    'batch_id' => $item->batch_id ?? '—',
                                                    'species' => $spLabel,
                                                    'greenhouse' => 'Greenhouse ' . $ghCode,
                                                    'farmer' => $farmerDisplay,
                                                    'flush' => 'Pitas #' . $item->flush_number . ' (Flush ' . $item->flush_number . ')',
                                                    'weight' => number_format((float) $item->weight_grams, 1) . ' g (' . number_format((float) $item->weight_grams / 1000, 2) . ' kg)',
                                                    'be' => $item->biological_efficiency ? $item->biological_efficiency . '%' : 'N/A',
                                                    'climate' => ($item->temperature !== null ? $item->temperature . ' °C' : '--') . ' / ' . ($item->humidity !== null ? $item->humidity . '% RH' : '--'),
                                                    'quality' => $item->quality ?? 'Klase A (Grade A)',
                                                    'date' => $item->harvested_at ? $item->harvested_at->format('M d, Y g:i A') : '—',
                                                    'notes' => $item->notes ?: 'No additional notes.',
                                                ]))">
                                            <i class="fas fa-eye me-1"></i>View
                                        </button>
                                        <form method="post" action="{{ route('admin.inventory.destroy', $item->id) }}" class="d-inline">
                                            @csrf
                                            @method('DELETE')
                                            <button type="submit" class="btn btn-sm btn-outline-secondary" onclick="return confirm('Move this harvest record to Archive?')">
                                                <i class="fas fa-box-archive me-1"></i>Archive
                                            </button>
                                        </form>
                                    </div>
                                </td>
                            </tr>
                        @empty
                            <tr>
                                <td colspan="8" class="text-center text-muted py-3">No harvested mushrooms logged yet.</td>
                            </tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </div>
    </div>

    {{-- ── 4. CUSTOMIZABLE SYSTEM THEME, LOGO & CLIMATE RANGE SETTINGS ── --}}
    <div class="card glass-card mb-4 admin-section" id="admin-branding">
        <div class="card-header">
            <span class="fw-semibold"><i class="fas fa-palette me-2 text-primary"></i>System Theme, Logo &amp; Default Climate Ranges</span>
        </div>
        <div class="card-body">
            <form method="post" action="{{ route('admin.settings.update') }}" enctype="multipart/form-data" class="row g-3">
                @csrf
                <div class="col-md-4">
                    <label class="form-label small">System / Farm Brand Name</label>
                    <input type="text" name="brand_name" class="form-control form-control-sm" value="{{ $branding['brand_name'] }}" required>
                </div>
                <div class="col-md-3">
                    <label class="form-label small">Color Theme Preset</label>
                    <select name="theme_preset" class="form-select form-select-sm">
                        @foreach ($branding['presets'] as $pKey => $pInfo)
                            <option value="{{ $pKey }}" {{ $branding['theme_preset'] === $pKey ? 'selected' : '' }}>{{ $pInfo['label'] }}</option>
                        @endforeach
                    </select>
                </div>
                <div class="col-md-2">
                    <label class="form-label small">Custom Color (Optional)</label>
                    <input type="text" name="theme_custom_hex" class="form-control form-control-sm" value="{{ $branding['theme_custom_hex'] }}" placeholder="#10b981">
                </div>
                <div class="col-md-3">
                    <label class="form-label small">Default Display Mode</label>
                    <select name="default_theme_mode" class="form-select form-select-sm">
                        <option value="dark" {{ $branding['default_theme_mode'] === 'dark' ? 'selected' : '' }}>Dark Mode</option>
                        <option value="light" {{ $branding['default_theme_mode'] === 'light' ? 'selected' : '' }}>Light Mode</option>
                    </select>
                </div>

                <div class="col-md-6">
                    <label class="form-label small">Upload Custom System Logo (JPG, PNG, WebP, SVG — max 2MB)</label>
                    <input type="file" name="logo_file" class="form-control form-control-sm" accept=".jpg,.jpeg,.png,.webp,.svg">
                    @if ($branding['has_custom_logo'])
                        <div class="form-check mt-1">
                            <input class="form-check-input" type="checkbox" name="reset_logo" value="1" id="resetLogoCheck">
                            <label class="form-check-label small text-muted" for="resetLogoCheck">Reset to default farm logo</label>
                        </div>
                    @endif
                </div>
                <div class="col-md-6 d-flex align-items-center gap-3">
                    <img src="{{ $branding['logo_url'] }}" alt="Current Logo" width="52" height="52" class="rounded border border-secondary" style="object-fit: cover;">
                    <div class="small text-muted">Active logo &amp; theme color apply across Dashboard, Login, and Admin pages.</div>
                </div>

                <div class="col-12"><hr class="border-secondary my-1"></div>

                <div class="col-md-3 col-6">
                    <label class="form-label small">Min Temperature (°C)</label>
                    <input type="number" step="0.5" name="temp_min_override" class="form-control form-control-sm" value="{{ $growSettings->temp_min_override }}" placeholder="Species default">
                </div>
                <div class="col-md-3 col-6">
                    <label class="form-label small">Max Temperature (°C)</label>
                    <input type="number" step="0.5" name="temp_max_override" class="form-control form-control-sm" value="{{ $growSettings->temp_max_override }}" placeholder="Species default">
                </div>
                <div class="col-md-3 col-6">
                    <label class="form-label small">Min Humidity (%)</label>
                    <input type="number" step="1" name="hum_min_override" class="form-control form-control-sm" value="{{ $growSettings->hum_min_override }}" placeholder="Species default">
                </div>
                <div class="col-md-3 col-6">
                    <label class="form-label small">Max Humidity (%)</label>
                    <input type="number" step="1" name="hum_max_override" class="form-control form-control-sm" value="{{ $growSettings->hum_max_override }}" placeholder="Species default">
                </div>

                <div class="col-12 d-flex justify-content-between align-items-center flex-wrap gap-2">
                    <div class="form-check">
                        <input class="form-check-input" type="checkbox" name="reset_ranges" value="1" id="resetRangesCheck">
                        <label class="form-check-label small text-muted" for="resetRangesCheck">Clear custom min/max overrides and use automatic mushroom variety defaults</label>
                    </div>
                    <button type="submit" class="btn btn-sm btn-success px-4"><i class="fas fa-save me-1"></i>Save Branding &amp; Ranges</button>
                </div>
            </form>
        </div>
    </div>

    {{-- ── 5. DEDICATED ARCHIVE PANEL ── --}}
    <div class="card glass-card mb-5 admin-section" id="admin-archive">
        <div class="card-header d-flex flex-wrap justify-content-between align-items-center gap-2">
            <div>
                <span class="fw-semibold"><i class="fas fa-box-archive me-2 text-warning"></i>Archive Panel</span>
                <small class="text-muted ms-2">View and restore archived accounts, harvests, batches, mushroom varieties, greenhouses, and snapshots</small>
            </div>
            <span class="badge bg-warning text-dark">{{ $archivedTotalCount }} Archived</span>
        </div>
        <div class="card-body">
            <ul class="nav nav-pills nav-fill gap-1 mb-3" id="archiveTabs" role="tablist">
                <li class="nav-item" role="presentation">
                    <button class="nav-link active py-1 small" data-bs-toggle="pill" data-bs-target="#arch-accounts" type="button">Accounts ({{ $archived['accounts']->count() }})</button>
                </li>
                <li class="nav-item" role="presentation">
                    <button class="nav-link py-1 small" data-bs-toggle="pill" data-bs-target="#arch-harvests" type="button">Harvests ({{ $archived['harvests']->count() }})</button>
                </li>
                <li class="nav-item" role="presentation">
                    <button class="nav-link py-1 small" data-bs-toggle="pill" data-bs-target="#arch-batches" type="button">Batches ({{ $archived['batches']->count() }})</button>
                </li>
                <li class="nav-item" role="presentation">
                    <button class="nav-link py-1 small" data-bs-toggle="pill" data-bs-target="#arch-mushrooms" type="button">Mushrooms ({{ $archived['mushrooms']->count() }})</button>
                </li>
                <li class="nav-item" role="presentation">
                    <button class="nav-link py-1 small" data-bs-toggle="pill" data-bs-target="#arch-snapshots" type="button">Snapshots ({{ $archived['snapshots']->count() }})</button>
                </li>
            </ul>

            <div class="tab-content">
                {{-- Archived Accounts --}}
                <div class="tab-pane fade show active" id="arch-accounts">
                    <div class="table-responsive">
                        <table class="table table-sm align-middle mb-0">
                            <thead><tr><th>Name</th><th>Email</th><th>Role</th><th>Archived On</th><th class="text-end">Action</th></tr></thead>
                            <tbody>
                                @forelse ($archived['accounts'] as $aUser)
                                    <tr>
                                        <td class="fw-semibold">{{ $aUser->name }}</td>
                                        <td>{{ $aUser->email }}</td>
                                        <td>{{ ucfirst($aUser->role ?? 'farmer') }}</td>
                                        <td class="small text-muted">{{ $aUser->deleted_at?->format('M d, Y g:i A') }}</td>
                                        <td class="text-end">
                                            <form method="post" action="{{ route('admin.archive.restore', ['type' => 'account', 'id' => $aUser->id]) }}" class="d-inline">
                                                @csrf
                                                <button type="submit" class="btn btn-sm btn-outline-success"><i class="fas fa-rotate-left me-1"></i>Restore</button>
                                            </form>
                                        </td>
                                    </tr>
                                @empty
                                    <tr><td colspan="5" class="text-center text-muted py-3">No archived accounts.</td></tr>
                                @endforelse
                            </tbody>
                        </table>
                    </div>
                </div>

                {{-- Archived Harvests --}}
                <div class="tab-pane fade" id="arch-harvests">
                    <div class="table-responsive">
                        <table class="table table-sm align-middle mb-0">
                            <thead><tr><th>Batch</th><th>Variety</th><th>Farmer</th><th>Weight</th><th>Archived On</th><th class="text-end">Action</th></tr></thead>
                            <tbody>
                                @forelse ($archived['harvests'] as $aHarv)
                                    <tr>
                                        <td class="fw-semibold">{{ $aHarv->batch_name }}</td>
                                        <td>{{ $speciesCatalog[$aHarv->mushroom_type]['label'] ?? $aHarv->mushroom_type }}</td>
                                        <td>{{ $aHarv->farmer_name ?? 'Farm Grower' }}</td>
                                        <td>{{ number_format((float) $aHarv->weight_grams, 1) }} g</td>
                                        <td class="small text-muted">{{ $aHarv->deleted_at?->format('M d, Y g:i A') }}</td>
                                        <td class="text-end">
                                            <form method="post" action="{{ route('admin.archive.restore', ['type' => 'harvest', 'id' => $aHarv->id]) }}" class="d-inline">
                                                @csrf
                                                <button type="submit" class="btn btn-sm btn-outline-success"><i class="fas fa-rotate-left me-1"></i>Restore</button>
                                            </form>
                                        </td>
                                    </tr>
                                @empty
                                    <tr><td colspan="6" class="text-center text-muted py-3">No archived harvest records.</td></tr>
                                @endforelse
                            </tbody>
                        </table>
                    </div>
                </div>

                {{-- Archived Batches --}}
                <div class="tab-pane fade" id="arch-batches">
                    <div class="table-responsive">
                        <table class="table table-sm align-middle mb-0">
                            <thead><tr><th>Batch Code</th><th>Greenhouse</th><th>Bags</th><th>Stage</th><th>Archived On</th><th class="text-end">Action</th></tr></thead>
                            <tbody>
                                @forelse ($archived['batches'] as $aBatch)
                                    <tr>
                                        <td class="fw-semibold">{{ $aBatch->batch_code }}</td>
                                        <td>{{ \App\Services\MushroomSpeciesCatalog::greenhouseLabel($aBatch->box_id) }}</td>
                                        <td>{{ $aBatch->bag_count }} bags</td>
                                        <td>{{ ucfirst($aBatch->stage) }}</td>
                                        <td class="small text-muted">{{ $aBatch->deleted_at?->format('M d, Y g:i A') }}</td>
                                        <td class="text-end">
                                            <form method="post" action="{{ route('admin.archive.restore', ['type' => 'batch', 'id' => $aBatch->id]) }}" class="d-inline">
                                                @csrf
                                                <button type="submit" class="btn btn-sm btn-outline-success"><i class="fas fa-rotate-left me-1"></i>Restore</button>
                                            </form>
                                        </td>
                                    </tr>
                                @empty
                                    <tr><td colspan="6" class="text-center text-muted py-3">No archived batches.</td></tr>
                                @endforelse
                            </tbody>
                        </table>
                    </div>
                </div>

                {{-- Archived Mushroom Types --}}
                <div class="tab-pane fade" id="arch-mushrooms">
                    <div class="table-responsive">
                        <table class="table table-sm align-middle mb-0">
                            <thead><tr><th>Variety</th><th>Temp Target</th><th>Humidity Target</th><th>Archived On</th><th class="text-end">Action</th></tr></thead>
                            <tbody>
                                @forelse ($archived['mushrooms'] as $aMush)
                                    <tr>
                                        <td class="fw-semibold">{{ $aMush->label }}</td>
                                        <td>{{ $aMush->temp_min }}–{{ $aMush->temp_max }} °C</td>
                                        <td>{{ $aMush->hum_min }}–{{ $aMush->hum_max }} %</td>
                                        <td class="small text-muted">{{ $aMush->deleted_at?->format('M d, Y g:i A') }}</td>
                                        <td class="text-end">
                                            <form method="post" action="{{ route('admin.archive.restore', ['type' => 'mushroom', 'id' => $aMush->id]) }}" class="d-inline">
                                                @csrf
                                                <button type="submit" class="btn btn-sm btn-outline-success"><i class="fas fa-rotate-left me-1"></i>Restore</button>
                                            </form>
                                        </td>
                                    </tr>
                                @empty
                                    <tr><td colspan="5" class="text-center text-muted py-3">No archived mushroom varieties.</td></tr>
                                @endforelse
                            </tbody>
                        </table>
                    </div>
                </div>

                {{-- Archived Snapshots --}}
                <div class="tab-pane fade" id="arch-snapshots">
                    <div class="table-responsive">
                        <table class="table table-sm align-middle mb-0">
                            <thead><tr><th>Greenhouse</th><th>Captured At</th><th>Notes</th><th>Archived On</th><th class="text-end">Action</th></tr></thead>
                            <tbody>
                                @forelse ($archived['snapshots'] as $aSnap)
                                    <tr>
                                        <td>{{ \App\Services\MushroomSpeciesCatalog::greenhouseLabel($aSnap->box_id) }}</td>
                                        <td>{{ $aSnap->captured_at?->format('M d, Y g:i A') }}</td>
                                        <td class="small text-muted">{{ $aSnap->notes ?? '—' }}</td>
                                        <td class="small text-muted">{{ $aSnap->deleted_at?->format('M d, Y g:i A') }}</td>
                                        <td class="text-end">
                                            <form method="post" action="{{ route('admin.archive.restore', ['type' => 'snapshot', 'id' => $aSnap->id]) }}" class="d-inline">
                                                @csrf
                                                <button type="submit" class="btn btn-sm btn-outline-success"><i class="fas fa-rotate-left me-1"></i>Restore</button>
                                            </form>
                                        </td>
                                    </tr>
                                @empty
                                    <tr><td colspan="5" class="text-center text-muted py-3">No archived snapshots.</td></tr>
                                @endforelse
                            </tbody>
                        </table>
                    </div>
                </div>
            </div>
        </div>
    </div>

    {{-- Edit Account Modal --}}
    <div class="modal fade" id="editAccountModal" tabindex="-1" aria-hidden="true">
        <div class="modal-dialog modal-dialog-centered">
            <div class="modal-content glass-card">
                <div class="modal-header border-bottom border-secondary">
                    <h5 class="modal-title fw-bold"><i class="fas fa-user-pen me-2 text-primary"></i>Edit Account</h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                </div>
                <form method="post" id="editAccountForm">
                    @csrf
                    @method('PUT')
                    <div class="modal-body">
                        <div class="mb-3">
                            <label class="form-label small">Full Name</label>
                            <input type="text" name="name" id="edit-acc-name" class="form-control form-control-sm" required>
                        </div>
                        <div class="mb-3">
                            <label class="form-label small">Email Address</label>
                            <input type="email" name="email" id="edit-acc-email" class="form-control form-control-sm" required>
                        </div>
                        <div class="mb-2">
                            <label class="form-label small">Role</label>
                            <select name="role" id="edit-acc-role" class="form-select form-select-sm" required>
                                <option value="admin">Admin</option>
                                <option value="farmer">Farmer</option>
                            </select>
                        </div>
                    </div>
                    <div class="modal-footer border-top border-secondary">
                        <button type="button" class="btn btn-sm btn-outline-secondary" data-bs-dismiss="modal">Cancel</button>
                        <button type="submit" class="btn btn-sm btn-primary">Save Changes</button>
                    </div>
                </form>
            </div>
        </div>
    </div>

    {{-- Reset Password Modal --}}
    <div class="modal fade" id="resetPasswordModal" tabindex="-1" aria-hidden="true">
        <div class="modal-dialog modal-dialog-centered">
            <div class="modal-content glass-card">
                <div class="modal-header border-bottom border-secondary">
                    <h5 class="modal-title fw-bold"><i class="fas fa-key me-2 text-info"></i>Reset Account Password</h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                </div>
                <form method="post" id="resetPasswordForm">
                    @csrf
                    <div class="modal-body">
                        <p class="small text-muted mb-2">Setting a new password for <strong id="reset-acc-label">—</strong>:</p>
                        <label class="form-label small">New Password</label>
                        <input type="password" name="new_password" class="form-control form-control-sm" minlength="6" placeholder="Enter at least 6 characters" required>
                    </div>
                    <div class="modal-footer border-top border-secondary">
                        <button type="button" class="btn btn-sm btn-outline-secondary" data-bs-dismiss="modal">Cancel</button>
                        <button type="submit" class="btn btn-sm btn-info">Update Password</button>
                    </div>
                </form>
            </div>
        </div>
    </div>

    {{-- View Harvest Details Modal (Admin) --}}
    <div class="modal fade" id="adminViewHarvestModal" tabindex="-1" aria-hidden="true">
        <div class="modal-dialog modal-dialog-centered">
            <div class="modal-content glass-card">
                <div class="modal-header border-bottom border-secondary">
                    <h5 class="modal-title fw-bold"><i class="fas fa-seedling me-2 text-success"></i>Harvest Record Details</h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                </div>
                <div class="modal-body">
                    <div class="list-group list-group-flush small">
                        <div class="list-group-item bg-transparent d-flex justify-content-between"><span class="text-muted">Fruiting Bag Group (Batch):</span><strong id="avh-batch">—</strong></div>
                        <div class="list-group-item bg-transparent d-flex justify-content-between"><span class="text-muted">Mushroom Variety:</span><strong id="avh-species">—</strong></div>
                        <div class="list-group-item bg-transparent d-flex justify-content-between"><span class="text-muted">Greenhouse:</span><strong id="avh-greenhouse">—</strong></div>
                        <div class="list-group-item bg-transparent d-flex justify-content-between"><span class="text-muted">Harvested By (Farmer):</span><strong class="text-info" id="avh-farmer">—</strong></div>
                        <div class="list-group-item bg-transparent d-flex justify-content-between"><span class="text-muted">Pitas / Flush:</span><strong id="avh-flush">—</strong></div>
                        <div class="list-group-item bg-transparent d-flex justify-content-between"><span class="text-muted">Fresh Harvest Weight:</span><strong class="text-success" id="avh-weight">—</strong></div>
                        <div class="list-group-item bg-transparent d-flex justify-content-between"><span class="text-muted">Yield Efficiency (BE%):</span><strong id="avh-be">—</strong></div>
                        <div class="list-group-item bg-transparent d-flex justify-content-between"><span class="text-muted">Recorded Climate:</span><strong id="avh-climate">—</strong></div>
                        <div class="list-group-item bg-transparent d-flex justify-content-between"><span class="text-muted">Quality Grade:</span><strong id="avh-quality">—</strong></div>
                        <div class="list-group-item bg-transparent d-flex justify-content-between"><span class="text-muted">Harvest Date:</span><strong id="avh-date">—</strong></div>
                        <div class="list-group-item bg-transparent"><span class="text-muted d-block mb-1">Grower Notes:</span><div id="avh-notes">—</div></div>
                    </div>
                </div>
                <div class="modal-footer border-top border-secondary">
                    <button type="button" class="btn btn-sm btn-secondary" data-bs-dismiss="modal">Close</button>
                </div>
            </div>
        </div>
    </div>
@endsection

@push('scripts')
<script>
const adminBaseUrl = {!! json_encode(url('/admin')) !!};

function openEditAccountModal(id, name, email, role) {
    document.getElementById('editAccountForm').action = adminBaseUrl + '/users/' + id;
    document.getElementById('edit-acc-name').value = name;
    document.getElementById('edit-acc-email').value = email;
    document.getElementById('edit-acc-role').value = role || 'farmer';
    new bootstrap.Modal(document.getElementById('editAccountModal')).show();
}

function openResetPasswordModal(id, name) {
    document.getElementById('resetPasswordForm').action = adminBaseUrl + '/users/' + id + '/reset-password';
    document.getElementById('reset-acc-label').textContent = name;
    new bootstrap.Modal(document.getElementById('resetPasswordModal')).show();
}

function openAdminHarvestView(item) {
    document.getElementById('avh-batch').textContent = item.batch_name + ' (' + item.batch_id + ')';
    document.getElementById('avh-species').textContent = item.species;
    document.getElementById('avh-greenhouse').textContent = item.greenhouse;
    document.getElementById('avh-farmer').textContent = item.farmer;
    document.getElementById('avh-flush').textContent = item.flush;
    document.getElementById('avh-weight').textContent = item.weight;
    document.getElementById('avh-be').textContent = item.be;
    document.getElementById('avh-climate').textContent = item.climate;
    document.getElementById('avh-quality').textContent = item.quality;
    document.getElementById('avh-date').textContent = item.date;
    document.getElementById('avh-notes').textContent = item.notes;
    new bootstrap.Modal(document.getElementById('adminViewHarvestModal')).show();
}
</script>
@endpush
