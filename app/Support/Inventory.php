<?php

namespace App\Support;

use App\Models\Order;
use App\Models\Product;
use App\Models\ProductVariant;
use App\Models\Setting;
use App\Models\StockMovement;
use App\Models\User;
use App\StockMovementType;
use DomainException;
use Illuminate\Support\Facades\DB;

/**
 * Every stock change goes through here so the product stock and the movement log never disagree.
 */
class Inventory
{
    public const DEFAULT_OWNER_EMAIL = 'sivatech.ci@gmail.com';

    /**
     * The administrator people are told to contact when a feature is reserved.
     */
    public static function ownerEmail(): string
    {
        return strtolower(trim((string) Setting::get('inventory_owner_email'))) ?: self::DEFAULT_OWNER_EMAIL;
    }

    public static function isOwner(?User $user): bool
    {
        return $user !== null && strtolower((string) $user->email) === self::ownerEmail();
    }

    /**
     * Grouped inventories are reserved: the owner and the accounts he lists, unless he opens them to every staff member.
     */
    public static function canCount(?User $user): bool
    {
        if ($user === null || ! $user->role->canAccessAdmin()) {
            return false;
        }

        if (static::isOwner($user) || Setting::get('inventory_access') === 'all') {
            return true;
        }

        $allowed = preg_split('/[\s,;]+/', strtolower((string) Setting::get('inventory_allowed_emails')), -1, PREG_SPLIT_NO_EMPTY) ?: [];

        return in_array(strtolower((string) $user->email), $allowed, true);
    }

    /**
     * Applies many quantities at once. Keys are "productId" or "productId:variantId".
     * Mode "count" fixes the stock to the counted value, "add" adds the quantity to the current stock.
     *
     * @param  array<string, int>  $lines
     * @return array{changed: int, unchanged: int, errors: list<string>}
     */
    public static function applyBatch(array $lines, string $mode, ?string $reason, ?User $user): array
    {
        $result = ['changed' => 0, 'unchanged' => 0, 'errors' => []];
        $products = Product::query()->with('variants')->whereIn('id', collect(array_keys($lines))->map(fn ($key): int => (int) explode(':', (string) $key)[0])->unique())->get()->keyBy('id');

        foreach ($lines as $key => $quantity) {
            [$productId, $variantId] = array_pad(explode(':', (string) $key, 2), 2, null);
            $product = $products->get((int) $productId);
            $variant = $variantId !== null ? $product?->variants->firstWhere('id', (int) $variantId) : null;

            if (! $product || ($variantId !== null && ! $variant) || ($variant === null && $product->hasVariants())) {
                $result['errors'][] = "Ligne ignorée ({$key}) : produit ou variante introuvable.";

                continue;
            }

            try {
                $movement = $mode === 'add'
                    ? ($quantity === 0 ? null : static::move($product, StockMovementType::Restock, $quantity, $reason ?? 'Ajout groupé', user: $user, variant: $variant))
                    : static::setTo($product, $quantity, $reason ?? 'Inventaire groupé', $user, $variant);
            } catch (DomainException $exception) {
                $result['errors'][] = $exception->getMessage();

                continue;
            }

            $movement ? $result['changed']++ : $result['unchanged']++;
        }

        return $result;
    }

    /**
     * Whether the shop counts its stock (one switch for every product). Off: nothing is deducted and nothing runs out.
     */
    public static function tracking(): bool
    {
        return (bool) Setting::get('stock_management_enabled');
    }

    /**
     * Units available according to a storefront product array; unlimited when stock management is off.
     *
     * @param  array<string, mixed>  $product
     */
    public static function unitsOf(array $product): int
    {
        return static::tracking() ? (int) ($product['stock'] ?? 0) : PHP_INT_MAX;
    }

    /**
     * Applies a signed quantity to a product's stock and records the movement.
     *
     * @throws DomainException when the stock would become negative
     */
    public static function move(
        Product $product,
        StockMovementType $type,
        int $quantity,
        ?string $reason = null,
        ?Order $order = null,
        ?User $user = null,
        ?ProductVariant $variant = null,
    ): StockMovement {
        return DB::transaction(function () use ($product, $type, $quantity, $reason, $order, $user, $variant): StockMovement {
            $locked = Product::query()->lockForUpdate()->findOrFail($product->id);
            $lockedVariant = $variant ? ProductVariant::query()->lockForUpdate()->findOrFail($variant->id) : null;
            $current = $lockedVariant?->stock ?? $locked->stock;
            $newStock = $current + $quantity;

            if ($newStock < 0) {
                $label = $lockedVariant ? "{$locked->name} ({$lockedVariant->name})" : $locked->name;

                throw new DomainException("Stock insuffisant pour « {$label} » ({$current} disponible(s)).");
            }

            if ($lockedVariant) {
                $lockedVariant->update(['stock' => $newStock]);
                $variant->stock = $newStock;
                $locked->update(['stock' => (int) ProductVariant::query()->where('product_id', $locked->id)->sum('stock')]);
                $product->stock = $locked->stock;
            } else {
                $locked->update(['stock' => $newStock]);
                $product->stock = $newStock;
            }

            return StockMovement::query()->create([
                'product_id' => $locked->id,
                'variant_id' => $lockedVariant?->id,
                'order_id' => $order?->id,
                'user_id' => $user?->id,
                'type' => $type,
                'quantity' => $quantity,
                'stock_after' => $newStock,
                'reason' => $reason,
            ]);
        });
    }

    /**
     * Sets the stock to an exact counted value (inventory count).
     */
    public static function setTo(Product $product, int $countedStock, ?string $reason = null, ?User $user = null, ?ProductVariant $variant = null): ?StockMovement
    {
        $difference = $countedStock - ($variant?->stock ?? $product->stock);

        if ($difference === 0) {
            return null;
        }

        return static::move($product, StockMovementType::Adjustment, $difference, $reason ?? 'Inventaire', user: $user, variant: $variant);
    }
}
