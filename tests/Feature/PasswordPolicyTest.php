<?php

namespace Tests\Feature;

use App\Models\Setting;
use App\Support\PasswordPolicy;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Validator;
use Tests\TestCase;

class PasswordPolicyTest extends TestCase
{
    use RefreshDatabase;

    public function test_the_extra_rules_are_enforced_when_switched_on(): void
    {
        Setting::putMany(['password_min_length' => 8]);
        $passes = fn (string $password): bool => Validator::make(['p' => $password], ['p' => PasswordPolicy::rule()])->passes();

        $this->assertTrue($passes('abcdefgh'));

        Setting::putMany(['password_require_mixed' => true, 'password_require_numbers' => true, 'password_require_symbols' => true]);

        $this->assertFalse($passes('abcdefgh'));
        $this->assertFalse($passes('Abcdefg1'));
        $this->assertTrue($passes('Abcdef1!'));
        $this->assertStringContainsString('un symbole', PasswordPolicy::hint());
    }
}
