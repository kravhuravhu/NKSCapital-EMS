@php
    // Self-contained on purpose: an error page must still render when Vite, the
    // database or the session is the thing that broke. No @vite, no route(), no auth queries.
    $page = $page ?? \App\Support\HttpStatus::for((int) ($code ?? 500));
    $code = $page['code'];
    $group = $page['group'];

    $message = $page['message'];
    // Only show developer-written messages for codes where they are meant for people.
    if (isset($exception) && in_array($code, [403, 409, 422, 423], true)) {
        $message = trim((string) $exception->getMessage()) ?: $message;
    }

    $tones = [
        'success'  => ['#1F9D61', '#E7F6EE', '#173F2B'],
        'redirect' => ['#2F6FDE', '#EAF1FD', '#17325F'],
        'client'   => ['#C8983B', '#FBF3E0', '#4A3710'],
        'server'   => ['#D64545', '#FCEBEB', '#5A1C1C'],
    ];
    [$accent, $soft, $deep] = $tones[$group] ?? $tones['client'];

    $labels = ['success' => 'Success', 'redirect' => 'Redirect', 'client' => 'Request problem', 'server' => 'Server problem'];

    $authed = false;
    try { $authed = auth()->check(); } catch (\Throwable $e) {}

    $actions = [];
    foreach ($page['actions'] as $key) {
        $actions[] = match ($key) {
            'home' => ['label' => $authed ? 'Back to dashboard' : 'Go to sign in', 'href' => url('/')],
            'login' => ['label' => 'Sign in', 'href' => url('/login')],
            'continue' => ['label' => 'Continue', 'href' => $page['target'] ?? url('/')],
            'reload' => ['label' => 'Try again', 'href' => '#reload'],
            'back' => ['label' => 'Go back', 'href' => '#back'],
            default => null,
        };
    }
    $actions = array_values(array_filter($actions));
    $autoRedirect = ($page['target'] ?? null) && $group === 'redirect';
@endphp
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="robots" content="noindex">
    <title>{{ $code }} · {{ $page['title'] }} | NKS Capital</title>
    @if ($autoRedirect)<meta http-equiv="refresh" content="3;url={{ $page['target'] }}">@endif
    <script>
        (function () {
            try {
                var t = localStorage.getItem('nks-theme');
                if (t === 'dark' || (!t && window.matchMedia('(prefers-color-scheme: dark)').matches)) document.documentElement.classList.add('dark');
            } catch (e) {}
        })();
    </script>
    @php $assetsReady = file_exists(public_path('hot')) || file_exists(public_path('build/manifest.json')); @endphp
    @if ($assetsReady)
        @vite(['resources/scss/app.scss'])
    @else
        {{-- Fallback so the page still looks right when the compiled CSS is missing (e.g. a broken deploy) --}}
        <style>
            :root { --nks-page:#FAFAF8; --nks-surface:#fff; --nks-ink:#1F2937; --nks-body:#4B5563; --nks-muted:#6B7280; --nks-border:#E5E5E0; --nks-elevated:#F5F5F2; --nks-gold:#C8A951; }
            html.dark { --nks-page:#0B1220; --nks-surface:#131C2E; --nks-ink:#F1F5F9; --nks-body:#CBD5E1; --nks-muted:#94A3B8; --nks-border:#26324A; --nks-elevated:#1A2438; }
            * { box-sizing:border-box; }
            body { margin:0; font-family:Inter,'Segoe UI',Roboto,Arial,sans-serif; line-height:1.5; }
            .nks-status-page { min-height:100vh; display:flex; flex-direction:column; align-items:center; justify-content:center; padding:32px 16px; background:var(--nks-page); color:var(--nks-ink); }
            .nks-status-brand { display:flex; align-items:center; gap:10px; margin-bottom:24px; }
            .nks-logo-mark { background:var(--nks-gold); color:#141B28; font-weight:800; font-size:12px; letter-spacing:.08em; padding:7px 12px; border-radius:6px; }
            .nks-brand-name { font-weight:800; font-size:18px; letter-spacing:.1em; }
            .nks-status-card { width:100%; max-width:480px; padding:36px 32px 32px; text-align:center; background:var(--nks-surface); border:1px solid var(--nks-border); border-top:4px solid var(--status-accent); border-radius:14px; }
            .nks-status-badge { display:inline-flex; align-items:center; gap:8px; padding:5px 12px; border-radius:999px; background:var(--status-soft); color:var(--status-deep); font-size:11px; font-weight:700; letter-spacing:.08em; text-transform:uppercase; }
            .nks-status-badge svg { width:14px; height:14px; stroke:var(--status-accent); }
            .nks-status-code { margin:18px 0 4px; font-size:72px; font-weight:800; line-height:1; color:var(--status-accent); }
            h1 { margin:0 0 10px; font-size:22px; }
            .nks-status-message { margin:0 0 8px; color:var(--nks-body); }
            .nks-status-hint { margin:0; font-size:13px; color:var(--nks-muted); }
            .nks-status-actions { display:flex; flex-wrap:wrap; justify-content:center; gap:10px; margin-top:26px; }
            .nks-btn { display:inline-flex; align-items:center; justify-content:center; padding:11px 20px; border-radius:8px; border:1px solid var(--nks-border); background:transparent; color:var(--nks-ink); font:600 14px inherit; font-family:inherit; text-decoration:none; cursor:pointer; }
            .nks-btn--primary { background:var(--status-accent); border-color:var(--status-accent); color:#fff; }
            .nks-status-meta { margin-top:22px; padding-top:16px; border-top:1px solid var(--nks-border); font-size:12px; color:var(--nks-muted); }
            .nks-status-foot { margin-top:22px; font-size:12px; color:var(--nks-muted); }
        </style>
    @endif
</head>
<body>
<div class="nks-status-page" style="--status-accent: {{ $accent }}; --status-soft: {{ $soft }}; --status-deep: {{ $deep }};">
    <div class="nks-status-brand"><span class="nks-logo-mark">NKS</span><span class="nks-brand-name">CAPITAL</span></div>

    <main class="nks-status-card" role="main">
        <span class="nks-status-badge">
            @if ($group === 'success')
                <svg viewBox="0 0 24 24" fill="none" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M20 6 9 17l-5-5"/></svg>
            @elseif ($group === 'redirect')
                <svg viewBox="0 0 24 24" fill="none" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M5 12h14M13 6l6 6-6 6"/></svg>
            @else
                <svg viewBox="0 0 24 24" fill="none" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M12 9v4M12 17h.01M10.3 3.9 1.8 18a2 2 0 0 0 1.7 3h17a2 2 0 0 0 1.7-3L13.7 3.9a2 2 0 0 0-3.4 0z"/></svg>
            @endif
            {{ $labels[$group] ?? 'Status' }}
        </span>

        <div class="nks-status-code">{{ $code }}</div>
        <h1>{{ $page['title'] }}</h1>
        <p class="nks-status-message">{{ $message }}</p>
        @if (! empty($page['hint']))<p class="nks-status-hint">{{ $page['hint'] }}</p>@endif

        @if ($actions)
            <div class="nks-status-actions">
                @foreach ($actions as $i => $action)
                    @if ($action['href'] === '#reload')
                        <button type="button" class="nks-btn {{ $i === 0 ? 'nks-btn--primary' : 'nks-btn--outline' }}" onclick="location.reload()">{{ $action['label'] }}</button>
                    @elseif ($action['href'] === '#back')
                        <button type="button" class="nks-btn {{ $i === 0 ? 'nks-btn--primary' : 'nks-btn--outline' }}" onclick="history.length > 1 ? history.back() : (location.href = '{{ url('/') }}')">{{ $action['label'] }}</button>
                    @else
                        <a class="nks-btn {{ $i === 0 ? 'nks-btn--primary' : 'nks-btn--outline' }}" href="{{ $action['href'] }}">{{ $action['label'] }}</a>
                    @endif
                @endforeach
            </div>
        @endif

        @if ($group === 'server' || $code === 419)
            <div class="nks-status-meta">Time: {{ now()->format('d M Y, H:i:s') }} · Quote this when contacting support.</div>
        @endif
    </main>

    <p class="nks-status-foot">&copy; {{ date('Y') }} NKS Capital (Pty) Ltd.</p>

    @if ($code === 503)
        <script>setTimeout(function () { location.reload(); }, 30000);</script>
    @endif
</div>
</body>
</html>
