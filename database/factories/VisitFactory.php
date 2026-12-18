<?php

namespace Database\Factories;

use App\Models\Visit;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Visit>
 */
class VisitFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        $start = now()->subMinutes(fake()->numberBetween(1, 600));

        return [
            'visitor_key' => hash('sha256', fake()->unique()->uuid()),
            'is_returning' => false,
            'started_at' => $start,
            'last_seen_at' => $start->copy()->addMinutes(3),
            'landing_path' => '/',
            'source' => 'direct',
            'device' => 'mobile',
            'browser' => 'Chrome',
            'os' => 'Android',
            'pages_count' => 3,
            'events_count' => 0,
        ];
    }
}
