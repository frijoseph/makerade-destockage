<?php

namespace Database\Factories;

use App\Models\Visit;
use App\Models\VisitEvent;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<VisitEvent>
 */
class VisitEventFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'visit_id' => Visit::factory(),
            'type' => 'page_view',
            'path' => '/',
            'created_at' => now(),
        ];
    }
}
