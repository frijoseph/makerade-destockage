<?php

namespace Tests\Feature;

use App\Models\Brand;
use App\Models\Product;
use Database\Seeders\CatalogSeeder;
use Database\Seeders\RealCatalogSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class RealCatalogSeederTest extends TestCase
{
    use RefreshDatabase;

    public function test_it_replaces_the_demo_catalogue_with_the_real_products_and_their_photos(): void
    {
        Storage::fake('public');
        $this->seed(CatalogSeeder::class);

        $this->seed(RealCatalogSeeder::class);

        $this->assertFalse(Product::query()->where('slug', 'like', 'dettol%')->exists());
        $this->assertFalse(Brand::query()->where('slug', 'dettol')->exists());
        $this->assertTrue(Brand::query()->where('slug', 'ariel')->where('is_active', true)->exists());

        $live = Product::query()->where('is_active', true)->get();
        $this->assertGreaterThan(40, $live->count());
        $this->assertSame(0, $live->whereNull('image')->count());
        $this->assertSame(0, $live->where('price', '<=', 0)->count());
    }

    public function test_running_it_twice_does_not_duplicate_anything(): void
    {
        Storage::fake('public');

        $this->seed(RealCatalogSeeder::class);
        $count = Product::query()->count();
        $this->seed(RealCatalogSeeder::class);

        $this->assertSame($count, Product::query()->count());
    }
}
