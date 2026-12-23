<?php

namespace Tests\Feature;

use App\Models\Setting;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class HomeShowcaseTest extends TestCase
{
    use RefreshDatabase;

    public function test_animated_showcase_is_shown_by_default_and_can_be_switched_off(): void
    {
        $this->get(route('home'))->assertOk()->assertSee('shw-grid', false)->assertSee('Livraison rapide')->assertSee('shw-truck', false);

        Setting::putMany(['showcase_enabled' => false]);
        $this->get(route('home'))->assertOk()->assertDontSee('shw-grid', false);
    }

    public function test_showcase_panels_title_text_and_animation_are_configurable(): void
    {
        Setting::putMany([
            'showcase_title' => 'Notre vitrine',
            'showcase_items' => [['kind' => 'machine', 'title' => 'Linge éclatant', 'text' => 'Texte libre', 'url' => '/shop']],
        ]);

        $this->get(route('home'))->assertOk()
            ->assertSee('Notre vitrine')->assertSee('Linge éclatant')->assertSee('Texte libre')
            ->assertSee('shw-drum', false)->assertDontSee('shw-truck', false);
    }

    public function test_showcase_ignores_unknown_animation_kinds(): void
    {
        Setting::putMany(['showcase_items' => [['kind' => 'script', 'title' => 'Intrus']]]);

        $this->get(route('home'))->assertOk()->assertDontSee('Intrus');
    }

    public function test_product_cards_have_a_quick_add_button(): void
    {
        $this->seed(DatabaseSeeder::class);

        $this->get(route('shop'))->assertOk()->assertSee('class="qadd"', false)->assertSee('data-quick', false);
    }

    public function test_mobile_bottom_bar_is_off_by_default_so_account_and_cart_stay_in_the_header(): void
    {
        $this->get(route('home'))->assertOk()->assertDontSee('class="mnav"', false)->assertSee('act-acc', false)->assertSee('act-cart', false);

        Setting::putMany(['mobile_nav_enabled' => true]);
        $this->get(route('home'))->assertOk()->assertSee('class="mnav"', false);
    }
}
