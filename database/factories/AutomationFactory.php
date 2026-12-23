<?php

namespace Database\Factories;

use App\Models\Automation;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Automation>
 */
class AutomationFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return ['key' => 'abandoned_cart', 'is_enabled' => true, 'delay' => 1, 'channels' => ['inbox'], 'subject' => 'Votre panier vous attend', 'body' => 'Bonjour {prenom}, {panier}'];
    }
}
