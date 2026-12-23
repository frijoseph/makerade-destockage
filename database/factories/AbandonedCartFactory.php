<?php

namespace Database\Factories;

use App\Models\AbandonedCart;
use App\Models\Customer;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<AbandonedCart>
 */
class AbandonedCartFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return ['customer_id' => Customer::factory(), 'items' => ['savon-test' => 2], 'subtotal' => 5000];
    }
}
