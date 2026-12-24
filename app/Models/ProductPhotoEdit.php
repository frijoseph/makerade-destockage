<?php

namespace App\Models;

use Database\Factories\ProductPhotoEditFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Facades\Storage;

/**
 * Background replacement of a product's main photo. The original is always kept (`source_path` is a private copy,
 * `original_image` the path the product used before), and the new photo only goes live once it has been approved.
 */
#[Fillable(['product_id', 'status', 'original_image', 'source_path', 'preview_path', 'applied_path', 'settings', 'warnings', 'cropped_only', 'busy_background', 'risky', 'processed_at', 'reviewed_at'])]
class ProductPhotoEdit extends Model
{
    /** @use HasFactory<ProductPhotoEditFactory> */
    use HasFactory;

    public const PENDING = 'pending';

    public const APPROVED = 'approved';

    public const REJECTED = 'rejected';

    public const REVERTED = 'reverted';

    public const SKIPPED = 'skipped';

    /**
     * @var array<string, string>
     */
    public const STATUS_LABELS = [
        self::PENDING => 'À valider',
        self::APPROVED => 'Validée',
        self::REJECTED => 'Refusée',
        self::REVERTED => 'Original rétabli',
        self::SKIPPED => 'Non traitable',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'settings' => 'array',
            'warnings' => 'array',
            'cropped_only' => 'boolean',
            'busy_background' => 'boolean',
            'risky' => 'boolean',
            'processed_at' => 'datetime',
            'reviewed_at' => 'datetime',
        ];
    }

    /**
     * @return BelongsTo<Product, $this>
     */
    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class);
    }

    public function statusLabel(): string
    {
        return self::STATUS_LABELS[$this->status] ?? $this->status;
    }

    public function isLive(): bool
    {
        return $this->status === self::APPROVED && $this->applied_path !== null;
    }

    /**
     * @return Attribute<string|null, never>
     */
    protected function previewUrl(): Attribute
    {
        return Attribute::get(fn (): ?string => $this->preview_path ? Storage::disk('public')->url($this->preview_path) : null);
    }

    /**
     * @return Attribute<string, never>
     */
    protected function sourceUrl(): Attribute
    {
        return Attribute::get(fn (): string => Storage::disk('public')->url($this->source_path));
    }

    /**
     * @return Attribute<string|null, never>
     */
    protected function appliedUrl(): Attribute
    {
        return Attribute::get(fn (): ?string => $this->applied_path ? Storage::disk('public')->url($this->applied_path) : null);
    }
}
