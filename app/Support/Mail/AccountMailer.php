<?php

namespace App\Support\Mail;

use App\Mail\ShopMail;
use App\Models\Setting;
use App\Models\User;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Password;
use Illuminate\Support\Str;

/**
 * Access e-mails sent on request from the user administration: provisional credentials, or a link to create the password.
 * They leave at once (no deferral) so the administrator immediately learns when the mail server refuses them.
 */
class AccountMailer
{
    /**
     * A provisional password that satisfies the password rules: it must be replaced at the first login.
     */
    public static function temporaryPassword(): string
    {
        return Str::password(12, symbols: false).'a1';
    }

    /**
     * Sends the login address and a provisional password; the account must choose its own password at the first login.
     */
    public static function sendCredentials(User $user, string $password): void
    {
        $user->forceFill(['password' => $password, 'must_change_password' => true])->save();

        Mail::to($user->email)->send(new ShopMail(
            mailSubject: 'Vos accès à '.Setting::get('shop_name'),
            paragraphs: [
                'Un compte vient d’être créé pour vous. Connectez-vous avec les identifiants ci-dessous : il vous sera demandé de choisir votre propre mot de passe dès la première connexion.',
            ],
            greeting: 'Bonjour '.Str::before($user->name, ' ').',',
            details: [
                ['label' => 'Adresse de connexion', 'value' => $user->role->canAccessAdmin() ? route('admin.login') : route('account')],
                ['label' => 'E-mail', 'value' => (string) $user->email],
                ['label' => 'Mot de passe provisoire', 'value' => $password],
            ],
            actionLabel: 'Me connecter',
            actionUrl: $user->role->canAccessAdmin() ? route('admin.login') : route('account'),
        ));
    }

    /**
     * Sends a link to create the password: no password is ever written in the mail.
     */
    public static function sendPasswordLink(User $user): void
    {
        $token = Password::broker()->createToken($user);
        $minutes = (int) config('auth.passwords.'.config('auth.defaults.passwords').'.expire');

        Mail::to($user->email)->send(new ShopMail(
            mailSubject: 'Créez votre mot de passe — '.Setting::get('shop_name'),
            paragraphs: [
                'Un compte vient d’être créé pour vous. Cliquez sur le bouton ci-dessous pour choisir votre mot de passe et vous connecter.',
                'Ce lien est valable '.self::duration($minutes).'. Passé ce délai, demandez-en un nouveau à l’administrateur ou utilisez « Mot de passe oublié ».',
            ],
            greeting: 'Bonjour '.Str::before($user->name, ' ').',',
            actionLabel: 'Créer mon mot de passe',
            actionUrl: route('password.reset', ['token' => $token, 'email' => $user->email]),
        ));
    }

    private static function duration(int $minutes): string
    {
        return $minutes >= 120 && $minutes % 60 === 0 ? intdiv($minutes, 60).' heures' : $minutes.' minutes';
    }
}
