<?php

namespace App\Support\Mail;

use App\Models\Setting;
use Illuminate\Support\Facades\Mail;

/**
 * Applies the e-mail settings saved in the admin on top of the .env configuration (SMTP server, sender).
 */
class MailSettings
{
    /**
     * Ready-made SMTP settings of the common mailboxes, so the shop owner only types an address and a password.
     *
     * @var array<string, array{label: string, host: string, port: int, encryption: string}>
     */
    public const PROVIDERS = [
        'gmail' => ['label' => 'Gmail', 'host' => 'smtp.gmail.com', 'port' => 587, 'encryption' => 'tls'],
        'yahoo' => ['label' => 'Yahoo Mail', 'host' => 'smtp.mail.yahoo.com', 'port' => 465, 'encryption' => 'ssl'],
        'outlook' => ['label' => 'Outlook / Hotmail / Microsoft 365', 'host' => 'smtp-mail.outlook.com', 'port' => 587, 'encryption' => 'tls'],
        'icloud' => ['label' => 'iCloud Mail', 'host' => 'smtp.mail.me.com', 'port' => 587, 'encryption' => 'tls'],
        'zoho' => ['label' => 'Zoho Mail', 'host' => 'smtp.zoho.com', 'port' => 465, 'encryption' => 'ssl'],
    ];

    /**
     * @return array<string, string>
     */
    public static function providerOptions(): array
    {
        return array_map(fn (array $provider): string => $provider['label'], self::PROVIDERS) + ['custom' => 'Autre serveur SMTP (réglages manuels)'];
    }

    public static function apply(): void
    {
        $preset = self::PROVIDERS[(string) Setting::get('mail_provider')] ?? null;
        $username = trim((string) Setting::get('mail_username'));
        // Gmail, Yahoo… refuse an expéditeur différent de l'adresse connectée : à défaut, on prend l'identifiant
        $from = trim((string) Setting::get('mail_from_address')) ?: ($preset && str_contains($username, '@') ? $username : '');
        $host = $preset['host'] ?? trim((string) Setting::get('mail_host'));
        $useSmtp = Setting::get('mail_mode') === 'smtp' && $host !== '';

        if ($from !== '') {
            config([
                'mail.from.address' => $from,
                'mail.from.name' => Setting::interpolate((string) Setting::get('mail_from_name')) ?: config('mail.from.name'),
            ]);
        }

        if (! $useSmtp) {
            return;
        }

        config([
            'mail.default' => 'smtp',
            'mail.mailers.smtp' => array_merge((array) config('mail.mailers.smtp'), [
                'transport' => 'smtp',
                'host' => $host,
                'port' => $preset['port'] ?? (int) Setting::get('mail_port'),
                'scheme' => ($preset['encryption'] ?? Setting::get('mail_encryption')) === 'ssl' ? 'smtps' : 'smtp',
                'username' => $username ?: null,
                'password' => (string) Setting::get('mail_password') ?: null,
                'timeout' => 10,
            ]),
        ]);

        Mail::purge('smtp');
    }
}
