<?php

namespace Tests\Feature;

use App\Models\Product;
use App\Models\Setting;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class WhatsAppTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        config(['shop.catalog_from_db' => true]);
        Setting::putMany(['whatsapp_number' => '2250700000000', 'shop_name' => 'Boutique Test']);
    }

    public function test_the_contact_page_offers_to_write_about_a_product(): void
    {
        Product::factory()->create(['name' => 'Lessive Aloe Vera', 'slug' => 'lessive-aloe', 'price' => 3500, 'stock' => 5]);

        $this->get(route('contact'))->assertOk()->assertSee('Une question sur un produit ?')->assertSee('Lessive Aloe Vera')->assertSee('data-wa-send', false);

        Setting::putMany(['whatsapp_product_enabled' => false]);

        $this->get(route('contact'))->assertOk()->assertDontSee('Une question sur un produit ?');
    }

    public function test_the_product_message_template_is_shared_with_the_scripts(): void
    {
        Setting::putMany(['whatsapp_product_message' => 'Je veux {product} ({price}) {link}']);

        $this->get(route('home'))->assertOk()->assertSee('"whatsapp":{"number":"2250700000000","productMessage":"Je veux {product} ({price}) {link}"}', false);
    }

    public function test_a_placed_order_can_be_sent_to_the_shop_on_whatsapp(): void
    {
        Product::factory()->create(['name' => 'Savon Test', 'slug' => 'savon-test', 'price' => 1000, 'stock' => 9]);

        $response = $this->postJson(route('checkout.store'), [
            'name' => 'Adjoua Kouassi', 'phone' => '+2250708091011', 'city' => 'Abidjan', 'address' => 'Yopougon',
            'payment_method' => 'wave', 'items' => ['savon-test' => 2],
        ])->assertCreated();

        $link = $response->json('whatsapp');
        $this->assertStringStartsWith('https://wa.me/2250700000000?text=', $link);
        $message = urldecode(substr($link, strlen('https://wa.me/2250700000000?text=')));
        $this->assertStringContainsString($response->json('number'), $message);
        $this->assertStringContainsString('2 × Savon Test', $message);
        $this->assertStringContainsString('Adjoua Kouassi', $message);

        $this->get($response->json('redirect'))->assertOk()->assertSee('Envoyer ma commande sur WhatsApp')->assertSee('https://wa.me/2250700000000', false);

        Setting::putMany(['whatsapp_order_enabled' => false]);

        $this->get($response->json('redirect'))->assertOk()->assertDontSee('Envoyer ma commande sur WhatsApp');
    }
}
