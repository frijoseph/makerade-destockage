<?php

namespace Tests\Feature;

use App\Models\EventPage;
use App\Models\Order;
use App\Models\Product;
use App\Models\Setting;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class EventPageTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        Setting::putMany(['shipping_fee' => 5, 'free_shipping_threshold' => 0]);
        Product::factory()->create(['slug' => 'savon-test', 'name' => 'Savon test', 'price' => 20, 'stock' => 50]);
        Product::factory()->create(['slug' => 'lessive-test', 'name' => 'Lessive test', 'price' => 30, 'stock' => 50]);
    }

    /**
     * @return array<string, mixed>
     */
    private function offerPage(array $extra = []): array
    {
        return $extra + [
            'name' => 'Spécial Black Friday', 'title' => 'Black Friday', 'bg_color' => '#111111', 'text_color' => '#ffffff', 'accent_color' => '#ffcc00', 'ribbon_color' => '#c8202f', 'pattern' => 'wicker',
            'effect' => 'blink', 'is_active' => '1', 'show_in_menu' => '1', 'position' => 0,
            'offers' => [['mode' => 'discount', 'title' => 'Pack lessive + savon', 'items' => "savon-test | 2\nlessive-test", 'offer_price' => 50, 'old_price' => '', 'badge' => '', 'text' => '', 'is_active' => '1']],
        ];
    }

    private function livePage(): EventPage
    {
        return EventPage::factory()->create([
            'name' => 'Spécial Noël', 'slug' => 'noel', 'effect' => 'pulse', 'badge' => 'Offre limitée',
            'offers' => [['id' => 'abc', 'mode' => 'discount', 'title' => 'Pack', 'text' => '', 'items' => [['slug' => 'savon-test', 'qty' => 2], ['slug' => 'lessive-test', 'qty' => 1]], 'offer_price' => 50, 'old_price' => null, 'badge' => '', 'is_active' => true]],
        ]);
    }

    private function order(array $items): array
    {
        return ['name' => 'Aya Koné', 'phone' => '0700000001', 'city' => 'Abidjan', 'address' => 'Cocody', 'payment_method' => 'wave', 'items' => $items];
    }

    public function test_admin_can_create_update_switch_off_and_delete_a_page(): void
    {
        $this->actingAs(User::factory()->admin()->create());

        $this->post(route('admin.events.store'), $this->offerPage())->assertRedirect(route('admin.events.index'));

        $event = EventPage::query()->firstOrFail();
        $this->assertSame('special-black-friday', $event->slug);
        $this->assertSame([['slug' => 'savon-test', 'qty' => 2], ['slug' => 'lessive-test', 'qty' => 1]], $event->offers[0]['items']);

        $this->put(route('admin.events.update', $event), $this->offerPage(['name' => 'Spécial Noël']))->assertRedirect();
        $this->assertSame('Spécial Noël', $event->fresh()->name);

        $this->patch(route('admin.events.toggle', $event->fresh()))->assertRedirect();
        $this->assertFalse($event->fresh()->is_active);

        $this->delete(route('admin.events.destroy', $event->fresh()))->assertRedirect(route('admin.events.index'));
        $this->assertDatabaseCount('event_pages', 0);
    }

    public function test_admin_screens_render_and_show_existing_offers(): void
    {
        $event = $this->livePage();
        $this->actingAs(User::factory()->admin()->create());

        $this->get(route('admin.events.index'))->assertOk()->assertSee('Spécial Noël')->assertSee('En ligne');
        $this->get(route('admin.events.create'))->assertOk()->assertSee('Nouvelle page offre');
        $this->get(route('admin.events.edit', $event))->assertOk()->assertSee('savon-test | 2')->assertSee('Pack');
    }

    public function test_offer_form_proposes_a_product_picker_with_the_catalogue(): void
    {
        $event = $this->livePage();
        $this->actingAs(User::factory()->admin()->create());

        $this->get(route('admin.events.edit', $event))
            ->assertOk()
            ->assertSee('data-picker', false)
            ->assertSee('id="product-catalog"', false)
            ->assertSee('savon-test', false)
            ->assertSee('Plus d’options', false);
    }

    public function test_period_is_written_in_french_and_the_timer_counts_days(): void
    {
        EventPage::factory()->create(['slug' => 'semaine', 'starts_at' => '2026-10-26 08:00:00', 'ends_at' => now()->addDays(2), 'pattern' => 'gingham']);

        $this->assertSame('Du lundi 26 au samedi 31 octobre 2026', (new EventPage)->forceFill(['starts_at' => '2026-10-26 08:00:00', 'ends_at' => '2026-10-31 23:59:00'])->periodLabel());
        $this->get(route('event', 'semaine'))->assertOk()->assertSee('data-d', false)->assertSee('ev-pat-gingham', false)->assertSee('Du lundi 26');
    }

    public function test_live_events_are_listed_in_the_category_menu(): void
    {
        $this->livePage();

        $this->get(route('home'))->assertOk()->assertSee('ev-cat', false)->assertSee('Spécial Noël');
    }

    public function test_an_offer_photo_replaces_the_automatic_basket(): void
    {
        $this->livePage();
        $this->get(route('event', 'noel'))->assertOk()->assertSee('ev-basket', false)->assertDontSee('ev-photo', false);

        EventPage::query()->where('slug', 'noel')->firstOrFail()->update(['offers' => [['id' => 'abc', 'title' => 'Pack', 'text' => '', 'items' => [['slug' => 'savon-test', 'qty' => 1]], 'offer_price' => 15, 'old_price' => null, 'badge' => '', 'image' => 'events/panier.webp', 'is_active' => true]]]);
        $this->get(route('event', 'noel'))->assertOk()->assertSee('ev-photo', false)->assertSee('events/panier.webp');
    }

    public function test_an_offer_needs_known_products_and_a_price(): void
    {
        $this->actingAs(User::factory()->admin()->create());

        $this->post(route('admin.events.store'), $this->offerPage(['offers' => [['title' => 'X', 'items' => 'inconnu | 1', 'offer_price' => 10]]]))
            ->assertSessionHasErrors('offers');
        $this->post(route('admin.events.store'), $this->offerPage(['offers' => [['title' => 'X', 'items' => 'savon-test | 1', 'offer_price' => 0]]]))
            ->assertSessionHasErrors('offers.0.offer_price');
        $this->assertDatabaseCount('event_pages', 0);
    }

    public function test_live_page_shows_its_offers_and_a_menu_link(): void
    {
        $this->livePage();

        $this->get(route('event', 'noel'))->assertOk()->assertSee('Pack')->assertSee('data-offer-add', false)->assertSee('-29 %');
        $this->get(route('home'))->assertOk()->assertSee('Spécial Noël')->assertSee('ev-fx-pulse', false)->assertSee(route('event', 'noel'), false);
    }

    public function test_switched_off_or_ended_pages_are_hidden_from_customers_and_the_menu(): void
    {
        EventPage::factory()->offline()->create(['name' => 'Page cachee', 'slug' => 'cachee']);
        EventPage::factory()->create(['name' => 'Page finie', 'slug' => 'finie', 'ends_at' => now()->subHour()]);

        $this->get(route('event', 'cachee'))->assertNotFound();
        $this->get(route('event', 'finie'))->assertNotFound();
        $this->get(route('home'))->assertOk()->assertDontSee('Page cachee')->assertDontSee('Page finie');

        $this->actingAs(User::factory()->admin()->create());
        $this->get(route('event', 'cachee'))->assertOk()->assertSee('Aperçu');
    }

    public function test_pack_price_is_applied_in_the_cart_and_on_the_order(): void
    {
        $this->livePage();
        $items = ['savon-test' => 2, 'lessive-test' => 1];

        // 2 × 20 + 30 = 70 au prix normal, 50 avec l'offre
        $this->postJson(route('promo.coupon'), ['items' => $items])->assertOk()->assertJsonPath('discount', 20)->assertJsonPath('offers.0.title', 'Pack')->assertJsonPath('total', 55);

        $this->postJson(route('checkout.store'), $this->order($items))->assertCreated();
        $order = Order::query()->firstOrFail();
        $this->assertEquals(70, $order->subtotal);
        $this->assertEquals(20, $order->discount);
        $this->assertEquals(55, $order->total);
    }

    public function test_offer_needs_all_its_products_and_repeats_with_the_quantities(): void
    {
        $this->livePage();

        $this->postJson(route('promo.coupon'), ['items' => ['savon-test' => 2]])->assertOk()->assertJsonPath('discount', 0);
        $this->postJson(route('promo.coupon'), ['items' => ['savon-test' => 4, 'lessive-test' => 2]])->assertOk()->assertJsonPath('discount', 40);
        $this->postJson(route('promo.coupon'), ['items' => ['savon-test' => 5, 'lessive-test' => 2]])->assertOk()->assertJsonPath('discount', 40);
    }

    public function test_a_switched_off_page_grants_no_discount(): void
    {
        $this->livePage()->update(['is_active' => false]);

        $this->postJson(route('promo.coupon'), ['items' => ['savon-test' => 2, 'lessive-test' => 1]])->assertOk()->assertJsonPath('discount', 0);
    }
}
