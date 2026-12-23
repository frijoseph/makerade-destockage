<?php

namespace Tests\Feature;

use App\Models\Setting;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class MaintenanceModeTest extends TestCase
{
    use RefreshDatabase;

    public function test_the_shop_is_open_when_maintenance_is_off(): void
    {
        $this->get('/')->assertOk()->assertDontSee('Site en maintenance');
    }

    public function test_visitors_see_the_maintenance_page_without_the_shop(): void
    {
        Setting::putMany(['maintenance_enabled' => true, 'maintenance_password' => 'secret-2026', 'maintenance_eta' => 'Retour lundi']);

        $this->get('/')->assertStatus(503)->assertSee('Site en maintenance')->assertSee('Retour lundi')->assertSee('Accéder au site')->assertHeader('Retry-After');
        $this->get('/shop')->assertStatus(503);
    }

    public function test_the_access_link_is_hidden_when_no_password_is_set(): void
    {
        Setting::putMany(['maintenance_enabled' => true]);

        $this->get('/')->assertStatus(503)->assertDontSee('Accéder au site');
    }

    public function test_a_wrong_password_keeps_the_page_and_the_right_one_opens_the_site(): void
    {
        Setting::putMany(['maintenance_enabled' => true, 'maintenance_password' => 'secret-2026']);

        $this->from('/')->post(route('maintenance.access'), ['password' => 'mauvais'])->assertRedirect('/')->assertSessionHasErrors('password');
        $this->get('/')->assertStatus(503);

        $this->post(route('maintenance.access'), ['password' => 'secret-2026'])->assertRedirect(route('home'));
        $this->get('/')->assertOk()->assertDontSee('Site en maintenance');
    }

    public function test_changing_the_password_locks_visitors_out_again(): void
    {
        Setting::putMany(['maintenance_enabled' => true, 'maintenance_password' => 'secret-2026']);
        $this->post(route('maintenance.access'), ['password' => 'secret-2026']);
        $this->get('/')->assertOk();

        Setting::putMany(['maintenance_password' => 'nouveau-mot-de-passe']);

        $this->get('/')->assertStatus(503);
    }

    public function test_the_back_office_login_and_signed_in_staff_stay_reachable(): void
    {
        Setting::putMany(['maintenance_enabled' => true, 'maintenance_password' => 'secret-2026']);

        $this->get(route('admin.login'))->assertOk();

        $admin = User::factory()->admin()->create();
        $this->actingAs($admin)->get('/')->assertOk()->assertDontSee('Site en maintenance');
    }

    public function test_maintenance_can_be_configured_from_the_settings_screen(): void
    {
        $admin = User::factory()->admin()->create();

        $this->actingAs($admin)->get(route('admin.settings.edit', 'maintenance'))->assertOk()->assertSee('Activer la page de maintenance');
    }
}
