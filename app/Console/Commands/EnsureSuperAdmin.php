<?php

namespace App\Console\Commands;

use App\Models\User;
use App\UserRole;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;

#[Signature('shop:super-admin {--email= : Adresse du super administrateur} {--password= : Mot de passe provisoire} {--name= : Nom affiché}')]
#[Description('Crée (ou protège) le compte super administrateur : il ne peut être ni supprimé ni désactivé, et doit choisir son mot de passe à la première connexion.')]
class EnsureSuperAdmin extends Command
{
    public function handle(): int
    {
        $email = mb_strtolower(trim((string) ($this->option('email') ?: config('shop.super_admin.email'))));
        $user = User::query()->where('email', $email)->first();

        if ($user) {
            // an existing account keeps its password: it is only promoted and protected
            $user->forceFill(['role' => UserRole::Admin, 'is_active' => true, 'is_super_admin' => true])->save();
            $this->components->info("Le compte {$email} est maintenant super administrateur (mot de passe inchangé).");

            return self::SUCCESS;
        }

        User::query()->create([
            'name' => $this->option('name') ?: config('shop.super_admin.name'),
            'email' => $email,
            'password' => (string) ($this->option('password') ?: config('shop.super_admin.password')),
            'role' => UserRole::Admin,
            'is_active' => true,
            'email_verified_at' => now(),
        ]);

        User::query()->where('email', $email)->update(['is_super_admin' => true, 'must_change_password' => true]);
        $this->components->info("Super administrateur {$email} créé : le mot de passe provisoire devra être changé à la première connexion.");

        return self::SUCCESS;
    }
}
