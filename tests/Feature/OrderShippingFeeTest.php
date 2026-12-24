<?php

namespace Tests\Feature;

use App\Models\DeliveryZone;
use App\Models\Order;
use App\Models\User;
use App\OrderStatus;
use App\PaymentStatus;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class OrderShippingFeeTest extends TestCase
{
    use RefreshDatabase;

    public function test_a_manager_types_the_fee_and_the_total_follows(): void
    {
        $manager = User::factory()->manager()->create();
        $order = Order::factory()->create(['subtotal' => 40000, 'discount' => 2000, 'total' => 38000]);

        $this->actingAs($manager)
            ->patch(route('admin.orders.shipping', $order), ['shipping_fee' => 1500])
            ->assertSessionHas('status');

        $order->refresh();
        $this->assertEquals(1500, $order->shipping_fee);
        $this->assertEquals(39500, $order->total);
        $this->assertSame($manager->id, $order->shipping_fee_set_by);
        $this->assertNotNull($order->shipping_fee_set_at);
        $this->assertSame(PaymentStatus::Unpaid, $order->payment_status);

        $this->get(route('admin.orders.show', $order))->assertOk()->assertSee('Saisie le')->assertSee($manager->name);
    }

    public function test_a_fee_to_confirm_can_be_typed_even_at_zero(): void
    {
        DeliveryZone::factory()->create(['name' => 'Abidjan']);
        $order = Order::factory()->create([
            'shipping_city' => 'Bouaké',
            'notes' => '[Zone hors liste : frais de livraison à confirmer au client avant l’envoi, non inclus dans le total.] Appeler avant',
        ]);
        $this->assertSame('À confirmer', $order->shippingLabel());

        $this->actingAs(User::factory()->admin()->create())
            ->patch(route('admin.orders.shipping', $order), ['shipping_fee' => 0])
            ->assertSessionHasNoErrors();

        $order->refresh();
        $this->assertFalse($order->shippingFeeToConfirm());
        $this->assertSame('Offerte', $order->shippingLabel());
        $this->assertSame('Appeler avant', $order->notes);
    }

    public function test_the_payment_state_follows_the_new_total(): void
    {
        $this->actingAs(User::factory()->admin()->create());
        $order = Order::factory()->create([
            'subtotal' => 10000,
            'total' => 10000,
            'amount_paid' => 10000,
            'payment_status' => PaymentStatus::Paid,
            'paid_at' => now(),
        ]);

        $this->patch(route('admin.orders.shipping', $order), ['shipping_fee' => 1500]);

        $order->refresh();
        $this->assertSame(PaymentStatus::Partial, $order->payment_status);
        $this->assertEquals(10000, $order->amount_paid);
        $this->assertNull($order->paid_at);

        $this->patch(route('admin.orders.shipping', $order), ['shipping_fee' => 0]);

        $order->refresh();
        $this->assertSame(PaymentStatus::Paid, $order->payment_status);
        $this->assertNotNull($order->paid_at);
    }

    public function test_an_overpayment_is_reported_to_the_team(): void
    {
        $order = Order::factory()->create([
            'subtotal' => 10000,
            'shipping_fee' => 1500,
            'total' => 11500,
            'amount_paid' => 11500,
            'payment_status' => PaymentStatus::Paid,
        ]);

        $this->actingAs(User::factory()->admin()->create())
            ->patch(route('admin.orders.shipping', $order), ['shipping_fee' => 0])
            ->assertSessionHas('status', fn (string $message): bool => str_contains($message, 'rembourser'));

        $this->assertEquals(10000, $order->refresh()->amount_paid);
    }

    public function test_a_cancelled_order_and_an_invalid_amount_are_refused(): void
    {
        $this->actingAs(User::factory()->admin()->create());
        $cancelled = Order::factory()->create(['status' => OrderStatus::Cancelled]);
        $pending = Order::factory()->create();

        $this->patch(route('admin.orders.shipping', $cancelled), ['shipping_fee' => 1500])->assertSessionHasErrors('shipping_fee');
        $this->patch(route('admin.orders.shipping', $pending), ['shipping_fee' => -1])->assertSessionHasErrors('shipping_fee');
        $this->patch(route('admin.orders.shipping', $pending), [])->assertSessionHasErrors('shipping_fee');

        $this->assertNull($cancelled->refresh()->shipping_fee_set_at);
        $this->assertNull($pending->refresh()->shipping_fee_set_at);
    }

    public function test_a_guest_cannot_change_the_fee(): void
    {
        $order = Order::factory()->create();

        $this->patch(route('admin.orders.shipping', $order), ['shipping_fee' => 1500])->assertRedirect();

        $this->assertEquals(0, $order->refresh()->shipping_fee);
    }
}
