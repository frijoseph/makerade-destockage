<?php

namespace Tests\Feature;

use App\Models\Product;
use App\Models\Setting;
use App\Models\StockMovement;
use App\Models\User;
use App\OrderStatus;
use App\Support\OrderPlacement;
use DomainException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Once;
use Tests\TestCase;

class StockManagementSwitchTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        config(['shop.catalog_from_db' => true]);
        Setting::putMany(['shipping_fee' => 0, 'free_shipping_threshold' => 0]);
    }

    public function test_stock_management_is_on_by_default_and_an_empty_product_cannot_be_ordered(): void
    {
        $product = Product::factory()->create(['price' => 20, 'stock' => 0]);

        $this->expectException(DomainException::class);

        OrderPlacement::place(['name' => 'Aya', 'phone' => '0700000001'], [$product->id => 1]);
    }

    public function test_with_stock_management_off_every_product_stays_orderable_and_nothing_is_counted(): void
    {
        Setting::putMany(['stock_management_enabled' => false]);
        $empty = Product::factory()->create(['price' => 20, 'stock' => 0]);
        $some = Product::factory()->create(['price' => 10, 'stock' => 2]);

        $order = OrderPlacement::place(['name' => 'Aya', 'phone' => '0700000002'], [$empty->id => 3, $some->id => 5]);

        $this->assertSame(0, $empty->fresh()->stock);
        $this->assertSame(2, $some->fresh()->stock);
        $this->assertSame(0, StockMovement::query()->where('order_id', $order->id)->count());

        OrderPlacement::changeStatus($order, OrderStatus::Cancelled);

        $this->assertSame([0, 2], [$empty->fresh()->stock, $some->fresh()->stock]);
        $this->assertSame(0, StockMovement::query()->where('order_id', $order->id)->count());
    }

    public function test_the_shop_hides_sold_out_and_low_stock_labels_when_stock_management_is_off(): void
    {
        $product = Product::factory()->create(['stock' => 0]);

        $this->get(route('product', $product->slug))->assertOk()->assertSee('Rupture de stock');

        Setting::putMany(['stock_management_enabled' => false]);
        Once::flush();

        $response = $this->get(route('product', $product->slug))->assertOk();
        $this->assertStringNotContainsString('Rupture de stock', $response->getContent());
        $this->assertStringNotContainsString('Plus que', $response->getContent());
        $this->get(route('shop'))->assertOk()->assertDontSee('Rupture de stock');
    }

    public function test_the_switch_is_in_the_shop_settings_and_the_stock_screen_says_when_it_is_off(): void
    {
        $admin = User::factory()->admin()->create();

        $this->actingAs($admin)->get(route('admin.settings.edit', 'shop'))->assertOk()->assertSee('Gestion de stock (tous les produits)');
        $this->actingAs($admin)->get(route('admin.stock.index'))->assertOk()->assertDontSee('La gestion de stock est désactivée');

        Setting::putMany(['stock_management_enabled' => false]);

        $this->actingAs($admin)->get(route('admin.stock.index'))->assertOk()->assertSee('La gestion de stock est désactivée');
        $this->actingAs($admin)->get(route('admin.dashboard'))->assertOk()->assertSee('Gestion de stock')->assertSee('Désactivée');
    }
}
