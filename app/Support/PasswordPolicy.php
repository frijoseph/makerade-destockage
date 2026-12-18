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
        $rule = Password::min(self::minLength());

        if (Setting::get('password_require_mixed')) {
            $rule->mixedCase();
        }

        if (Setting::get('password_require_numbers')) {
            $rule->numbers();
        }

        if (Setting::get('password_require_symbols')) {
            $rule->symbols();
        }

        return $rule;
    }

    public static function hint(): string
    {
        $parts = [self::minLength().' caractères minimum'];

        Setting::get('password_require_mixed') && $parts[] = 'majuscule et minuscule';
        Setting::get('password_require_numbers') && $parts[] = 'un chiffre';
        Setting::get('password_require_symbols') && $parts[] = 'un symbole';

        return implode(', ', $parts);
    }
}
