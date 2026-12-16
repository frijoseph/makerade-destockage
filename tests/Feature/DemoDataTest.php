<?php

namespace Tests\Feature;

use App\Models\Order;
use App\Models\Product;
use App\Models\Setting;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class DemoDataTest extends TestCase
{
    use RefreshDatabase;

    public function test_demo_data_is_filled_without_touching_stock_then_cleared(): void
    {
        $products = Product::factory()->count(5)->create(['stock' => 500]);

        $this->artisan('demo:fill', ['--days' => 10, '--customers' => 6])->assertSuccessful();

        $this->assertGreaterThan(0, Order::query()->where('notes', '[DEMO]')->count());
        $this->assertSame(2500, (int) Product::query()->whereIn('id', $products->modelKeys())->sum('stock'));
        $this->assertTrue((bool) Setting::get('testimonials_enabled'));
        $this->get('/')->assertOk()->assertSee('Ils nous font confiance');

        $this->artisan('demo:fill')->assertFailed();
        $this->artisan('demo:clear')->assertSuccessful();

        $this->assertSame(0, Order::query()->count());
        $this->assertFalse((bool) Setting::get('testimonials_enabled'));
        $this->get('/')->assertOk()->assertDontSee('Ils nous font confiance');
    }
}
