<?php

namespace App\Models;

use App\PromotionRuleType;
use Database\Factories\PromotionRuleFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * One advantage of a promotion for one product: the condition is « min_qty » units bought.
 */
#[Fillable(['promotion_id', 'product_id', 'type', 'min_qty', 'value', 'gift_product_id', 'gift_variant_id', 'gift_qty', 'max_times', 'position'])]
class PromotionRule extends Model
{
    /** @use HasFactory<PromotionRuleFactory> */
    use HasFactory;

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return ['type' => PromotionRuleType::class, 'value' => 'float', 'min_qty' => 'integer', 'gift_qty' => 'integer', 'max_times' => 'integer'];
    }

    /**
     * @return BelongsTo<Promotion, $this>
     */
    public function promotion(): BelongsTo
    {
        return $this->belongsTo(Promotion::class);
    }

    /**
     * @return BelongsTo<Product, $this>
     */
    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class);
    }

    /**
     * @return BelongsTo<Product, $this>
     */
    public function giftProduct(): BelongsTo
    {
        return $this->belongsTo(Product::class, 'gift_product_id');
    }

    /**
     * @return BelongsTo<ProductVariant, $this>
     */
    public function giftVariant(): BelongsTo
    {
        return $this->belongsTo(ProductVariant::class, 'gift_variant_id');
    }
}
