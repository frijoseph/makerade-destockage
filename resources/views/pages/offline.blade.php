<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
    <meta name="theme-color" content="{{ $shop->theme_color }}">
    <title>Hors connexion — {{ $shop->shop_name }}</title>
    <style>
        :root { --g: {{ $shop->theme_color }}; }
        * { box-sizing: border-box; }
        body { margin: 0; min-height: 100vh; min-height: 100dvh; display: grid; place-items: center; padding: 24px; font-family: system-ui, -apple-system, 'Segoe UI', Roboto, sans-serif; background: #f4f8f4; color: #14211a; text-align: center; }
        .card { max-width: 380px; animation: rise .6s cubic-bezier(.2, .9, .3, 1) both; }
        img { width: 84px; height: 84px; object-fit: contain; margin-bottom: 14px; }
        .wave { width: 64px; height: 64px; margin: 0 auto 16px; border-radius: 50%; display: grid; place-items: center; background: color-mix(in srgb, var(--g) 14%, #fff); color: var(--g); font-size: 30px; animation: pulse 2.2s ease-in-out infinite; }
        h1 { font-size: 1.5rem; margin: 0 0 8px; }
        p { margin: 0 0 22px; color: #5b6b61; line-height: 1.5; }
        button { min-height: 48px; padding: 0 28px; border: 0; border-radius: 14px; background: var(--g); color: #fff; font-size: 16px; font-weight: 700; cursor: pointer; }
        @keyframes rise { from { opacity: 0; transform: translateY(20px); } }
        @keyframes pulse { 50% { transform: scale(1.08); } }
        @media (prefers-reduced-motion: reduce) { * { animation: none !important; } }
    </style>
</head>
<body>
    <div class="card">
        <img src="{{ $shop->image('logo') }}" alt="">
        <div class="wave" aria-hidden="true">📡</div>
        <h1>Vous êtes hors connexion</h1>
        <p>Impossible de joindre {{ $shop->shop_name }} pour le moment. Vérifiez votre réseau, puis réessayez : votre panier est conservé.</p>
        <button type="button" data-act="reload">Réessayer</button>
    </div>
<script @nonce>document.addEventListener('click',function(e){var b=e.target.closest('[data-act]');if(!b)return;var a=b.dataset.act;if(a==='print')window.print();else if(a==='close')window.close();else if(a==='reload')location.reload();});</script>
</body>
</html>
