<?php

namespace Tests\Feature;

use App\Models\Coupon;
use App\Models\Setting;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class CouponPruneTest extends TestCase
{
    use RefreshDatabase;

    public function test_only_expired_unused_personal_codes_are_deleted_after_the_delay(): void
    {
        Setting::putMany(['coupon_personal_retention_days' => 30]);

        $old = Coupon::factory()->create(['customer_phone' => '+2250700000001', 'ends_at' => now()->subDays(40)]);
        $recent = Coupon::factory()->create(['customer_phone' => '+2250700000001', 'ends_at' => now()->subDays(5)]);
        $used = Coupon::factory()->create(['customer_phone' => '+2250700000001', 'ends_at' => now()->subDays(60), 'used_count' => 1]);
        $shared = Coupon::factory()->create(['customer_phone' => null, 'ends_at' => now()->subDays(90)]);
        $valid = Coupon::factory()->create(['customer_phone' => '+2250700000001', 'ends_at' => now()->addDays(5)]);

        $this->artisan('coupons:prune')->assertSuccessful();

        $this->assertModelMissing($old);
        foreach ([$recent, $used, $shared, $valid] as $kept) {
            $this->assertModelExists($kept);
        }
    }

    public function test_a_delay_of_zero_keeps_everything(): void
    {
        Setting::putMany(['coupon_personal_retention_days' => 0]);
        $old = Coupon::factory()->create(['customer_phone' => '+2250700000001', 'ends_at' => now()->subDays(400)]);

        $this->artisan('coupons:prune')->assertSuccessful();

        $this->assertModelExists($old);
    }
}
