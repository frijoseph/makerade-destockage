<?php

namespace Tests\Feature;

use App\Models\AbandonedCart;
use App\Models\Automation;
use App\Models\Customer;
use App\Models\InboxMessage;
use App\Models\Order;
use App\Models\Product;
use App\Models\User;
use App\Support\Messaging\AutomationRunner;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class AutomationTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo(now()->setTime(11, 0));
    }

    private function enable(string $key, array $changes = []): void
    {
        Automation::ensureAll();
        Automation::query()->where('key', $key)->update(['is_enabled' => true, 'channels' => json_encode(['inbox'])] + $changes);
    }

    public function test_automations_are_off_by_default(): void
    {
        $customer = Customer::factory()->create(['created_at' => now()->subHours(5)]);

        $this->assertSame([], array_filter(AutomationRunner::run()));
        $this->assertSame(0, InboxMessage::query()->where('customer_id', $customer->id)->count());
    }

    public function test_abandoned_cart_reminder_is_sent_once_and_lists_the_articles(): void
    {
        Product::factory()->create(['slug' => 'savon-test', 'name' => 'Savon test']);
        $customer = Customer::factory()->create();
        $cart = AbandonedCart::factory()->create(['customer_id' => $customer->id, 'items' => ['savon-test' => 2]]);
        $cart->forceFill(['updated_at' => now()->subHours(5)])->saveQuietly();
        $this->enable('abandoned_cart');

        AutomationRunner::run();
        AutomationRunner::run();

        $this->assertSame(1, InboxMessage::query()->count());
        $this->assertStringContainsString('2 × Savon test', InboxMessage::query()->firstOrFail()->body);
        $this->assertNotNull($cart->fresh()->reminded_at);
    }

    public function test_no_reminder_when_the_customer_ordered_after_the_cart(): void
    {
        $customer = Customer::factory()->create();
        $cart = AbandonedCart::factory()->create(['customer_id' => $customer->id]);
        $cart->forceFill(['updated_at' => now()->subHours(5)])->saveQuietly();
        Order::factory()->create(['customer_id' => $customer->id, 'placed_at' => now()->subHours(2)]);
        $this->enable('abandoned_cart');

        AutomationRunner::run();

        $this->assertSame(0, InboxMessage::query()->count());
    }

    public function test_nothing_is_sent_at_night_and_a_customer_gets_one_message_a_day(): void
    {
        $customer = Customer::factory()->create(['created_at' => now()->subHours(5)]);
        $cart = AbandonedCart::factory()->create(['customer_id' => $customer->id]);
        $cart->forceFill(['updated_at' => now()->subHours(5)])->saveQuietly();
        $this->enable('welcome');
        $this->enable('abandoned_cart');

        $this->travelTo(now()->setTime(23, 0));
        AutomationRunner::run();
        $this->assertSame(0, InboxMessage::query()->count());

        $this->travelTo(now()->setTime(11, 0));
        AutomationRunner::run();
        $this->assertSame(1, InboxMessage::query()->count());
    }

    public function test_customer_cart_is_stored_and_cleared_when_emptied(): void
    {
        $user = User::factory()->create();
        $customer = Customer::factory()->create(['user_id' => $user->id]);
        Product::factory()->create(['slug' => 'savon-test', 'price' => 1000, 'stock' => 20]);

        $this->actingAs($user)->postJson(route('cart.sync'), ['items' => ['savon-test' => 3]])->assertOk()->assertJsonPath('stored', true);
        $this->assertSame(['savon-test' => 3], AbandonedCart::query()->where('customer_id', $customer->id)->firstOrFail()->items);

        $this->actingAs($user)->postJson(route('cart.sync'), ['items' => []])->assertOk();
        $this->assertSame(0, AbandonedCart::query()->count());
    }

    public function test_admin_edits_an_automation(): void
    {
        $admin = User::factory()->admin()->create();
        $automation = Automation::ensureAll()['welcome'];

        $this->actingAs($admin)->get(route('admin.automations.index'))->assertOk()->assertSee('Bienvenue');
        $this->actingAs($admin)->put(route('admin.automations.update', $automation), [
            'is_enabled' => 1, 'delay' => 2, 'channels' => ['inbox', 'mail'], 'subject' => 'Salut {prenom}', 'body' => 'Bienvenue', 'coupon_code' => 'bienvenue 10',
        ])->assertRedirect();

        $automation->refresh();
        $this->assertTrue($automation->is_enabled);
        $this->assertSame('BIENVENUE10', $automation->coupon_code);
        $this->assertSame(['inbox', 'mail'], $automation->channels);
    }
}
