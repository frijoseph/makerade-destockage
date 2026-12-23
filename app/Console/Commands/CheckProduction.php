<?php

namespace App\Console\Commands;

use App\Models\Setting;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\File;

#[Signature('app:production-check')]
#[Description('Vérifie les réglages sensibles avant (ou après) une mise en production')]
class CheckProduction extends Command
{
    /**
     * Prints one line per check and fails when something blocks a safe production.
     */
    public function handle(): int
    {
        $url = (string) config('app.url');
        $checks = [
            ['APP_ENV = production', config('app.env') === 'production', true],
            ['APP_DEBUG désactivé', ! config('app.debug'), true],
            ['APP_KEY définie', filled(config('app.key')), true],
            ['APP_URL en https', str_starts_with($url, 'https://'), true],
            ['Cookies de session « secure »', (bool) config('session.secure'), true],
            ['Sessions chiffrées', (bool) config('session.encrypt'), false],
            ['Hôtes autorisés (TRUSTED_HOSTS)', filled(env('TRUSTED_HOSTS')), false],
            ['E-mails réellement envoyés (MAIL_MAILER ≠ log)', ! in_array(config('mail.default'), ['log', 'array'], true), false],
            ['Lien storage présent', File::exists(public_path('storage')), false],
            ['Mot de passe : 8 caractères minimum', (int) Setting::get('password_min_length') >= 8, false],
        ];

        $blocking = 0;

        foreach ($checks as [$label, $ok, $required]) {
            $this->line(($ok ? '  <info>OK</info>     ' : ($required ? '  <error>ÉCHEC</error>  ' : '  <comment>À voir</comment> ')).$label);
            $blocking += ! $ok && $required ? 1 : 0;
        }

        return $blocking === 0 ? self::SUCCESS : self::FAILURE;
    }
}
