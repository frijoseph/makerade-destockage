<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
    <meta name="robots" content="noindex, nofollow">
    <meta name="theme-color" content="{{ $shop->theme_color }}">
    <title>{{ $shop->maintenance_title }} — {{ $shop->shop_name }}</title>
    <link rel="icon" href="{{ $shop->image('favicon') }}">
    <style>
        :root { --g: {{ $shop->theme_color }}; }
        * { box-sizing: border-box; }
        body { margin: 0; min-height: 100vh; min-height: 100dvh; display: grid; place-items: center; padding: 24px; font-family: system-ui, -apple-system, 'Segoe UI', Roboto, sans-serif; background: radial-gradient(circle at 50% 0, color-mix(in srgb, var(--g) 14%, #fff), #f4f8f4 60%); color: #14211a; text-align: center; }
        .top { position: fixed; top: 0; right: 0; padding: 14px 18px; z-index: 5; }
        .access { position: relative; }
        .access summary { list-style: none; cursor: pointer; display: inline-flex; align-items: center; gap: 8px; min-height: 42px; padding: 0 16px; border-radius: 999px; border: 1px solid color-mix(in srgb, var(--g) 35%, #fff); background: #fff; color: var(--g); font-weight: 700; font-size: 14px; box-shadow: 0 4px 14px rgba(0, 0, 0, .06); }
        .access summary::-webkit-details-marker { display: none; }
        .access summary:focus-visible, button:focus-visible, input:focus-visible { outline: 3px solid color-mix(in srgb, var(--g) 45%, #fff); outline-offset: 2px; }
        .access form { position: absolute; right: 0; top: calc(100% + 10px); width: min(300px, calc(100vw - 36px)); padding: 16px; border-radius: 16px; background: #fff; box-shadow: 0 18px 40px rgba(0, 0, 0, .16); text-align: left; animation: rise .25s ease both; }
        .access label { display: block; margin-bottom: 8px; font-size: 14px; font-weight: 700; }
        .access input { width: 100%; min-height: 46px; padding: 0 14px; border: 1px solid #cdd8d0; border-radius: 12px; font-size: 16px; }
        .access button { width: 100%; margin-top: 10px; min-height: 46px; border: 0; border-radius: 12px; background: var(--g); color: #fff; font-size: 15px; font-weight: 700; cursor: pointer; }
        .error { margin: 8px 0 0; color: #b42318; font-size: 13px; }
        .card { max-width: 460px; animation: rise .6s cubic-bezier(.2, .9, .3, 1) both; }
        .logo { width: 96px; height: 96px; object-fit: contain; margin-bottom: 16px; }
        .gear { width: 68px; height: 68px; margin: 0 auto 18px; border-radius: 50%; display: grid; place-items: center; background: color-mix(in srgb, var(--g) 14%, #fff); font-size: 32px; animation: pulse 2.4s ease-in-out infinite; }
        h1 { font-size: 1.75rem; margin: 0 0 12px; }
        p { margin: 0 0 14px; color: #4b5c52; line-height: 1.6; white-space: pre-line; }
        .eta { display: inline-block; margin: 4px 0 18px; padding: 8px 16px; border-radius: 999px; background: color-mix(in srgb, var(--g) 12%, #fff); color: var(--g); font-weight: 700; font-size: 14px; }
        .contact { margin-top: 10px; font-size: 14px; color: #5b6b61; }
        .contact a { color: var(--g); font-weight: 700; text-decoration: none; }
        @keyframes rise { from { opacity: 0; transform: translateY(18px); } }
        @keyframes pulse { 50% { transform: scale(1.08); } }
        @media (prefers-reduced-motion: reduce) { * { animation: none !important; } }
    </style>
</head>
<body>
    @if ($canUnlock)
        <div class="top">
            <details class="access" @if ($errors->has('password')) open @endif>
                <summary>
                    <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><rect x="4" y="11" width="16" height="10" rx="2"/><path d="M8 11V8a4 4 0 0 1 8 0v3"/></svg>
                    {{ $shop->maintenance_access_label }}
                </summary>
                <form method="POST" action="{{ route('maintenance.access') }}">
                    @csrf
                    <label for="maintenance-password">Mot de passe</label>
                    <input id="maintenance-password" type="password" name="password" required autocomplete="current-password" @if ($errors->has('password')) autofocus @endif>
                    @error('password')<p class="error" role="alert">{{ $message }}</p>@enderror
                    <button type="submit">Entrer</button>
                </form>
            </details>
        </div>
    @endif

    <main class="card">
        <img class="logo" src="{{ $shop->image('logo') }}" alt="{{ $shop->shop_name }}">
        <div class="gear" aria-hidden="true">🛠️</div>
        <h1>{{ $shop->maintenance_title }}</h1>
        <p>{{ \App\Models\Setting::interpolate((string) $shop->maintenance_message) }}</p>
        @if (filled($shop->maintenance_eta))
            <div class="eta">{{ $shop->maintenance_eta }}</div>
        @endif
        @if ($shop->maintenance_show_contact && (filled($shop->contact_phone) || filled($shop->contact_email)))
            <div class="contact">
                Une question ?
                @if (filled($shop->contact_phone))<a href="tel:{{ preg_replace('/[^\d+]/', '', (string) $shop->contact_phone) }}">{{ $shop->contact_phone }}</a>@endif
                @if (filled($shop->contact_phone) && filled($shop->contact_email)) · @endif
                @if (filled($shop->contact_email))<a href="mailto:{{ $shop->contact_email }}">{{ $shop->contact_email }}</a>@endif
            </div>
        @endif
    </main>
</body>
</html>
