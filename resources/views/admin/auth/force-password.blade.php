<!DOCTYPE html>
<html lang="fr">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="robots" content="noindex, nofollow">
    <title>Choisissez votre mot de passe — Admin {{ \App\Models\Setting::get('shop_name') }}</title>
    <link rel="icon" href="{{ \App\Models\Setting::imageUrl(\App\Models\Setting::get('favicon')) }}">
    <link href="https://fonts.googleapis.com/css2?family=Plus+Jakarta+Sans:wght@400;500;600;700;800&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="{{ asset('css/admin.css') }}?v={{ filemtime(public_path('css/admin.css')) }}">
    <link rel="stylesheet" href="{{ asset('css/admin-ui.css') }}?v={{ filemtime(public_path('css/admin-ui.css')) }}">
</head>
<body class="admin auth-page">
<main class="auth-card">
    <div class="auth-brand">
        <img src="{{ \App\Models\Setting::imageUrl(\App\Models\Setting::get('logo')) }}" alt="" width="64" height="56">
        <div><b>{{ \App\Models\Setting::get('shop_name') }}</b><small>Espace d’administration</small></div>
    </div>
    <h1>Choisissez votre mot de passe</h1>
    <p class="muted">Vous êtes connecté(e) avec un mot de passe provisoire. Par sécurité, choisissez dès maintenant votre propre mot de passe : {{ \App\Support\PasswordPolicy::hint() }}.</p>

    <form method="POST" action="{{ route('admin.password.change') }}" class="form">
        @csrf
        @method('PUT')
        <label class="field">
            <span>Nouveau mot de passe</span>
            <input type="password" name="password" required minlength="{{ \App\Support\PasswordPolicy::minLength() }}" autocomplete="new-password" @error('password') aria-invalid="true" @enderror>
            @error('password')<small class="err">{{ $message }}</small>@enderror
        </label>
        <label class="field">
            <span>Confirmez le mot de passe</span>
            <input type="password" name="password_confirmation" required autocomplete="new-password">
        </label>
        <button class="btn btn-primary btn-lg block">Enregistrer et continuer</button>
    </form>
    <form method="POST" action="{{ route('admin.logout') }}" style="margin-top:12px;text-align:center">
        @csrf
        <button class="auth-back" style="background:none;border:0;cursor:pointer">Se déconnecter</button>
    </form>
</main>
</body>
</html>
