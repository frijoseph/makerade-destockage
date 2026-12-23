<?php

namespace Tests\Feature;

use App\Models\Product;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class ProductGalleryCommandTest extends TestCase
{
    use RefreshDatabase;

    public function test_secondary_photos_are_built_once_from_the_main_photo(): void
    {
        Storage::fake('public');
        $product = Product::factory()->create(['slug' => 'cinthol-lime', 'image' => null]);

        $this->artisan('products:gallery')->assertSuccessful();

        $this->assertSame(2, $product->images()->count());
        Storage::disk('public')->assertExists('products/gallery/cinthol-lime-1.webp');

        $this->artisan('products:gallery')->assertSuccessful();
        $this->assertSame(2, $product->images()->count());
    }
}
