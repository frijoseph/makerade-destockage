<?php

namespace Tests\Feature;

use App\Models\Coupon;
use App\Models\Order;
use App\Models\Product;
use App\Models\Promotion;
use App\Models\PromotionRule;
use App\Models\Setting;
use App\Models\User;
use App\PromotionRuleType;
use App\Support\Catalog;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ProductPromotionTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        config(['shop.catalog_from_db' => true]);
        Setting::putMany(['shipping_fee' => 1000, 'free_shipping_threshold' => 0]);
        Product::factory()->create(['slug' => 'savon', 'name' => 'Savon', 'price' => 5000, 'stock' => 50]);
    }

    private function promo(array $rule, array $attributes = []): Promotion
    {
        $promotion = Promotion::factory()->create($attributes);
        PromotionRule::factory()->create($rule + ['promotion_id' => $promotion->id, 'product_id' => Product::query()->where('slug', 'savon')->value('id')]);
        Catalog::flush();

        return $promotion;
    }

    /**
     * @param  array<string, int>  $items
     * @return array<string, mixed>
     */
    private function order(array $items, array $extra = []): array
    {
        return ['name' => 'Aya', 'phone' => '0700000001', 'city' => 'Abidjan', 'address' => 'Cocody', 'payment_method' => 'cash_on_delivery', 'items' => $items] + $extra;
    }

    private function preview(array $items, array $extra = [])
    {
        return $this->postJson(route('promo.coupon'), ['items' => $items] + $extra)->assertOk();
    }

    public function test_lot_price_applies_automatically_and_repeats(): void
    {
        $this->promo(['type' => PromotionRuleType::Lot, 'min_qty' => 4, 'value' => 15000]);

        $this->preview(['savon' => 3])->assertJsonPath('discount', 0);
        $this->preview(['savon' => 4])->assertJsonPath('discount', 5000)->assertJsonPath('total', 16000);
        $this->preview(['savon' => 9])->assertJsonPath('discount', 10000);

        $this->postJson(route('checkout.store'), $this->order(['savon' => 4]))->assertCreated();
        $order = Order::query()->firstOrFail();
        $this->assertEquals(20000, $order->subtotal);
        $this->assertEquals(5000, $order->discount);
        $this->assertSame('Savon', $order->promotions_applied[0]['product']);
    }

    public function test_the_best_lot_combination_wins(): void
    {
        $promotion = $this->promo(['type' => PromotionRuleType::Lot, 'min_qty' => 2, 'value' => 9000]);
        PromotionRule::factory()->create(['promotion_id' => $promotion->id, 'product_id' => Product::query()->value('id'), 'min_qty' => 4, 'value' => 15000]);

        $this->preview(['savon' => 6])->assertJsonPath('discount', 6000);
    }

    public function test_two_bought_one_offered_adds_the_gift_and_moves_stock(): void
    {
        $product = Product::query()->firstOrFail();
        $this->promo(['type' => PromotionRuleType::Gift, 'min_qty' => 2, 'value' => null, 'gift_product_id' => $product->id]);

        $this->preview(['savon' => 2])->assertJsonPath('gifts.0.qty', 1)->assertJsonPath('total', 11000);
        $this->postJson(route('checkout.store'), $this->order(['savon' => 2]))->assertCreated();

        $items = Order::query()->firstOrFail()->items;
        $this->assertCount(2, $items);
        $this->assertEquals(0, $items->last()->unit_price);
        $this->assertStringContainsString('Offert', $items->last()->product_name);
        $this->assertSame(47, $product->fresh()->stock);
    }

    public function test_gift_of_another_product_is_limited_by_stock(): void
    {
        $gift = Product::factory()->create(['slug' => 'eponge', 'price' => 500, 'stock' => 1]);
        $this->promo(['type' => PromotionRuleType::Gift, 'min_qty' => 1, 'value' => null, 'gift_product_id' => $gift->id]);

        $this->preview(['savon' => 3])->assertJsonPath('gifts.0.qty', 1);
    }

    public function test_a_gift_whose_options_are_all_switched_off_is_still_offered_as_the_plain_product(): void
    {
        $gift = Product::factory()->create(['slug' => 'eponge', 'price' => 500, 'stock' => 5]);
        $gift->variants()->create(['name' => 'Bleue', 'stock' => 0, 'is_active' => false]);
        $this->promo(['type' => PromotionRuleType::Gift, 'min_qty' => 1, 'value' => null, 'gift_product_id' => $gift->id]);

        $this->preview(['savon' => 1])->assertJsonPath('gifts.0.qty', 1);
    }

    public function test_percent_and_free_shipping_by_quantity(): void
    {
        $promotion = $this->promo(['type' => PromotionRuleType::Percent, 'min_qty' => 3, 'value' => 10]);
        PromotionRule::factory()->create(['promotion_id' => $promotion->id, 'product_id' => Product::query()->value('id'), 'type' => PromotionRuleType::Shipping, 'min_qty' => 3, 'value' => null]);

        $this->preview(['savon' => 3])->assertJsonPath('discount', 1500)->assertJsonPath('shipping', 0);
    }

    public function test_scheduled_expired_and_switched_off_promotions_do_nothing(): void
    {
        $this->promo(['min_qty' => 2, 'value' => 8000], ['starts_at' => now()->addDay()]);
        $this->promo(['min_qty' => 2, 'value' => 8000], ['ends_at' => now()->subDay()]);
        $this->promo(['min_qty' => 2, 'value' => 8000], ['is_active' => false]);

        $this->preview(['savon' => 2])->assertJsonPath('discount', 0);
    }

    public function test_a_code_does_not_discount_promoted_lines_unless_combinable(): void
    {
        Coupon::factory()->create(['code' => 'DIX', 'value' => 10]);
        $promotion = $this->promo(['min_qty' => 2, 'value' => 8000]);

        $this->preview(['savon' => 2], ['code' => 'DIX'])->assertJsonPath('discount', 2000);

        $promotion->update(['combinable_with_coupon' => true]);
        $this->preview(['savon' => 2], ['code' => 'DIX'])->assertJsonPath('discount', 2800);
    }

    public function test_product_page_and_promotions_page_show_the_offer(): void
    {
        $this->promo(['type' => PromotionRuleType::Lot, 'min_qty' => 4, 'value' => 15000]);

        $this->get(route('product', 'savon'))->assertOk()->assertSee('4 pour')->assertSee('data-set-qty="4"', false);
        $this->get(route('promotions'))->assertOk()->assertSee('Savon');
    }

    public function test_only_administrators_manage_promotions_unless_managers_are_allowed(): void
    {
        $manager = User::factory()->manager()->create();
        $promotion = $this->promo(['min_qty' => 2, 'value' => 8000]);

        $this->actingAs($manager)->get(route('admin.promotions.index'))->assertOk();
        $this->actingAs($manager)->get(route('admin.promotions.create'))->assertForbidden();
        $this->actingAs($manager)->delete(route('admin.promotions.destroy', $promotion))->assertForbidden();
        $this->actingAs($manager)->post(route('admin.promotions.store'), [])->assertForbidden();

        Setting::putMany(['promotions_managers_can_edit' => true]);
        $this->actingAs($manager)->get(route('admin.promotions.create'))->assertOk();
    }

    public function test_an_administrator_creates_updates_duplicates_and_deletes_a_promotion(): void
    {
        $this->actingAs(User::factory()->admin()->create());
        $id = Product::query()->value('id');
        $payload = ['name' => 'Offre', 'is_active' => 1, 'products' => [['product_id' => $id, 'rules' => [['type' => 'lot', 'min_qty' => 4, 'value' => 15000]]]]];

        $this->post(route('admin.promotions.store'), $payload)->assertRedirect(route('admin.promotions.index'));
        $promotion = Promotion::query()->firstOrFail();
        $this->get(route('admin.promotions.edit', $promotion))->assertOk();
        $this->put(route('admin.promotions.update', $promotion), ['name' => 'Offre 2'] + $payload)->assertRedirect();
        $this->assertSame('Offre 2', $promotion->fresh()->name);
        $this->post(route('admin.promotions.duplicate', $promotion))->assertRedirect();
        $this->assertDatabaseCount('promotion_rules', 2);
        $this->delete(route('admin.promotions.destroy', $promotion))->assertRedirect();
        $this->assertDatabaseCount('promotions', 1);
    }

    public function test_incoherent_advantages_are_refused(): void
    {
        $this->actingAs(User::factory()->admin()->create());
        $id = Product::query()->value('id');
        $send = fn (array $rule) => $this->post(route('admin.promotions.store'), ['name' => 'X', 'products' => [['product_id' => $id, 'rules' => [$rule]]]]);

        $send(['type' => 'lot', 'min_qty' => 4, 'value' => 25000])->assertSessionHasErrors('products.0.rules.0.value');
        $send(['type' => 'lot', 'min_qty' => 1, 'value' => 100])->assertSessionHasErrors('products.0.rules.0.min_qty');
        $send(['type' => 'percent', 'min_qty' => 2, 'value' => 100])->assertSessionHasErrors('products.0.rules.0.value');
        $send(['type' => 'gift', 'min_qty' => 2])->assertSessionHasErrors('products.0.rules.0.gift_product_id');
        $this->assertDatabaseCount('promotions', 0);
    }
}
