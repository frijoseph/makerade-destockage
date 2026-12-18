@php
    use App\Models\Setting;
    use App\Support\Push;

    $pwaOn = (bool) Setting::get('pwa_enabled');
    $pushOn = Push::enabled();
    $admin = $admin ?? false;
    $fill = fn (string $key): string => Setting::interpolate((string) Setting::get($key));
    $config = [
        'enabled' => $pwaOn,
        'icon' => route('pwa.icon', ['size' => 192]),
        'install' => (! $admin && Setting::get('pwa_install_prompt')) ? [
            'on' => true,
            'delay' => (int) Setting::get('pwa_install_delay'),
            'cooldown' => (int) Setting::get('pwa_install_cooldown_days'),
            'title' => $fill('pwa_install_title'),
            'text' => $fill('pwa_install_text'),
            'button' => $fill('pwa_install_button'),
            'later' => $fill('pwa_install_later'),
            'ios' => $fill('pwa_ios_text'),
            'perks' => ['Accès en un geste', 'Alertes commandes', 'Marche hors connexion'],
            'done' => 'Application installée ✅',
        ] : ['on' => false],
        'push' => $pushOn ? [
            'keyUrl' => route('push.key'),
            'unsubscribeUrl' => route('push.unsubscribe'),
            'subscribeUrl' => $admin ? route('admin.push.subscribe') : null,
            'testUrl' => $admin ? route('admin.push.test') : null,
            'ok' => 'Notifications activées 🔔',
            'on' => 'Notifications activées ✓',
            'denied' => 'Notifications bloquées : autorisez-les dans les réglages du navigateur.',
            'ios' => 'Sur iPhone, installez d’abord l’application (Partager › Sur l’écran d’accueil) pour recevoir les notifications.',
            'adminOn' => 'Alertes de commande activées',
            'adminOff' => 'Activer les alertes de commande',
            'adminOffDone' => 'Alertes désactivées sur cet appareil.',
            'testSent' => 'Notification de test envoyée.',
        ] : null,
    ];
@endphp
@if ($pwaOn)
<script @nonce>window.MK_PWA = {!! json_encode($config, JSON_HEX_TAG | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) !!};</script>
<script src="{{ asset('js/pwa.js') }}?v={{ filemtime(public_path('js/pwa.js')) }}" defer></script>
@endif
