<?php

namespace App\Models;

use App\Support\Catalog;
use Database\Factories\PromotionFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * A quantity or gift promotion on one or several products, each with its own advantages (see PromotionRule).
 */
#[Fillable(['name', 'label', 'is_active', 'combinable_with_coupon', 'priority', 'starts_at', 'ends_at', 'created_by', 'updated_by'])]
class Promotion extends Model
{
    /** @use HasFactory<PromotionFactory> */
    use HasFactory;

    protected static function booted(): void
    {
        static::saved(fn () => Catalog::flush());
        static::deleted(fn () => Catalog::flush());
    }

    /**
     * Creating and changing promotions is reserved to administrators, unless the shop lets managers do it (Réglages).
     */
    public static function canBeManagedBy(?User $user): bool
    {
        return $user !== null && ($user->isAdmin() || ($user->canAccessAdmin() && (bool) Setting::get('promotions_managers_can_edit')));
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'is_active' => 'boolean',
            'combinable_with_coupon' => 'boolean',
            'starts_at' => 'datetime',
            'ends_at' => 'datetime',
        ];
    }

    /**
     * @return HasMany<PromotionRule, $this>
     */
    public function rules(): HasMany
    {
        return $this->hasMany(PromotionRule::class)->orderBy('position')->orderBy('id');
    }

    /**
     * Promotions that apply right now.
     *
     * @param  Builder<Promotion>  $query
     */
    public function scopeLive(Builder $query): void
    {
        $query->where('is_active', true)
            ->where(fn (Builder $query) => $query->whereNull('starts_at')->orWhere('starts_at', '<=', now()))
            ->where(fn (Builder $query) => $query->whereNull('ends_at')->orWhere('ends_at', '>=', now()));
    }

    /**
     * « off » (switched off), « scheduled », « expired » or « live ».
     */
    public function state(): string
    {
        return match (true) {
            ! $this->is_active => 'off',
            $this->starts_at?->isFuture() === true => 'scheduled',
            $this->ends_at?->isPast() === true => 'expired',
            default => 'live',
        };
    }
}
