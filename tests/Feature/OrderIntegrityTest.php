<?php

namespace Tests\Feature;

use App\Models\Coupon;
use App\Models\Customer;
use App\Models\Order;
use App\Models\Product;
use App\Models\Setting;
use App\OrderStatus;
use App\Support\CartResolver;
use App\Support\OrderPlacement;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Tests\TestCase;

class OrderIntegrityTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        Setting::putMany(['shipping_fee' => 0, 'free_shipping_threshold' => 0]);
    }

    public function test_cancelling_twice_from_two_stale_copies_puts_the_stock_back_only_once(): void
    {
        $product = Product::factory()->create(['price' => 20, 'stock' => 10]);
        $order = OrderPlacement::place(['name' => 'Aya', 'phone' => '0700000001'], [$product->id => 3]);
        $this->assertSame(7, $product->fresh()->stock);

        $first = Order::query()->findOrFail($order->id);
        $second = Order::query()->findOrFail($order->id);

        OrderPlacement::changeStatus($first, OrderStatus::Cancelled);
        OrderPlacement::changeStatus($second, OrderStatus::Cancelled);

        $this->assertSame(10, $product->fresh()->stock);
        $this->assertSame(OrderStatus::Cancelled, $order->fresh()->status);
    }

    public function test_a_cancelled_order_gives_its_coupon_use_back_and_a_reactivation_takes_it_again(): void
    {
        $product = Product::factory()->create(['price' => 20, 'stock' => 10]);
        $coupon = Coupon::factory()->create(['code' => 'ONCE', 'usage_limit' => 1]);
        $order = OrderPlacement::place(['name' => 'Aya', 'phone' => '0700000002'], [$product->id => 1], couponCode: 'ONCE');
        $this->assertSame(1, $coupon->fresh()->used_count);

        OrderPlacement::changeStatus($order, OrderStatus::Cancelled);
        $this->assertSame(0, $coupon->fresh()->used_count);

        OrderPlacement::changeStatus($order, OrderStatus::Pending);
        $this->assertSame(1, $coupon->fresh()->used_count);
    }

    public function test_order_numbers_follow_each_other_even_past_five_digits(): void
    {
        $product = Product::factory()->create(['stock' => 10]);
        $first = OrderPlacement::place(['name' => 'Aya', 'phone' => '0700000003'], [$product->id => 1]);
        $first->update(['number' => substr($first->number, 0, -5).'99999']);

        $second = OrderPlacement::place(['name' => 'Aya', 'phone' => '0700000003'], [$product->id => 1]);
        $third = OrderPlacement::place(['name' => 'Aya', 'phone' => '0700000003'], [$product->id => 1]);

        $this->assertSame('100000', substr($second->number, -6));
        $this->assertSame('100001', substr($third->number, -6));
    }

    public function test_the_same_cart_sent_twice_gives_one_order_and_one_stock_movement(): void
    {
        Product::factory()->create(['slug' => 'savon-test', 'price' => 20, 'stock' => 10]);
        $payload = ['name' => 'Aya Koné', 'phone' => '0700000004', 'city' => 'Abidjan', 'address' => 'Cocody', 'payment_method' => 'wave', 'items' => ['savon-test' => 2]];

        $first = $this->postJson(route('checkout.store'), $payload)->assertCreated()->json('number');
        $second = $this->postJson(route('checkout.store'), $payload)->assertCreated()->json('number');

        $this->assertSame($first, $second);
        $this->assertSame(1, Order::query()->count());
        $this->assertSame(8, Product::query()->where('slug', 'savon-test')->value('stock'));
    }

    public function test_a_second_submission_while_the_first_is_running_is_asked_to_wait(): void
    {
        Product::factory()->create(['slug' => 'savon-test', 'price' => 20, 'stock' => 10]);
        $payload = ['name' => 'Aya Koné', 'phone' => '0700000005', 'city' => 'Abidjan', 'address' => 'Cocody', 'payment_method' => 'wave', 'items' => ['savon-test' => 1]];
        $fingerprint = sha1(Customer::normalizePhone('0700000005').'|'.json_encode(collect(CartResolver::lines($payload['items']))->sortKeys()->all()).'||wave|abidjancocody');

        $held = Cache::lock('checkout:'.$fingerprint, 20);
        $this->assertTrue($held->get());

        $this->postJson(route('checkout.store'), $payload)->assertStatus(409);
        $this->assertSame(0, Order::query()->count());

        $held->release();
    }
}
