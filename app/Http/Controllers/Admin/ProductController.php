<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\ProductRequest;
use App\Models\Brand;
use App\Models\Category;
use App\Models\MediaFile;
use App\Models\Product;
use App\Models\Setting;
use App\StockMovementType;
use App\Support\Inventory;
use App\Support\Media\MediaLibrary;
use App\Support\Media\ProductPhotoStudio;
use App\Support\ProductVariants;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

class ProductController extends Controller
{
    /**
     * Request fields that are not columns of the products table.
     *
     * @var list<string>
     */
    private const NON_COLUMN_FIELDS = ['image_media_id', 'gallery_media_ids', 'image', 'remove_image', 'stock', 'gallery', 'remove_gallery', 'promote_image', 'variants'];

    private const MAX_GALLERY = 12;

    public function index(Request $request): View
    {
        $products = Product::query()
            ->with(['category', 'brand'])
            ->withCount('variants')
            ->when($request->query('q'), fn ($query, $search) => $query->where(fn ($query) => $query
                ->where('name', 'like', "%{$search}%")
                ->orWhere('sku', 'like', "%{$search}%")
                ->orWhere('variant', 'like', "%{$search}%")))
            ->when($request->query('category'), fn ($query, $category) => $query->where('category_id', $category))
            ->when($request->query('brand'), fn ($query, $brand) => $brand === 'none' ? $query->whereNull('brand_id') : $query->where('brand_id', $brand))
            ->when($request->query('promo') === '1', fn ($query) => $query->whereNotNull('old_price')->whereColumn('old_price', '>', 'price'))
            ->when($request->query('stock') === 'low', fn ($query) => $query->lowStock())
            ->when($request->query('status') === 'inactive', fn ($query) => $query->where('is_active', false))
            ->when($request->query('status') === 'active', fn ($query) => $query->where('is_active', true))
            ->when(true, fn ($query) => match ($request->query('sort')) {
                'stock' => $query->orderBy('stock'),
                'price_asc' => $query->orderBy('price'),
                'price_desc' => $query->orderByDesc('price'),
                'recent' => $query->latest('id'),
                default => $query->orderBy('name'),
            })
            ->paginate(20)
            ->withQueryString();

        return view('admin.products.index', [
            'stats' => [
                'active' => Product::query()->where('is_active', true)->count(),
                'hidden' => Product::query()->where('is_active', false)->count(),
                'low' => Product::query()->active()->lowStock()->where('stock', '>', 0)->count(),
                'out' => Product::query()->active()->where('stock', 0)->count(),
            ],
            'products' => $products,
            'categories' => Category::query()->orderBy('position')->get(),
            'brands' => Brand::query()->orderBy('name')->get(),
        ]);
    }

    public function create(): View
    {
        return view('admin.products.form', $this->formData(new Product([
            'is_active' => true,
            'kind' => Product::KINDS[0],
            'c1' => Setting::get('theme_color'),
            'c2' => '#ffffff',
            'low_stock_threshold' => (int) Setting::get('default_low_stock_threshold'),
            'stock' => 0,
            'sku' => $this->nextSku(),
        ])));
    }

    public function store(ProductRequest $request): RedirectResponse
    {
        $data = $request->safe()->except(self::NON_COLUMN_FIELDS);
        $variants = (array) $request->validated('variants', []);
        $initialStock = $variants === [] ? (int) $request->validated('stock') : 0;

        $product = DB::transaction(function () use ($request, $data, $initialStock, $variants): Product {
            $product = Product::query()->create($data + ['stock' => 0]);

            if ($request->hasFile('image')) {
                $product->update(['image' => MediaLibrary::storeForProduct($request->file('image'), $product)]);
            } elseif ($media = $this->pickedImage($request)) {
                $product->update(['image' => $media->path]);
            }

            $this->saveExtras($request, $product, $variants);

            if ($initialStock > 0) {
                Inventory::move($product, StockMovementType::Restock, $initialStock, 'Stock initial', user: $request->user());
            }

            return $product;
        });

        if ($product->image) {
            ProductPhotoStudio::proposeAutomatically($product);
        }

        return redirect()->route('admin.products.index')->with('status', "Produit « {$product->name} » créé.");
    }

    public function edit(Product $product): View
    {
        return view('admin.products.form', $this->formData($product));
    }

    public function update(ProductRequest $request, Product $product): RedirectResponse
    {
        $data = $request->safe()->except(self::NON_COLUMN_FIELDS);

        $picked = $this->pickedImage($request);

        if ($request->boolean('remove_image') || $request->hasFile('image') || $picked) {
            $this->deleteImage($product);
            $data['image'] = match (true) {
                $request->hasFile('image') => MediaLibrary::storeForProduct($request->file('image'), $product),
                $picked !== null => $picked->path,
                default => null,
            };
        }

        DB::transaction(function () use ($request, $product, $data): void {
            $product->update($data);
            $this->saveExtras($request, $product, (array) $request->validated('variants', []));
        });

        if (array_key_exists('image', $data) && $product->image) {
            ProductPhotoStudio::proposeAutomatically($product);
        }

        return redirect()->route('admin.products.index')->with('status', "Produit « {$product->name} » mis à jour.");
    }

    public function destroy(Product $product): RedirectResponse
    {
        if ($product->orderItems()->exists()) {
            $product->update(['is_active' => false]);

            return back()->with('status', "« {$product->name} » a déjà été commandé : il a été désactivé au lieu d’être supprimé.");
        }

        ProductPhotoStudio::purge($product);
        ProductVariants::deleteMedia($product);
        $product->delete();

        return back()->with('status', "Produit « {$product->name} » supprimé.");
    }

    /**
     * Gallery photos and variants, saved with the product.
     *
     * @param  array<int, array<string, mixed>>  $variants
     */
    private function saveExtras(ProductRequest $request, Product $product, array $variants): void
    {
        $uploads = array_values((array) $request->file('gallery', []));
        $removals = (array) $request->validated('remove_gallery', []);
        $mediaPaths = MediaFile::query()->whereIn('id', (array) $request->validated('gallery_media_ids', []))->pluck('path')->all();
        $remaining = $product->images()->whereNotIn('id', $removals)->count() + count($uploads) + count($mediaPaths);

        if ($remaining > self::MAX_GALLERY) {
            throw ValidationException::withMessages(['gallery' => 'La galerie est limitée à '.self::MAX_GALLERY.' photos secondaires.']);
        }

        ProductVariants::syncGallery($product, $uploads, $removals, $request->integer('promote_image') ?: null, $mediaPaths);

        if ($variants !== [] || $product->variants()->exists()) {
            ProductVariants::sync($product, $variants, $request->user());
        }
    }

    /**
     * @return array<string, mixed>
     */
    private function formData(Product $product): array
    {
        if ($product->exists) {
            $product->load(['images', 'variants']);
        }

        return [
            'product' => $product,
            'categories' => Category::query()->orderBy('position')->get(),
            'brands' => Brand::query()->orderBy('name')->get(),
        ];
    }

    private function nextSku(): string
    {
        $prefix = mb_strtoupper((string) Setting::get('sku_prefix')).'-';
        $last = Product::query()->where('sku', 'like', $prefix.'%')->max('sku');
        $sequence = $last ? (int) substr($last, strlen($prefix)) + 1 : 1;

        return $prefix.str_pad((string) $sequence, 5, '0', STR_PAD_LEFT);
    }

    private function pickedImage(ProductRequest $request): ?MediaFile
    {
        return $request->filled('image_media_id') ? MediaFile::query()->find($request->integer('image_media_id')) : null;
    }

    /**
     * Files of the media library are never deleted with a product: they belong to the library.
     */
    private function deleteImage(Product $product): void
    {
        if ($product->image && ! MediaLibrary::isInLibrary($product->image)) {
            Storage::disk('public')->delete($product->image);
        }
    }
}
