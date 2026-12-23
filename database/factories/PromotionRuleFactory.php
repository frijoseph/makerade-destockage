<?php

namespace Database\Factories;

use App\Models\Product;
use App\Models\Promotion;
use App\Models\PromotionRule;
use App\PromotionRuleType;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<PromotionRule>
 */
class PromotionRuleFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return ['promotion_id' => Promotion::factory(), 'product_id' => Product::factory(), 'type' => PromotionRuleType::Lot, 'min_qty' => 4, 'value' => 15000];
    }
}
