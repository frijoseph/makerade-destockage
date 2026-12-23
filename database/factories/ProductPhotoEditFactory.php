<?php

namespace Database\Factories;

use App\Models\Product;
use App\Models\ProductPhotoEdit;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<ProductPhotoEdit>
 */
class ProductPhotoEditFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'product_id' => Product::factory(),
            'status' => ProductPhotoEdit::PENDING,
            'original_image' => null,
            'source_path' => 'product-originals/'.fake()->unique()->lexify('????????').'.jpg',
            'preview_path' => 'product-photo-previews/'.fake()->unique()->lexify('????????').'.webp',
            'settings' => ['tolerance' => 24],
            'warnings' => [],
            'processed_at' => now(),
        ];
    }

    public function approved(): static
    {
        return $this->state(fn (): array => [
            'status' => ProductPhotoEdit::APPROVED,
            'preview_path' => null,
            'applied_path' => 'media/root/'.fake()->unique()->lexify('????????').'.webp',
            'reviewed_at' => now(),
        ]);
    }

    public function rejected(): static
    {
        return $this->state(fn (): array => ['status' => ProductPhotoEdit::REJECTED, 'preview_path' => null, 'reviewed_at' => now()]);
    }
}
