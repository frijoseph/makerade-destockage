<!DOCTYPE html>
<html lang="fr">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="robots" content="noindex, nofollow">
    <title>Connexion — Admin {{ \App\Models\Setting::get('shop_name') }}</title>
    <link rel="icon" href="{{ \App\Models\Setting::imageUrl(\App\Models\Setting::get('favicon')) }}">
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Plus+Jakarta+Sans:wght@400;500;600;700;800&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="{{ asset('css/admin.css') }}?v={{ filemtime(public_path('css/admin.css')) }}">
    <link rel="stylesheet" href="{{ asset('css/admin-ui.css') }}?v={{ filemtime(public_path('css/admin-ui.css')) }}">
    <script @nonce>try{navigator.serviceWorker&&navigator.serviceWorker.getRegistrations().then(function(l){l.forEach(function(r){if(new URL(r.scope).pathname==='/')r.unregister()})})}catch(e){}</script>
    <script @nonce>try{var t=localStorage.getItem('mk_admin_theme');if(t)document.documentElement.dataset.theme=t}catch(e){}</script>
</head>
<body class="admin auth-page">
<main class="auth-card">
    <div class="auth-brand">
        <img src="{{ \App\Models\Setting::imageUrl(\App\Models\Setting::get('logo')) }}" alt="" width="64" height="56">
        <div><b>{{ \App\Models\Setting::get('shop_name') }}</b><small>Espace d’administration</small></div>
    </div>
    <h1>Bon retour 👋</h1>
    <p class="muted">Connectez-vous pour gérer commandes, produits et stock.</p>

    @if (session('status'))<p class="muted" role="status" style="color:var(--accent,#15803d);font-weight:600">{{ session('status') }}</p>@endif

    <form method="POST" action="{{ route('admin.login.store') }}" class="form">
        @csrf
        <label class="field">
            <span>E-mail</span>
            <input type="email" name="email" value="{{ old('email') }}" required autocomplete="username" inputmode="email" autocapitalize="off" autocorrect="off" spellcheck="false" @error('email') aria-invalid="true" @enderror>
            @error('email')<small class="err">{{ $message }}</small>@enderror
        </label>
        <label class="field">
            <span>Mot de passe</span>
            <span class="pw-wrap"><input type="password" name="password" required autocomplete="current-password" autocapitalize="off"><button type="button" class="pw-eye" data-pw-eye aria-label="Afficher le mot de passe" aria-pressed="false">Afficher</button></span>
            @error('password')<small class="err">{{ $message }}</small>@enderror
        </label>
        <label class="check"><input type="checkbox" name="remember" value="1"> Rester connecté</label>
        <button class="btn btn-primary btn-lg block" data-submit>Se connecter</button>
    </form>
    <a href="{{ route('home') }}" class="auth-back"><x-admin.icon name="chev-left" :size="16" /> Retour à la boutique</a>
</main>
<script @nonce>
(function () {
    // curseur dans l'e-mail sur ordinateur seulement : sur mobile le clavier masquerait le formulaire
    if (!matchMedia('(pointer: coarse)').matches) { var e = document.querySelector('[name=email]'); if (e) e.focus(); }
    var eye = document.querySelector('[data-pw-eye]'), pw = document.querySelector('[name=password]');
    if (eye) eye.addEventListener('click', function () {
        var show = pw.type === 'password'; pw.type = show ? 'text' : 'password';
        eye.textContent = show ? 'Masquer' : 'Afficher'; eye.setAttribute('aria-pressed', show);
        eye.setAttribute('aria-label', show ? 'Masquer le mot de passe' : 'Afficher le mot de passe');
    });
    var f = document.querySelector('form.form');
    if (f) f.addEventListener('submit', function () { var b = f.querySelector('[data-submit]'); if (b) { b.disabled = true; b.textContent = 'Connexion…'; } });
})();
</script>
</body>
</html>
