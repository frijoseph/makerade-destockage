<?php

namespace Tests\Feature;

use App\Models\Product;
use App\Models\ProductImage;
use App\Models\Setting;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class StorefrontEnhancementsTest extends TestCase
{
    use RefreshDatabase;

    public function test_header_is_simple_by_default_and_the_delivery_block_can_be_switched_on(): void
    {
        $this->get(route('home'))->assertOk()->assertDontSee('act-deliver', false);

        Setting::putMany(['header_deliver_enabled' => true]);
        $this->get(route('home'))->assertOk()->assertSee('act-deliver', false);
    }

    public function test_announcement_bar_effect_and_speed_are_configurable(): void
    {
        Setting::putMany(['announcement_effect' => 'typing', 'announcement_speed' => 7]);

        $this->get(route('home'))->assertOk()->assertSee('ann-fx-typing', false)->assertSee('data-speed="7"', false);
    }

    public function test_hero_slides_can_be_hidden_or_scheduled(): void
    {
        $slide = fn (string $title, array $extra = []): array => ['layout' => 'promo', 'theme' => 'fs1', 'title' => $title, 'highlight' => 'mot'] + $extra;
        Setting::putMany(['hero_slides' => [
            $slide('Slidevisible'),
            $slide('Slidemasquee', ['enabled' => '0']),
            $slide('Slideterminee', ['ends_at' => now()->subDay()->toDateTimeString()]),
            $slide('Slidefuture', ['starts_at' => now()->addDay()->toDateTimeString()]),
        ]]);

        $this->get(route('home'))->assertOk()->assertSee('Slidevisible')->assertDontSee('Slidemasquee')->assertDontSee('Slideterminee')->assertDontSee('Slidefuture');
    }

    public function test_trust_messages_reach_the_storefront_without_any_order(): void
    {
        Setting::putMany(['social_proof_messages' => [['title' => 'Confiance', 'text' => 'Paiement à la réception', 'url' => '']]]);

        $this->get(route('home'))->assertOk()->assertSee('socialProof', false)->assertSee('Paiement à la réception', false);

        Setting::putMany(['social_proof_enabled' => false]);
        $this->get(route('home'))->assertOk()->assertDontSee('Paiement à la réception', false);
    }

    public function test_product_card_carries_the_second_photo_for_the_hover_swap(): void
    {
        $product = Product::factory()->create(['slug' => 'duo-photos', 'image' => 'products/principale.jpg', 'stock' => 5]);
        ProductImage::factory()->create(['product_id' => $product->id, 'path' => 'products/secondaire.jpg']);

        $this->get(route('shop'))->assertOk()->assertSee('pimg-alt', false)->assertSee('secondaire.jpg');
    }
}
