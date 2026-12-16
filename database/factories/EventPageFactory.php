<?php

namespace Database\Factories;

use App\Models\EventPage;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/**
 * @extends Factory<EventPage>
 */
class EventPageFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        $name = fake()->unique()->words(2, true);

        return [
            'name' => Str::title($name),
            'slug' => Str::slug($name),
            'title' => Str::title($name),
            'subtitle' => fake()->sentence(),
            'bg_color' => '#0f4a1f',
            'text_color' => '#ffffff',
            'accent_color' => '#f2a516',
            'effect' => 'none',
            'is_active' => true,
            'show_in_menu' => true,
            'position' => 0,
            'offers' => [],
        ];
    }

    public function offline(): static
    {
        return $this->state(['is_active' => false]);
    }
}
