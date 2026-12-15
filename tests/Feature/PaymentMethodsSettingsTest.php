<?php

namespace Tests\Feature;

use App\Models\Product;
use App\Models\Setting;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class PaymentMethodsSettingsTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        config(['shop.catalog_from_db' => true]);
        Setting::putMany(['whatsapp_number' => '2250700000000', 'shop_name' => 'Boutique Test']);
        Product::factory()->create(['name' => 'Savon Test', 'slug' => 'savon-test', 'price' => 1000, 'stock' => 9]);
    }

    public function test_the_cart_shows_the_custom_name_and_merchant_number_of_each_method(): void
    {
        Setting::putMany([
            'pay_orange_money_label' => 'Orange Money CI',
            'pay_orange_money_number' => '07 11 22 33 44',
            'pay_orange_money_holder' => 'Makerade SARL',
            'pay_orange_money_note' => 'Indiquez votre numéro de commande en référence.',
        ]);

        $this->get(route('cart'))->assertOk()
            ->assertSee('Orange Money CI')
            ->assertSee('data-pay-info="orange_money"', false)
            ->assertSee('07 11 22 33 44')
            ->assertSee('Makerade SARL')
            ->assertSee('Indiquez votre numéro de commande en référence.');
    }

    public function test_a_method_without_number_or_note_shows_no_payment_panel(): void
    {
        $this->get(route('cart'))->assertOk()->assertDontSee('data-pay-info="wave"', false);
    }

    public function test_the_confirmation_gives_the_merchant_number_and_a_whatsapp_link_for_the_screenshot(): void
    {
        Setting::putMany(['pay_wave_number' => '0500000001', 'pay_wave_label' => 'Wave CI']);

        $response = $this->postJson(route('checkout.store'), [
            'name' => 'Adjoua Kouassi', 'phone' => '+2250708091011', 'city' => 'Abidjan', 'address' => 'Yopougon',
            'payment_method' => 'wave', 'items' => ['savon-test' => 1],
        ])->assertCreated();

        $page = $this->get($response->json('redirect'))->assertOk()
            ->assertSee('Réglez votre commande')
            ->assertSee('0500000001')
            ->assertSee('Envoyer la capture sur WhatsApp');

        $this->assertStringContainsString('https://wa.me/2250700000000?text=', $page->getContent());
        $this->assertStringContainsString(rawurlencode('par Wave CI'), $page->getContent());
    }

    public function test_cash_on_delivery_and_a_disabled_proof_show_no_payment_block(): void
    {
        $cash = $this->postJson(route('checkout.store'), [
            'name' => 'Adjoua Kouassi', 'phone' => '+2250708091011', 'city' => 'Abidjan', 'address' => 'Yopougon',
            'payment_method' => 'cash_on_delivery', 'items' => ['savon-test' => 1],
        ])->assertCreated();

        $this->get($cash->json('redirect'))->assertOk()->assertDontSee('Réglez votre commande');

        Setting::putMany(['payment_proof_enabled' => false, 'pay_wave_number' => '0500000001']);
        $wave = $this->postJson(route('checkout.store'), [
            'name' => 'Adjoua Kouassi', 'phone' => '+2250708091011', 'city' => 'Abidjan', 'address' => 'Yopougon',
            'payment_method' => 'wave', 'items' => ['savon-test' => 1],
        ])->assertCreated();

        $this->get($wave->json('redirect'))->assertOk()->assertSee('0500000001')->assertDontSee('Envoyer la capture sur WhatsApp');
    }
}
