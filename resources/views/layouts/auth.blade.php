@php
    $base = rtrim(request()->getSchemeAndHttpHost() . request()->getBaseUrl(), '/');
    $branding = \App\Services\BrandingService::get($base);
@endphp
<!DOCTYPE html>
<html lang="en" data-theme="{{ $branding['default_theme_mode'] }}">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <title>@yield('title', 'Sign in') — {{ $branding['brand_name'] }}</title>
    <link rel="icon" type="image/png" sizes="192x192" href="{{ $base }}/images/icon-192.png">
    <link rel="apple-touch-icon" href="{{ $base }}/images/icon-192.png">
    <link rel="manifest" href="{{ $base }}/manifest.json">
    <meta name="theme-color" content="{{ $branding['primary_hex'] }}">
    <meta name="apple-mobile-web-app-capable" content="yes">
    <meta name="apple-mobile-web-app-status-bar-style" content="black">
    <link href="{{ $base }}/vendor/bootstrap/5.3.2/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="{{ $base }}/vendor/fontawesome/6.4.0/css/all.min.css">
    <link rel="stylesheet" href="{{ $base }}/css/dashboard.css?v=44">
    <style>
        :root, html[data-theme="light"], html[data-theme="dark"] {
            --color-primary: {{ $branding['primary_hex'] }};
            --color-primary-dark: {{ $branding['primary_dark_hex'] }};
            --color-primary-light: rgba({{ $branding['primary_rgb'] }}, 0.14);
            --color-primary-glow: rgba({{ $branding['primary_rgb'] }}, 0.35);
            --color-accent: {{ $branding['accent_hex'] }};
            --accent: {{ $branding['primary_hex'] }};
        }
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
<body class="auth-layout d-flex align-items-center min-vh-100 py-4">
<div class="container" style="max-width: 420px;">
    <div class="text-center mb-4">
        <img src="{{ $branding['logo_url'] }}" alt="{{ $branding['brand_name'] }}" width="56" height="56" class="rounded-circle mb-2 shadow-sm" style="object-fit: cover;">
        <h1 class="h4 mb-1">{{ $branding['brand_name'] }}</h1>
        <p class="text-muted small mb-0">Smart Mushroom Chamber System</p>
    </div>
    <div class="card glass-card border-0 shadow">
        <div class="card-body p-4">
            @yield('content')
        </div>
    </div>
    <p class="text-center text-muted small mt-3 mb-0">@yield('footer-links')</p>
</div>
<script src="{{ $base }}/vendor/bootstrap/5.3.2/js/bootstrap.bundle.min.js"></script>
<script>
if ('serviceWorker' in navigator) {
    navigator.serviceWorker.register({!! json_encode($base . '/sw.js') !!}).catch(function(){});
}
</script>
@stack('scripts')
</body>
</html>
