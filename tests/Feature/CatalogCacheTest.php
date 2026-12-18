<?php

namespace Tests\Feature;

use App\Models\Product;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Tests\TestCase;

class CatalogCacheTest extends TestCase
{
    use RefreshDatabase;

    public function test_the_catalogue_is_kept_in_cache_and_rebuilt_when_a_product_changes(): void
    {
        $product = Product::factory()->create(['slug' => 'savon-test', 'price' => 20, 'stock' => 5]);
        $this->get(route('shop'))->assertOk();

        $version = (string) Cache::get('catalog:version', '1');
        $this->assertTrue(Cache::has("catalog:products:{$version}"));

        $product->update(['price' => 25]);

        $this->assertNotSame($version, (string) Cache::get('catalog:version', '1'));
        $this->get(route('product', 'savon-test'))->assertOk()->assertSee('25');
    }
}
