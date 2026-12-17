<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <meta name="theme-color" content="#000000">
    <title>@yield('title', 'Dashboard') — PostPilot</title>
    <script>document.documentElement.dataset.theme = localStorage.getItem('postpilot.theme') || 'light'</script>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Bricolage+Grotesque:opsz,wght@12..96,700;12..96,800&family=Hanken+Grotesk:wght@400;500;600;700&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="{{ asset('css/app.css') }}?v={{ filemtime(public_path('css/app.css')) }}">
</head>
<body>
@php
    $user = auth()->user();
    $initials = collect(preg_split('/\s+/', trim($user->name)))
        ->filter()
        ->take(2)
        ->map(fn ($part) => mb_strtoupper(mb_substr($part, 0, 1)))
        ->implode('');
@endphp

<header class="site-header">
    <div class="wrap header-inner">
        <a class="brand" href="{{ route('dashboard') }}">
            <span class="brand-mark">
                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M22 2 11 13"/><path d="m22 2-7 20-4-9-9-4Z"/></svg>
            </span>
            <span>
                <span class="brand-name">PostPilot</span>
                <span class="brand-sub">Scheduled publishing</span>
            </span>
        </a>

        <nav class="site-nav" aria-label="Main navigation">
            <a href="{{ route('dashboard') }}" @if (request()->routeIs('dashboard')) aria-current="page" @endif>Dashboard</a>
            <a href="{{ route('posts.index') }}" @if (request()->routeIs('posts.*')) aria-current="page" @endif>Scheduled posts</a>
            <a href="{{ route('connections.index') }}" @if (request()->routeIs('connections.*')) aria-current="page" @endif>Connections</a>
            <a href="{{ route('deliveries.index') }}" @if (request()->routeIs('deliveries.*')) aria-current="page" @endif>Deliveries</a>
        </nav>

        <div class="header-actions">
            <button type="button" class="icon-btn" id="theme-toggle" aria-label="Toggle light or dark theme" title="Toggle theme">
                <svg class="theme-icon-moon" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M12 3a6 6 0 0 0 9 9 9 9 0 1 1-9-9Z"/></svg>
                <svg class="theme-icon-sun" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><circle cx="12" cy="12" r="4"/><path d="M12 2v2M12 20v2M4.93 4.93l1.41 1.41M17.66 17.66l1.41 1.41M2 12h2M20 12h2M6.34 17.66l-1.41 1.41M19.07 4.93l-1.41 1.41"/></svg>
            </button>

            <span class="header-user" title="{{ $user->name }} &lt;{{ $user->email }}&gt;">
                <span class="avatar">{{ $initials ?: 'U' }}</span>
                <span class="header-user-name">{{ $user->name }}</span>
            </span>

            <form method="POST" action="{{ route('logout') }}">
                @csrf
                <button type="submit" class="icon-btn icon-btn-sm" aria-label="Sign out" title="Sign out">
                    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M9 21H5a2 2 0 0 1-2-2V5a2 2 0 0 1 2-2h4"/><path d="m16 17 5-5-5-5"/><path d="M21 12H9"/></svg>
                </button>
            </form>
        </div>
    </div>
</header>

<main class="wrap page">
    <div class="page-head">
        <div>
            <span class="cat-label">@yield('kicker', 'Workspace')</span>
            <h1 class="page-title">@yield('title', 'Dashboard')</h1>
            @hasSection('subtitle')
                <p class="page-lead">@yield('subtitle')</p>
            @endif
        </div>
        <div class="page-actions">
            @yield('actions')
        </div>
    </div>

    @if (session('status'))
        <div class="alert alert-success" role="status">{{ session('status') }}</div>
    @endif
    @if (session('error'))
        <div class="alert alert-error" role="alert">{{ session('error') }}</div>
    @endif

    @yield('content')
</main>

<footer class="site-footer">
    <div class="wrap footer-bottom">
        <span>© 2026 PostPilot — scheduled publishing for Discord &amp; X.</span>
        <span>Laravel · Blade · SQLite queue</span>
    </div>
</footer>

<script>
(function () {
    var root = document.documentElement;
    var btn = document.getElementById('theme-toggle');
    if (!btn) return;
    btn.addEventListener('click', function () {
        var next = root.dataset.theme === 'dark' ? 'light' : 'dark';
        root.dataset.theme = next;
        try { localStorage.setItem('postpilot.theme', next); } catch (e) {}
    });
})();
</script>
@stack('scripts')
</body>
</html>
