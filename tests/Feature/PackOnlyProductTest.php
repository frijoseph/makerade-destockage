<?php

namespace Tests\Feature;

use App\Models\Product;
use App\Models\Setting;
use App\Support\CartResolver;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class PackOnlyProductTest extends TestCase
{
    use RefreshDatabase;

    public function test_a_pack_only_product_cannot_be_bought_alone(): void
    {
        Product::factory()->create(['slug' => 'seul', 'pack_only' => false]);
        Product::factory()->create(['slug' => 'en-pack', 'pack_only' => true]);

        $this->assertNotNull(CartResolver::lines(['seul' => 1]));
        $this->assertNull(CartResolver::lines(['en-pack' => 1]));
    }

    public function test_the_product_page_shows_the_message_instead_of_the_buy_button(): void
    {
        Setting::putMany(['pack_only_message' => 'Uniquement en pack !']);
        Product::factory()->create(['slug' => 'en-pack', 'pack_only' => true]);

        $this->get(route('product', 'en-pack'))->assertOk()->assertSee('Uniquement en pack !')->assertDontSee('id="pdAdd"', false);
    }
}
