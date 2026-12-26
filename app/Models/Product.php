<?php

namespace App\Models;

use App\Support\EventOffers;
use App\Support\Inventory;
use App\Support\RichText;
use Database\Factories\ProductFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Support\Facades\Storage;

#[Fillable([
    'category_id', 'brand_id', 'slug', 'sku', 'name', 'variant', 'option_names', 'description', 'meta_title', 'meta_description',
    'price', 'old_price', 'cost_price', 'stock', 'low_stock_threshold',
    'rating', 'reviews', 'kind', 'c1', 'c2', 'label', 'image',
    'is_new', 'is_hot', 'is_active', 'pack_only',
])]
class Product extends Model
{
    /** @use HasFactory<ProductFactory> */
    use HasFactory;

    /**
     * Packaging shapes drawn by the storefront product-art component.
     *
     * @var list<string>
     */
    public const KINDS = ['bottle', 'pack', 'tube', 'box', 'soap'];

    /**
     * The description is written in the rich text editor: it is cleaned before being saved (plain text is left as typed).
     *
     * @return Attribute<string|null, string|null>
     */
    protected function description(): Attribute
    {
        return Attribute::make(set: fn (?string $value): ?string => RichText::storable($value));
    }

    /**
     * What the editor shows: older plain-text descriptions are converted to formatted text.
     */
    public function editorDescription(): string
    {
        return RichText::toHtml($this->description);
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'price' => 'decimal:2',
            'old_price' => 'decimal:2',
            'cost_price' => 'decimal:2',
            'rating' => 'decimal:1',
            'stock' => 'integer',
            'option_names' => 'array',
            'low_stock_threshold' => 'integer',
            'reviews' => 'integer',
            'is_new' => 'boolean',
            'is_hot' => 'boolean',
            'is_active' => 'boolean',
            'pack_only' => 'boolean',
        ];
    }

    /**
     * @return BelongsTo<Category, $this>
     */
    public function category(): BelongsTo
    {
        return $this->belongsTo(Category::class);
    }

    /**
     * @return BelongsTo<Brand, $this>
     */
    public function brand(): BelongsTo
    {
        return $this->belongsTo(Brand::class);
    }

    /**
     * Secondary photos (the main photo stays in the `image` column).
     *
     * @return HasMany<ProductImage, $this>
     */
    public function images(): HasMany
    {
        return $this->hasMany(ProductImage::class)->orderBy('position')->orderBy('id');
    }

    /**
     * Background replacement of the main photo (absent while the photo has not been processed).
     *
     * @return HasOne<ProductPhotoEdit, $this>
     */
    public function photoEdit(): HasOne
    {
        return $this->hasOne(ProductPhotoEdit::class);
    }

    /**
     * @return HasMany<ProductVariant, $this>
     */
    public function variants(): HasMany
    {
        return $this->hasMany(ProductVariant::class)->orderBy('position')->orderBy('id');
    }

    public function hasVariants(): bool
    {
        return $this->variants->isNotEmpty();
    }

    /**
     * Units that can actually be sold: only the active variants count when there are some.
     */
    public function sellableStock(): int
    {
        if (! Inventory::tracking()) {
            return PHP_INT_MAX;
        }

        return $this->hasVariants()
            ? (int) $this->variants->where('is_active', true)->sum('stock')
            : $this->stock;
    }

    /**
     * @return HasMany<StockMovement, $this>
     */
    public function stockMovements(): HasMany
    {
        return $this->hasMany(StockMovement::class);
    }

    /**
     * @return HasMany<OrderItem, $this>
     */
    public function orderItems(): HasMany
    {
        return $this->hasMany(OrderItem::class);
    }

    /**
     * @param  Builder<Product>  $query
     */
    public function scopeActive(Builder $query): void
    {
        $query->where('is_active', true);
    }

    /**
     * Words of a typed search. Lone punctuation such as « – » or « & » is left out,
     * so a name copied from a list still matches.
     *
     * @return array<int, string>
     */
    public static function searchWords(string $term): array
    {
        $words = preg_split('/\s+/u', trim($term), -1, PREG_SPLIT_NO_EMPTY) ?: [];
        $meaningful = array_values(array_filter($words, fn (string $word): bool => preg_match('/[\p{L}\p{N}]/u', $word) === 1));

        return $meaningful ?: [trim($term)];
    }

    /**
     * Products holding every typed word, in any order, in their name, reference or format.
     *
     * @param  Builder<Product>  $query
     */
    public function scopeSearch(Builder $query, string $term): void
    {
        foreach (self::searchWords($term) as $word) {
            $like = '%'.addcslashes($word, '%_\\').'%';

            $query->where(fn (Builder $query) => $query
                ->where('name', 'like', $like)
                ->orWhere('sku', 'like', $like)
                ->orWhere('variant', 'like', $like));
        }
    }

    /**
     * @param  Builder<Product>  $query
     */
    public function scopeLowStock(Builder $query): void
    {
        $query->whereColumn('stock', '<=', 'low_stock_threshold');
    }

    /**
     * Discount percentage derived from the crossed-out price.
     *
     * @return Attribute<int, never>
     */
    protected function discountPercent(): Attribute
    {
        return Attribute::get(function (): int {
            if (! $this->old_price || (float) $this->old_price <= (float) $this->price) {
                return 0;
            }

            return (int) round((1 - (float) $this->price / (float) $this->old_price) * 100);
        });
    }

    /**
     * Public URL of the product photo: uploaded file first, then the bundled image.
     *
     * @return Attribute<string|null, never>
     */
    protected function imageUrl(): Attribute
    {
        return Attribute::get(function (): ?string {
            if ($this->image) {
                return Storage::disk('public')->url($this->image);
            }

            $file = public_path("img/products/{$this->slug}.jpg");

            if (is_file($file)) {
                return asset("img/products/{$this->slug}.jpg").'?v='.filemtime($file);
            }

            return null;
        });
    }

    public function isLowStock(): bool
    {
        return $this->stock <= $this->low_stock_threshold;
    }

    /**
     * Shape expected by the storefront views and scripts.
     *
     * @return array<string, mixed>
     */
    public function toCatalogArray(): array
    {
        $catalog = [
            'slug' => $this->slug,
            'name' => $this->name,
            'variant' => $this->variant,
            'brand' => $this->brand?->name ?? '',
            'category' => $this->category?->slug ?? '',
            'price' => (float) $this->price,
            'old_price' => $this->old_price !== null ? (float) $this->old_price : null,
            'off' => $this->discount_percent,
            'rating' => (float) ($this->rating ?? 0),
            'reviews' => $this->reviews,
            'kind' => $this->kind,
            'c1' => $this->c1,
            'c2' => $this->c2,
            'label' => $this->label ?? $this->name,
            'is_new' => $this->is_new,
            'hot' => $this->is_hot,
            'stock' => Inventory::tracking() ? $this->sellableStock() : null,
            'sold' => (int) ($this->sold ?? 0),
            'description' => $this->description,
            'meta_title' => $this->meta_title,
            'meta_description' => $this->meta_description,
        ];

        if ($this->pack_only) {
            $catalog['pack_only'] = Setting::get('pack_only_message');
            $event = EventOffers::liveEvents()->first();
            $catalog['pack_url'] = $event ? route('event', $event) : route('shop');
        }

        if ($url = $this->image_url) {
            $catalog['image'] = $url;
        }

        $gallery = array_values(array_filter([$url ?? null, ...$this->images->map(fn (ProductImage $image): string => $image->url)->all()]));
        if (count($gallery) > 1) {
            $catalog['images'] = $gallery;
        }

        if ($this->hasVariants()) {
            $activeVariants = $this->variants->where('is_active', true)->values();
            $catalog['option_names'] = array_values(array_filter((array) $this->option_names));
            $catalog['variants'] = $activeVariants->map(fn (ProductVariant $variant): array => [
                'id' => $variant->id,
                'name' => $variant->name,
                'options' => array_values(array_filter([$variant->option1, $variant->option2, $variant->option3], fn ($option): bool => $option !== null && $option !== '')),
                'price' => $variant->effectivePrice(),
                'old_price' => $variant->effectiveOldPrice(),
                'stock' => Inventory::tracking() ? $variant->stock : null,
                'image' => $variant->image_url,
            ])->all();

            $prices = $activeVariants->map(fn (ProductVariant $variant): float => $variant->effectivePrice());
            if ($prices->isNotEmpty() && $prices->min() < $prices->max()) {
                $catalog['price_from'] = $prices->min();
            }
        }

        return $catalog;
    }
}
