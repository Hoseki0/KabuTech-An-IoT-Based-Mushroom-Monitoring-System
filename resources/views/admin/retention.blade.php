@extends('layouts.admin')

@section('title', 'Admin — Data Retention')

@push('styles')
<style>
    .stat-pill {
        display: inline-flex;
        align-items: center;
        gap: .5rem;
        padding: .55rem 1.1rem;
        border-radius: 999px;
        font-size: .82rem;
        font-weight: 600;
        border: 1px solid var(--color-border);
        background: var(--color-surface);
    }
    .stat-pill .pill-val {
        font-size: 1.25rem;
        font-weight: 700;
        color: var(--color-accent);
    }
    .stat-pill.danger .pill-val { color: #ef5350; }
    .retention-card { max-width: 820px; }
    .meta-row { font-size: .8rem; color: var(--color-text-muted); }
</style>
@endpush

@section('content')
<div class="retention-card">
    <div class="d-flex flex-wrap gap-3 mb-4">
        <div class="stat-pill">
            <i class="fas fa-database text-muted"></i>
            <span>Total sensor rows</span>
            <span class="pill-val">{{ number_format($totalRows) }}</span>
        </div>
        <div class="stat-pill {{ $eligibleRows > 0 ? 'danger' : '' }}">
            <i class="fas fa-box-archive text-muted"></i>
            <span>Older than cutoff</span>
            <span class="pill-val">{{ number_format($eligibleRows) }}</span>
        </div>
        @if ($oldestRow)
        <div class="stat-pill">
            <i class="fas fa-clock-rotate-left text-muted"></i>
            <span>Oldest record</span>
            <span class="pill-val" style="font-size:.95rem;">{{ \Carbon\Carbon::parse($oldestRow)->diffForHumans() }}</span>
        </div>
        @endif
    </div>

    <div class="card glass-card mb-4">
        <div class="card-header d-flex align-items-center gap-2">
            <i class="fas fa-sliders"></i>
            <span class="fw-semibold">Data Retention</span>
        </div>
        <div class="card-body">
            <form method="post" action="{{ route('admin.retention.update') }}" class="row g-3 align-items-end">
                @csrf
                <div class="col-sm-6">
                    <label for="retention_days" class="form-label small">Retention Window (days)</label>
                    <input type="number" id="retention_days" name="retention_days"
                           class="form-control"
                           value="{{ $days }}" min="7" max="3650" required>
                </div>
                <div class="col-sm-6">
                    <div class="p-2 px-3 rounded border border-secondary">
                        <div class="small text-muted">Cutoff Date</div>
                        <div class="fw-semibold">{{ now()->subDays($days)->toFormattedDateString() }}</div>
                    </div>
                </div>
                <div class="col-12">
                    <button type="submit" class="btn btn-sm btn-success px-4">
                        <i class="fas fa-save me-2"></i>Save
                    </button>
                </div>
            </form>
        </div>
    </div>

    <div class="card glass-card mb-4">
        <div class="card-header d-flex align-items-center gap-2">
            <i class="fas fa-broom"></i>
            <span class="fw-semibold">Log Cleanup</span>
        </div>
        <div class="card-body d-flex flex-wrap align-items-center justify-content-between gap-3">
            <div class="small text-muted">
                @if($eligibleRows > 0)<span class="text-warning fw-semibold">{{ number_format($eligibleRows) }} rows eligible</span>@else<span class="text-success">No expired rows</span>@endif
            </div>
            <form method="post" action="{{ route('admin.retention.prune') }}"
                  onsubmit="return confirm('Clean up {{ number_format($eligibleRows) }} sensor log row(s) older than {{ $days }} days?')">
                @csrf
                <button type="submit" class="btn btn-sm btn-outline-warning px-4" {{ $eligibleRows === 0 ? 'disabled' : '' }}>
                    <i class="fas fa-broom me-2"></i>Run Cleanup
                </button>
            </form>
        </div>
    </div>
</div>
@endsection
