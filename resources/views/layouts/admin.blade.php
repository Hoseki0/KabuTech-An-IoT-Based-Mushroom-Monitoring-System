@php
    $base = rtrim(request()->getSchemeAndHttpHost() . request()->getBaseUrl(), '/');
    $branding = $branding ?? \App\Services\BrandingService::get($base);
    $activeAdmin = auth('admin')->user() ?? auth('web')->user();
@endphp
<!DOCTYPE html>
<html lang="en" data-theme="{{ $branding['default_theme_mode'] }}">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <title>@yield('title', 'Admin Panel') — {{ $branding['brand_name'] }}</title>
    <link href="{{ $base }}/vendor/bootstrap/5.3.2/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="{{ $base }}/vendor/fontawesome/6.4.0/css/all.min.css">
    <link rel="stylesheet" href="{{ $base }}/css/dashboard.css?v=49">
    <style>
        :root, html[data-theme="light"], html[data-theme="dark"] {
            --color-primary: {{ $branding['primary_hex'] }};
            --color-primary-dark: {{ $branding['primary_dark_hex'] }};
            --color-primary-light: rgba({{ $branding['primary_rgb'] }}, 0.14);
            --color-primary-glow: rgba({{ $branding['primary_rgb'] }}, 0.35);
            --color-accent: {{ $branding['accent_hex'] }};
            --accent: {{ $branding['primary_hex'] }};
        }
        .badge-verified   { background: #dcfce7; color:#15803d; border:1px solid #bbf7d0; }
        .badge-pending    { background: #fef9c3; color:#a16207; border:1px solid #fde047; }
        .badge-inactive   { background: #fee2e2; color:#b91c1c; border:1px solid #fecaca; }
        .admin-section    { scroll-margin-top: 84px; }
        @stack('styles')
    </style>
    <script>
    (function(){
        try {
            var t = localStorage.getItem('kabutech-theme');
            if (t === 'light' || t === 'dark') {
                document.documentElement.setAttribute('data-theme', t);
            }
        } catch (e) {}
    })();
    </script>
</head>
<body>
<header class="site-header" role="banner">
    <div class="header-inner">
        <div class="header-brand">
            <button class="sidebar-toggle-btn" id="adminSidebarToggleBtn" aria-label="Toggle admin sidebar" title="Toggle sidebar">
                <i class="fas fa-bars"></i>
            </button>
            <img src="{{ $branding['logo_url'] }}" alt="{{ $branding['brand_name'] }}" class="navbar-logo" width="38" height="38" style="object-fit: cover;">
            <span class="header-brand-name">{{ $branding['brand_name'] }} <span class="badge bg-success ms-1" style="font-size: 0.68rem;">Admin</span></span>
        </div>
        <div class="header-actions">
            <span class="d-none d-md-inline-flex align-items-center gap-2 px-3 py-1 rounded-pill border border-success border-opacity-25 bg-success bg-opacity-10 small fw-semibold">
                <i class="fas fa-user-shield text-success"></i>
                <span>Welcome, {{ $activeAdmin?->name ?? 'Admin' }}</span>
            </span>
            <button class="header-icon-btn theme-toggle-btn" type="button" id="adminThemeToggleBtn" title="Toggle Light / Dark Mode">
                <i class="fas fa-sun" id="adminThemeIcon"></i>
            </button>
            <a href="{{ route('dashboard') }}" class="btn btn-sm btn-outline-success py-1 px-3">
                <i class="fas fa-gauge-high me-1"></i>Chamber Dashboard
            </a>
            <form method="post" action="{{ route('logout') }}" class="d-inline">
                @csrf
                <button type="submit" class="btn btn-sm btn-outline-danger py-1 px-2" title="Sign out">
                    <i class="fas fa-sign-out-alt"></i>
                </button>
            </form>
        </div>
    </div>
</header>

<div class="page-wrapper" id="adminPageWrapper">
    <div class="sidebar-backdrop" id="adminSidebarBackdrop" aria-hidden="true"></div>

    <!-- Dedicated Admin Side Navigation Bar -->
    <aside class="sidebar" id="adminSidebar" aria-label="Admin navigation sidebar">
        <nav class="sidebar-nav">
            <div class="sidebar-section-title">Farm Monitor</div>
            <ul class="sidebar-menu">
                <li>
                    <a href="{{ route('dashboard') }}" class="sidebar-link">
                        <span class="sidebar-icon"><i class="fas fa-gauge-high"></i></span>
                        <span class="sidebar-label">Live Chamber</span>
                    </a>
                </li>
            </ul>

            <div class="sidebar-section-title">Admin Panel</div>
            <ul class="sidebar-menu">
                <li>
                    <a href="{{ route('admin.index') }}#admin-accounts" class="sidebar-link {{ request()->routeIs('admin.index') ? 'active' : '' }}" data-admin-nav="#admin-accounts">
                        <span class="sidebar-icon"><i class="fas fa-user-shield"></i></span>
                        <span class="sidebar-label">Admin</span>
                    </a>
                </li>
                <li>
                    <a href="{{ route('admin.index') }}#admin-mushrooms" class="sidebar-link" data-admin-nav="#admin-mushrooms">
                        <span class="sidebar-icon"><i class="fas fa-seedling"></i></span>
                        <span class="sidebar-label">Mushroom Types</span>
                    </a>
                </li>
                <li>
                    <a href="{{ route('admin.index') }}#admin-inventory" class="sidebar-link" data-admin-nav="#admin-inventory">
                        <span class="sidebar-icon"><i class="fas fa-basket-shopping"></i></span>
                        <span class="sidebar-label">Harvested Inventory</span>
                    </a>
                </li>
                <li>
                    <a href="{{ route('admin.index') }}#admin-branding" class="sidebar-link" data-admin-nav="#admin-branding">
                        <span class="sidebar-icon"><i class="fas fa-palette"></i></span>
                        <span class="sidebar-label">Theme &amp; Logo</span>
                    </a>
                </li>
                <li>
                    <a href="{{ route('admin.index') }}#admin-archive" class="sidebar-link" data-admin-nav="#admin-archive">
                        <span class="sidebar-icon"><i class="fas fa-box-archive"></i></span>
                        <span class="sidebar-label">Archive Panel</span>
                        @if (!empty($archivedTotalCount))
                            <span class="badge bg-warning text-dark ms-auto" style="font-size:0.68rem;">{{ $archivedTotalCount }}</span>
                        @endif
                    </a>
                </li>
                <li>
                    <a href="{{ route('admin.retention.index') }}" class="sidebar-link {{ request()->routeIs('admin.retention.*') ? 'active' : '' }}">
                        <span class="sidebar-icon"><i class="fas fa-database"></i></span>
                        <span class="sidebar-label">Data Retention</span>
                    </a>
                </li>
            </ul>
        </nav>
    </aside>

    <main class="main-content" id="adminMainContent">
        <div class="container-fluid py-3 px-3 px-lg-4">
            @if (session('status'))
                <div class="alert alert-success alert-dismissible fade show mb-3" role="alert">
                    <i class="fas fa-check-circle me-2"></i>{{ session('status') }}
                    <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
                </div>
            @endif
            @if ($errors->any())
                <div class="alert alert-danger alert-dismissible fade show mb-3" role="alert">
                    <i class="fas fa-circle-exclamation me-2"></i>{{ $errors->first() }}
                    <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
                </div>
            @endif

            @yield('content')
        </div>
    </main>
</div>

<script src="{{ $base }}/vendor/bootstrap/5.3.2/js/bootstrap.bundle.min.js"></script>

{{-- Floating Pop-Up Toast Feedback for Archive / Restore / Admin Actions --}}
@if (session('status') || $errors->any())
<div class="toast-container position-fixed top-0 end-0 p-3" style="z-index: 1090;">
    <div id="adminFeedbackToast" class="toast align-items-center text-white border-0 shadow-lg {{ $errors->any() ? 'bg-danger' : 'bg-success' }}" role="alert" aria-live="assertive" aria-atomic="true">
        <div class="d-flex">
            <div class="toast-body fw-semibold">
                <i class="fas {{ $errors->any() ? 'fa-circle-exclamation' : 'fa-circle-check' }} me-2"></i>
                {{ $errors->any() ? $errors->first() : session('status') }}
            </div>
            <button type="button" class="btn-close btn-close-white me-2 m-auto" data-bs-dismiss="toast" aria-label="Close"></button>
        </div>
    </div>
</div>
<script>
document.addEventListener('DOMContentLoaded', function() {
    var toastEl = document.getElementById('adminFeedbackToast');
    if (toastEl && typeof bootstrap !== 'undefined' && bootstrap.Toast) {
        new bootstrap.Toast(toastEl, { delay: 5000 }).show();
    }
});
</script>
@endif
<script>
(function(){
    var wrapper = document.getElementById('adminPageWrapper');
    var toggleBtn = document.getElementById('adminSidebarToggleBtn');
    var backdrop = document.getElementById('adminSidebarBackdrop');
    if (toggleBtn && wrapper) {
        toggleBtn.addEventListener('click', function(){
            if (window.innerWidth <= 991.98) {
                wrapper.classList.toggle('sidebar-mobile-open');
            } else {
                wrapper.classList.toggle('sidebar-collapsed');
            }
        });
    }
    if (backdrop && wrapper) {
        backdrop.addEventListener('click', function(){
            wrapper.classList.remove('sidebar-mobile-open');
        });
    }

    var themeBtn = document.getElementById('adminThemeToggleBtn');
    var themeIcon = document.getElementById('adminThemeIcon');
    function syncIcon() {
        var isLight = document.documentElement.getAttribute('data-theme') === 'light';
        if (themeIcon) {
            themeIcon.className = isLight ? 'fas fa-moon' : 'fas fa-sun';
        }
    }
    syncIcon();
    if (themeBtn) {
        themeBtn.addEventListener('click', function(){
            var next = document.documentElement.getAttribute('data-theme') === 'light' ? 'dark' : 'light';
            document.documentElement.setAttribute('data-theme', next);
            try { localStorage.setItem('kabutech-theme', next); } catch (e) {}
            syncIcon();
        });
    }

    document.querySelectorAll('[data-admin-nav]').forEach(function(link) {
        link.addEventListener('click', function() {
            document.querySelectorAll('#adminSidebar .sidebar-link').forEach(function(l){ l.classList.remove('active'); });
            link.classList.add('active');
            if (wrapper) wrapper.classList.remove('sidebar-mobile-open');
        });
    });
})();
</script>
@stack('scripts')
</body>
</html>
