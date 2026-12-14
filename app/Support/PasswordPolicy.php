<?php

namespace App\Support;

use App\Models\Setting;
use Illuminate\Validation\Rules\Password;

/**
 * Password rule shared by sign-up, account, reset, profile and user administration:
 * the minimum length is a setting (« Sécurité »), 4 characters by default.
 */
class PasswordPolicy
{
    public static function minLength(): int
    {
        return max(1, (int) Setting::get('password_min_length'));
    }

    public static function rule(): Password
    {
        return Password::min(self::minLength());
    }

    public static function hint(): string
    {
        return self::minLength().' caractères minimum';
    }
}
