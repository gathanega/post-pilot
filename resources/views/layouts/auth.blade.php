<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="theme-color" content="#000000">
    <title>@yield('title') — PostPilot</title>
    <script>document.documentElement.dataset.theme = localStorage.getItem('postpilot.theme') || 'light'</script>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Bricolage+Grotesque:opsz,wght@12..96,700;12..96,800&family=Hanken+Grotesk:wght@400;500;600;700&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="{{ asset('css/app.css') }}">
</head>
<body>
<header class="site-header">
    <div class="wrap header-inner">
        <a class="brand" href="{{ url('/') }}">
            <span class="brand-mark">
                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M22 2 11 13"/><path d="m22 2-7 20-4-9-9-4Z"/></svg>
            </span>
            <span>
                <span class="brand-name">PostPilot</span>
                <span class="brand-sub">Scheduled publishing</span>
            </span>
        </a>
        <div class="header-actions">
            <button type="button" class="icon-btn" id="theme-toggle" aria-label="Toggle light or dark theme" title="Toggle theme">
                <svg class="theme-icon-moon" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M12 3a6 6 0 0 0 9 9 9 9 0 1 1-9-9Z"/></svg>
                <svg class="theme-icon-sun" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><circle cx="12" cy="12" r="4"/><path d="M12 2v2M12 20v2M4.93 4.93l1.41 1.41M17.66 17.66l1.41 1.41M2 12h2M20 12h2M6.34 17.66l-1.41 1.41M19.07 4.93l-1.41 1.41"/></svg>
            </button>
            <a class="btn btn-sm btn-ghost" href="{{ url('/') }}">← Back to home</a>
        </div>
    </div>
</header>

<main class="wrap auth-page">
    <div class="auth-wrap">
        <div class="page-head auth-head">
            <div>
                <span class="cat-label">@yield('kicker')</span>
                <h1 class="page-title">@yield('title')</h1>
                <p class="page-lead">@yield('subtitle')</p>
            </div>
        </div>

        @if ($errors->any())
            <div class="alert alert-error" role="alert">
                <div>
                    <strong>Please check the form:</strong>
                    <ul>
                        @foreach ($errors->all() as $error)
                            <li>{{ $error }}</li>
                        @endforeach
                    </ul>
                </div>
            </div>
        @endif

        @yield('form')
    </div>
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
