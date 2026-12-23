<?php

namespace Tests\Feature;

use App\Models\Coupon;
use App\Models\EventPage;
use App\Models\Order;
use App\Models\Product;
use App\Models\Setting;
use App\Support\Catalog;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class PackOfferTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        Setting::putMany(['shipping_fee' => 0, 'free_shipping_threshold' => 0]);
        Product::factory()->create(['slug' => 'savon-test', 'name' => 'Savon test', 'price' => 20, 'stock' => 10]);
        Product::factory()->create(['slug' => 'lessive-test', 'name' => 'Lessive test', 'price' => 30, 'stock' => 4]);
        EventPage::factory()->create([
            'name' => 'Noël', 'slug' => 'noel',
            'offers' => [['id' => 'pk1', 'mode' => 'pack', 'title' => 'Pack maison', 'text' => 'Tout pour la maison', 'items' => [['slug' => 'savon-test', 'qty' => 2], ['slug' => 'lessive-test', 'qty' => 1]], 'offer_price' => 60, 'old_price' => null, 'badge' => '', 'image' => null, 'is_active' => true]],
        ]);
    }

    private function checkout(array $items): array
    {
        return ['name' => 'Aya Koné', 'phone' => '0700000001', 'city' => 'Abidjan', 'address' => 'Cocody', 'payment_method' => 'wave', 'items' => $items];
    }

    public function test_the_pack_is_one_cart_article_and_its_composition_page_does_not_link_to_single_products(): void
    {
        $this->assertArrayHasKey('pack~pk1', Catalog::clientCatalog());

        $this->get(route('event.pack', ['noel', 'pk1']))->assertOk()->assertSee('Pack maison')->assertSee('Savon test')->assertDontSee(route('product', 'savon-test'));
        $this->get(route('event', 'noel'))->assertOk()->assertSee('data-add="pack~pk1"', false)->assertDontSee(route('product', 'savon-test'));
    }

    public function test_buying_a_pack_orders_every_product_at_the_pack_price_and_takes_their_stock(): void
    {
        $this->postJson(route('checkout.store'), $this->checkout(['pack~pk1' => 2]))->assertCreated();

        $order = Order::query()->with('items')->firstOrFail();
        $this->assertSame(120.0, (float) $order->total);
        $this->assertSame(2, $order->items->count());
        $this->assertSame([4, 2], $order->items->pluck('quantity')->all());
        $this->assertStringContainsString('Pack maison', $order->items->first()->product_name);
        $this->assertSame(6, Product::query()->where('slug', 'savon-test')->value('stock'));
        $this->assertSame(2, Product::query()->where('slug', 'lessive-test')->value('stock'));
    }

    public function test_a_pack_cannot_be_bought_when_one_of_its_products_runs_short(): void
    {
        $this->postJson(route('checkout.store'), $this->checkout(['pack~pk1' => 5]))->assertUnprocessable();
        $this->assertSame(0, Order::query()->count());
    }

    public function test_an_unknown_or_switched_off_pack_is_refused(): void
    {
        $this->postJson(route('checkout.store'), $this->checkout(['pack~nope' => 1]))->assertUnprocessable();

        EventPage::query()->update(['is_active' => false]);
        $this->postJson(route('checkout.store'), $this->checkout(['pack~pk1' => 1]))->assertUnprocessable();
    }

    public function test_a_discount_offer_keeps_its_products_sold_separately(): void
    {
        EventPage::query()->update(['offers' => [['id' => 'rm1', 'mode' => 'discount', 'title' => 'Remise', 'text' => '', 'items' => [['slug' => 'savon-test', 'qty' => 1], ['slug' => 'lessive-test', 'qty' => 1]], 'offer_price' => 40, 'old_price' => null, 'badge' => '', 'image' => null, 'is_active' => true]]]);

        $this->assertArrayNotHasKey('pack~rm1', Catalog::clientCatalog());
        $this->postJson(route('checkout.store'), $this->checkout(['savon-test' => 1, 'lessive-test' => 1]))->assertCreated();
        $this->assertSame(40.0, (float) Order::query()->firstOrFail()->total);
    }

    public function test_button_names_come_from_the_settings_and_each_offer_can_have_its_own(): void
    {
        Setting::putMany(['button_add_label' => 'Acheter maintenant', 'button_pack_label' => 'Je prends le pack']);

        $this->get(route('product', 'savon-test'))->assertOk()->assertSee('Acheter maintenant')->assertDontSee('Ajouter au panier');
        $this->get(route('event', 'noel'))->assertOk()->assertSee('Je prends le pack');

        EventPage::query()->firstOrFail()->update(['offers' => [['id' => 'pk1', 'mode' => 'pack', 'button' => 'Commander ce lot', 'title' => 'Pack maison', 'text' => '', 'items' => [['slug' => 'savon-test', 'qty' => 1]], 'offer_price' => 15, 'old_price' => null, 'badge' => '', 'image' => null, 'is_active' => true]]]);
        $this->get(route('event.pack', ['noel', 'pk1']))->assertOk()->assertSee('Commander ce lot')->assertDontSee('Je prends le pack');
    }

    public function test_the_picture_of_a_pack_opens_its_detail_page(): void
    {
        $this->get(route('event', 'noel'))->assertOk()->assertSee('class="ev-media" href="'.route('event.pack', ['noel', 'pk1']).'"', false);
    }

    public function test_the_coupon_and_offer_rule_decides_how_a_code_combines_with_an_offer(): void
    {
        EventPage::query()->update(['offers' => [['id' => 'rm1', 'mode' => 'discount', 'title' => 'Remise', 'text' => '', 'items' => [['slug' => 'savon-test', 'qty' => 1], ['slug' => 'lessive-test', 'qty' => 1]], 'offer_price' => 40, 'old_price' => null, 'badge' => '', 'image' => null, 'is_active' => true]]]);
        Coupon::factory()->create(['code' => 'DIX']);
        $cart = ['items' => ['savon-test' => 1, 'lessive-test' => 1], 'code' => 'DIX'];

        // after (default): 10 % of the 40 left after the offer
        $this->postJson(route('promo.coupon'), $cart)->assertOk()->assertJsonPath('total', 36);

        Setting::putMany(['coupon_offer_rule' => 'free']);
        $this->postJson(route('promo.coupon'), $cart)->assertOk()->assertJsonPath('total', 35);

        Setting::putMany(['coupon_offer_rule' => 'block']);
        $this->postJson(route('promo.coupon'), $cart)->assertUnprocessable();
        $this->postJson(route('promo.coupon'), ['items' => ['savon-test' => 1]] + ['code' => 'DIX'])->assertOk();

        Setting::putMany(['coupon_offer_rule' => 'after']);
        $this->postJson(route('checkout.store'), $this->checkout($cart['items']) + ['coupon_code' => 'DIX'])->assertCreated();
        $this->assertSame(36.0, (float) Order::query()->latest('id')->firstOrFail()->total);
    }
}
