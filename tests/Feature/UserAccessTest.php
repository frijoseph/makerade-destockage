<?php

namespace Tests\Feature;

use App\Mail\ShopMail;
use App\Models\User;
use App\UserRole;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Password;
use Tests\TestCase;

class UserAccessTest extends TestCase
{
    use RefreshDatabase;

    private function superAdmin(): User
    {
        $this->artisan('shop:super-admin')->assertSuccessful();

        return User::query()->where('email', 'sivatech.ci@gmail.com')->firstOrFail();
    }

    public function test_the_command_creates_a_protected_super_admin_who_must_change_the_provisional_password(): void
    {
        $user = $this->superAdmin();

        $this->assertTrue($user->is_super_admin);
        $this->assertTrue($user->must_change_password);
        $this->assertSame(UserRole::Admin, $user->role);
        $this->assertTrue(Hash::check('password', $user->password));
    }

    public function test_the_command_never_resets_the_password_of_an_existing_account(): void
    {
        $user = User::factory()->create(['email' => 'sivatech.ci@gmail.com', 'password' => 'mon-secret-perso', 'role' => UserRole::Manager]);

        $this->artisan('shop:super-admin')->assertSuccessful();

        $user->refresh();
        $this->assertTrue($user->is_super_admin);
        $this->assertSame(UserRole::Admin, $user->role);
        $this->assertTrue(Hash::check('mon-secret-perso', $user->password));
        $this->assertFalse($user->must_change_password);
    }

    public function test_the_first_login_forces_a_new_password_everywhere_in_the_back_office(): void
    {
        $user = $this->superAdmin();

        $this->actingAs($user)->get(route('admin.dashboard'))->assertRedirect(route('admin.password.force'));
        $this->actingAs($user)->get(route('admin.password.force'))->assertOk()->assertSee('Choisissez votre mot de passe');

        $this->actingAs($user)->put(route('admin.password.change'), ['password' => 'password', 'password_confirmation' => 'password'])
            ->assertSessionHasErrors('password');
        $this->assertTrue($user->fresh()->must_change_password);

        $this->actingAs($user)->put(route('admin.password.change'), ['password' => 'Nouveau-secret-42', 'password_confirmation' => 'Nouveau-secret-42'])
            ->assertRedirect(route('admin.dashboard'));

        $user->refresh();
        $this->assertFalse($user->must_change_password);
        $this->assertTrue(Hash::check('Nouveau-secret-42', $user->password));
        $this->actingAs($user)->get(route('admin.dashboard'))->assertOk();
    }

    public function test_the_super_admin_cannot_be_deleted_deactivated_or_demoted(): void
    {
        $owner = $this->superAdmin();
        $other = User::factory()->create(['role' => UserRole::Admin, 'is_active' => true]);

        $this->actingAs($other)->deleteJson(route('admin.users.destroy', $owner))->assertStatus(422);
        $this->actingAs($other)->putJson(route('admin.users.update', $owner), ['name' => 'X', 'email' => $owner->email, 'role' => 'manager', 'is_active' => false])
            ->assertStatus(422);

        $owner->forceFill(['must_change_password' => false])->save();
        $this->actingAs($owner)->putJson(route('admin.users.update', $owner), ['name' => 'Propriétaire', 'email' => $owner->email, 'role' => 'manager', 'is_active' => false])
            ->assertOk();

        $owner->refresh();
        $this->assertSame(UserRole::Admin, $owner->role);
        $this->assertTrue($owner->is_active);
        $this->assertSame('Propriétaire', $owner->name);
        $this->assertDatabaseHas('users', ['id' => $owner->id]);
    }

    public function test_an_administrator_can_send_a_link_to_create_the_password(): void
    {
        Mail::fake();
        $admin = User::factory()->create(['role' => UserRole::Admin, 'is_active' => true]);

        $this->actingAs($admin)->postJson(route('admin.users.store'), [
            'name' => 'Awa Koné', 'email' => 'awa@example.com', 'role' => 'manager', 'is_active' => true, 'send_access' => 'link',
        ])->assertCreated();

        Mail::assertSent(ShopMail::class, fn (ShopMail $mail): bool => $mail->hasTo('awa@example.com') && str_contains((string) $mail->actionUrl, '/reset-password/'));
        $this->assertDatabaseHas('users', ['email' => 'awa@example.com', 'role' => 'manager']);
    }

    public function test_an_administrator_can_send_credentials_with_a_provisional_password(): void
    {
        Mail::fake();
        $admin = User::factory()->create(['role' => UserRole::Admin, 'is_active' => true]);
        $user = User::factory()->create(['role' => UserRole::Manager, 'email' => 'kofi@example.com']);

        $this->actingAs($admin)->putJson(route('admin.users.update', $user), [
            'name' => $user->name, 'email' => 'kofi@example.com', 'role' => 'manager', 'is_active' => true, 'send_access' => 'password',
        ])->assertOk();

        $user->refresh();
        $this->assertTrue($user->must_change_password);

        Mail::assertSent(ShopMail::class, function (ShopMail $mail) use ($user): bool {
            $password = collect($mail->details)->firstWhere('label', 'Mot de passe provisoire')['value'] ?? '';

            return $mail->hasTo('kofi@example.com') && $password !== '' && Hash::check($password, $user->password);
        });
    }

    public function test_sending_access_needs_an_email(): void
    {
        $admin = User::factory()->create(['role' => UserRole::Admin, 'is_active' => true]);

        $this->actingAs($admin)->postJson(route('admin.users.store'), [
            'name' => 'Sans mail', 'phone' => '+2250700000001', 'role' => 'customer', 'is_active' => true, 'send_access' => 'link',
        ])->assertJsonValidationErrors('email');
    }

    public function test_a_staff_member_creates_the_password_from_the_link_then_signs_in(): void
    {
        $user = User::factory()->create(['role' => UserRole::Manager, 'email' => 'awa@example.com', 'must_change_password' => true]);
        $token = Password::broker()->createToken($user);

        $this->post(route('password.update'), ['token' => $token, 'email' => 'awa@example.com', 'password' => 'Mon-mot-de-passe-9', 'password_confirmation' => 'Mon-mot-de-passe-9'])
            ->assertRedirect(route('admin.login'));

        $this->assertFalse($user->fresh()->must_change_password);
        $this->post(route('admin.login.store'), ['email' => 'awa@example.com', 'password' => 'Mon-mot-de-passe-9'])->assertRedirect(route('admin.dashboard'));
    }
}
