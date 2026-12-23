<?php

namespace Database\Seeders;

use App\Models\Brand;
use App\Models\Category;
use App\Models\Product;
use App\Models\Setting;
use App\StockMovementType;
use App\Support\Catalog;
use App\Support\Inventory;
use App\Support\Media\MediaLibrary;
use Illuminate\Database\Seeder;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Str;

/**
 * Replaces the demonstration catalogue with the real products of the shop (prices in FCFA, photos included).
 * Everything stays editable in the admin: prices, stock, texts and photos. Safe to run several times.
 */
class RealCatalogSeeder extends Seeder
{
    private const INITIAL_STOCK = 50;

    public function run(): void
    {
        $directory = database_path('seeders/real-catalog');
        /** @var list<array{image: string, name: string, variant: string, brand: string, color: string, category: string, price: int, description: string}> $items */
        $items = json_decode((string) file_get_contents($directory.'/products.json'), true);

        foreach (Catalog::seedCategories() as $order => $category) {
            Category::query()->firstOrCreate(['slug' => $category['slug']], $category + ['position' => $order]);
        }

        $categories = Category::query()->pluck('id', 'slug');
        $position = 0;
        $brands = [];

        foreach ($items as $index => $item) {
            $brands[$item['brand']] ??= Brand::query()->updateOrCreate(
                ['slug' => Str::slug($item['brand'])],
                ['name' => $item['brand'], 'color' => $item['color'], 'style' => 'plain', 'is_active' => true, 'is_featured' => true, 'position' => $position++],
            );

            $product = Product::query()->updateOrCreate(['slug' => Str::slug($item['brand'].' '.$item['name'])], [
                'category_id' => $categories[$item['category']],
                'brand_id' => $brands[$item['brand']]->id,
                'sku' => mb_strtoupper((string) Setting::get('sku_prefix')).'-R'.str_pad((string) ($index + 1), 4, '0', STR_PAD_LEFT),
                'name' => $item['brand'].' '.$item['name'],
                'variant' => $item['variant'],
                'description' => $item['description'],
                'price' => $item['price'],
                'old_price' => null,
                'low_stock_threshold' => 10,
                'rating' => 4.8,
                'reviews' => 0,
                'kind' => 'bottle',
                'c1' => $item['color'],
                'c2' => '#ffffff',
                'is_new' => false,
                'is_hot' => false,
                'is_active' => true,
            ]);

            if ($product->wasRecentlyCreated) {
                Inventory::move($product, StockMovementType::Restock, self::INITIAL_STOCK, 'Stock initial (à ajuster)');
            }

            if (! $product->image) {
                $path = $directory.'/images/'.$item['image'];
                $product->update(['image' => MediaLibrary::storeForProduct(new UploadedFile($path, $item['image'], 'image/jpeg', null, true), $product)]);
            }
        }

        $this->retireDemoCatalog(array_map(fn (Brand $brand): int => $brand->id, $brands));
    }

    /**
     * Demonstration products and the brands left without any live product leave the shop: removed when nothing refers to them, hidden otherwise.
     *
     * @param  list<int>  $keptBrandIds
     */
    private function retireDemoCatalog(array $keptBrandIds): void
    {
        $slugs = array_column(Catalog::seedProducts(), 'slug');

        Product::query()->whereIn('slug', $slugs)->get()->each(function (Product $product): void {
            if ($product->orderItems()->exists()) {
                $product->update(['is_active' => false]);

                return;
            }

            $product->delete();
        });

        Brand::query()->whereNotIn('id', $keptBrandIds)->whereDoesntHave('products', fn ($query) => $query->where('is_active', true))->get()->each(function (Brand $brand): void {
            if ($brand->products()->exists()) {
                $brand->update(['is_active' => false]);

                return;
            }

            $brand->delete();
        });
    }
}
