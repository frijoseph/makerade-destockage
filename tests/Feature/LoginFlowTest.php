<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class LoginFlowTest extends TestCase
{
    use RefreshDatabase;

    public function test_an_admin_logs_in_and_lands_on_the_dashboard(): void
    {
        $admin = User::factory()->admin()->create(['email' => 'chef@example.com', 'password' => 'secret-pass']);

        $this->post(route('admin.login.store'), ['email' => 'chef@example.com', 'password' => 'secret-pass'])->assertRedirect(route('admin.dashboard'));

        $this->assertAuthenticatedAs($admin);
        $this->get(route('admin.dashboard'))->assertOk();
    }

    public function test_a_customer_logs_in_and_lands_on_the_account_page(): void
    {
        $customer = User::factory()->create(['email' => 'aya@example.com', 'password' => 'secret-pass']);

        $this->post(route('account.login'), ['email' => 'aya@example.com', 'password' => 'secret-pass'])->assertRedirect(route('account'));

        $this->assertAuthenticatedAs($customer);
        $this->get(route('account'))->assertOk();
    }
}
