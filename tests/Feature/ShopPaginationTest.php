<?php

namespace Tests\Feature;

use App\Models\Product;
use App\Models\Setting;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ShopPaginationTest extends TestCase
{
    use RefreshDatabase;

    private function seedProducts(int $count): void
    {
        for ($i = 1; $i <= $count; $i++) {
            Product::factory()->create(['name' => sprintf('Produit %02d', $i), 'slug' => 'produit-'.$i, 'price' => $i * 100]);
        }
    }

    public function test_the_shop_is_paginated_with_the_configured_size(): void
    {
        Setting::putMany(['shop_per_page' => 12]);
        $this->seedProducts(30);

        $this->get(route('shop'))
            ->assertOk()
            ->assertSee('30', false)
            ->assertSee('class="spager"', false)
            ->assertSee('page=2', false);

        $this->assertSame(12, substr_count($this->get(route('shop'))->getContent(), 'class="grid-item"'));
        $this->assertSame(6, substr_count($this->get(route('shop', ['page' => 3]))->getContent(), 'class="grid-item"'));
    }

    public function test_the_visitor_can_pick_the_page_size_and_the_sort_order(): void
    {
        $this->seedProducts(30);

        $content = $this->get(route('shop', ['per' => 24, 'sort' => 'high']))->getContent();

        $this->assertSame(24, substr_count($content, 'class="grid-item"'));
        $this->assertLessThan(strpos($content, 'Produit 05'), strpos($content, 'Produit 30'));
    }

    public function test_a_page_beyond_the_last_one_redirects_to_the_last_page(): void
    {
        Setting::putMany(['shop_per_page' => 12]);
        $this->seedProducts(30);

        $this->get(route('shop', ['page' => 99]))->assertRedirect(route('shop', ['page' => 3]));
    }
}
