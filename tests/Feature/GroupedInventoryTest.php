<?php

namespace Tests\Feature;

use App\Models\Category;
use App\Models\Product;
use App\Models\Setting;
use App\Models\StockMovement;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class GroupedInventoryTest extends TestCase
{
    use RefreshDatabase;

    private function owner(): User
    {
        return User::factory()->admin()->create(['email' => 'sivatech.ci@gmail.com']);
    }

    public function test_other_staff_are_refused_with_the_owner_contact_while_access_is_reserved(): void
    {
        $manager = User::factory()->manager()->create();

        $this->actingAs($manager)->get(route('admin.stock.inventory'))
            ->assertForbidden()
            ->assertSee('Vos ressources ne vous permettent pas d’accéder à cette fonctionnalité')
            ->assertSee('sivatech.ci@gmail.com');

        $this->actingAs($manager)->post(route('admin.stock.inventory.store'), ['action' => 'count', 'counts' => [1 => 5]])->assertForbidden();
    }

    public function test_the_owner_an_allowed_account_and_everyone_once_opened_can_count(): void
    {
        $manager = User::factory()->manager()->create(['email' => 'gest@example.com']);

        $this->actingAs($this->owner())->get(route('admin.stock.inventory'))->assertOk();
        $this->actingAs($manager)->get(route('admin.stock.inventory'))->assertForbidden();

        Setting::putMany(['inventory_allowed_emails' => "autre@example.com\nGEST@example.com"]);
        $this->actingAs($manager)->get(route('admin.stock.inventory'))->assertOk();

        Setting::putMany(['inventory_allowed_emails' => '', 'inventory_access' => 'all']);
        $this->actingAs($manager)->get(route('admin.stock.inventory'))->assertOk();
    }

    public function test_only_the_owner_sees_and_saves_the_inventory_settings(): void
    {
        $admin = User::factory()->admin()->create();

        $this->actingAs($admin)->get(route('admin.settings.edit', 'inventory'))->assertForbidden();
        $this->actingAs($admin)->put(route('admin.settings.update', 'inventory'), ['settings' => ['inventory_access' => 'all', 'inventory_owner_email' => 'x@example.com']])->assertForbidden();
        $this->actingAs($admin)->get(route('admin.settings.edit', 'shop'))->assertDontSee('Inventaires');

        $this->actingAs($this->owner())->get(route('admin.settings.edit', 'inventory'))->assertOk()->assertSee('Qui peut utiliser les inventaires groupés');
    }

    public function test_a_whole_category_can_be_counted_and_only_filled_lines_change(): void
    {
        $category = Category::factory()->create();
        $first = Product::factory()->create(['category_id' => $category->id, 'stock' => 3]);
        $second = Product::factory()->create(['category_id' => $category->id, 'stock' => 8]);
        $elsewhere = Product::factory()->create(['stock' => 4]);
        $owner = $this->owner();

        $this->actingAs($owner)->get(route('admin.stock.inventory', ['category' => $category->id]))
            ->assertOk()->assertViewHas('rows', fn (array $rows): bool => collect(array_keys($rows))->sort()->values()->all() == collect([(string) $first->id, (string) $second->id])->sort()->values()->all());

        $this->actingAs($owner)->post(route('admin.stock.inventory.store'), [
            'action' => 'count', 'mode' => 'count', 'counts' => [$first->id => 12, $second->id => ''],
        ])->assertSessionHas('status');

        $this->assertSame([12, 8, 4], [$first->fresh()->stock, $second->fresh()->stock, $elsewhere->fresh()->stock]);
        $this->assertSame(1, StockMovement::query()->where('product_id', $first->id)->count());
    }

    public function test_a_progressive_list_can_add_to_the_current_stock(): void
    {
        $product = Product::factory()->create(['stock' => 5]);

        $this->actingAs($this->owner())->post(route('admin.stock.inventory.store'), ['action' => 'list', 'mode' => 'add', 'list' => [$product->id => 7]])->assertSessionHas('status');

        $this->assertSame(12, $product->fresh()->stock);
    }

    public function test_a_fictitious_quantity_goes_to_the_ticked_products_or_to_all_those_shown(): void
    {
        $a = Product::factory()->create(['stock' => 1]);
        $b = Product::factory()->create(['stock' => 2]);
        $owner = $this->owner();

        $this->actingAs($owner)->post(route('admin.stock.inventory.store'), ['action' => 'fictive', 'fictive_quantity' => 50, 'fictive_mode' => 'add', 'fictive_scope' => 'picked', 'pick' => [(string) $a->id]]);
        $this->assertSame([51, 2], [$a->fresh()->stock, $b->fresh()->stock]);
        $this->assertSame('Quantité fictive', StockMovement::query()->where('product_id', $a->id)->latest('id')->value('reason'));

        $this->actingAs($owner)->post(route('admin.stock.inventory.store'), ['action' => 'fictive', 'fictive_quantity' => 100, 'fictive_mode' => 'count', 'fictive_scope' => 'all']);
        $this->assertSame([100, 100], [$a->fresh()->stock, $b->fresh()->stock]);
    }

    public function test_a_fictitious_quantity_needs_a_quantity_and_a_target(): void
    {
        $owner = $this->owner();
        Product::factory()->create();

        $this->actingAs($owner)->post(route('admin.stock.inventory.store'), ['action' => 'fictive', 'fictive_scope' => 'all'])->assertSessionHasErrors('fictive_quantity');
        $this->actingAs($owner)->post(route('admin.stock.inventory.store'), ['action' => 'fictive', 'fictive_quantity' => 5, 'fictive_scope' => 'picked'])->assertSessionHasErrors('fictive_quantity');
    }

    public function test_nobody_else_can_change_delete_or_reset_the_password_of_the_owner_account(): void
    {
        $owner = $this->owner();
        $owner->forceFill(['must_change_password' => false])->save();
        $hash = $owner->fresh()->password;
        $other = User::factory()->admin()->create();

        $payload = ['name' => 'Pirate', 'email' => $owner->email, 'role' => 'admin', 'is_active' => true, 'password' => 'Nouveau-Mot-De-Passe-123!', 'send_access' => 'password'];

        $this->actingAs($other)->putJson(route('admin.users.update', $owner), $payload)->assertStatus(422);
        $this->actingAs($other)->deleteJson(route('admin.users.destroy', $owner))->assertStatus(422);
        $this->actingAs($other)->get(route('admin.users.index'))->assertOk()->assertSee('Protégé');

        $fresh = $owner->fresh();
        $this->assertSame($hash, $fresh->password);
        $this->assertNotSame('Pirate', $fresh->name);

        $this->actingAs($owner)->putJson(route('admin.users.update', $owner), ['name' => 'Sivatech', 'email' => $owner->email, 'role' => 'admin', 'is_active' => true])->assertOk();
        $this->assertSame('Sivatech', $owner->fresh()->name);
    }
}
