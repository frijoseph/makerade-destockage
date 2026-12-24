<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\PromotionRequest;
use App\Models\Product;
use App\Models\Promotion;
use App\PromotionRuleType;
use App\Support\Catalog;
use App\Support\Money;
use App\Support\ProductPromotions;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;

class PromotionController extends Controller
{
    public function index(Request $request): View
    {
        $promotions = Promotion::query()->with(['rules.product', 'rules.giftProduct', 'rules.giftVariant'])->orderByDesc('is_active')->latest()->get();

        return view('admin.promotions.index', [
            'promotions' => $promotions,
            'canManage' => Promotion::canBeManagedBy($request->user()),
            'describe' => ProductPromotions::describe(...),
        ]);
    }

    public function create(Request $request): View
    {
        abort_unless(Promotion::canBeManagedBy($request->user()), 403, 'Réservé aux administrateurs.');

        return $this->form(new Promotion(['is_active' => true, 'priority' => 0]));
    }

    public function store(PromotionRequest $request): RedirectResponse
    {
        $promotion = $this->save(new Promotion(['created_by' => $request->user()->id]), $request);

        return redirect()->route('admin.promotions.index')->with('status', "Promotion « {$promotion->name} » créée.");
    }

    public function edit(Request $request, Promotion $promotion): View
    {
        abort_unless(Promotion::canBeManagedBy($request->user()), 403, 'Réservé aux administrateurs.');

        return $this->form($promotion);
    }

    public function update(PromotionRequest $request, Promotion $promotion): RedirectResponse
    {
        $this->save($promotion, $request);

        return redirect()->route('admin.promotions.index')->with('status', "Promotion « {$promotion->name} » mise à jour.");
    }

    public function toggle(Request $request, Promotion $promotion): RedirectResponse
    {
        abort_unless(Promotion::canBeManagedBy($request->user()), 403);
        $promotion->update(['is_active' => ! $promotion->is_active, 'updated_by' => $request->user()->id]);

        return back()->with('status', $promotion->is_active ? "Promotion « {$promotion->name} » activée." : "Promotion « {$promotion->name} » désactivée.");
    }

    /**
     * Copy, switched off, to prepare a new promotion from an existing one.
     */
    public function duplicate(Request $request, Promotion $promotion): RedirectResponse
    {
        abort_unless(Promotion::canBeManagedBy($request->user()), 403);

        $copy = DB::transaction(function () use ($promotion, $request): Promotion {
            $copy = $promotion->replicate();
            $copy->fill(['name' => mb_substr($promotion->name.' (copie)', 0, 120), 'is_active' => false, 'created_by' => $request->user()->id, 'updated_by' => null])->save();

            foreach ($promotion->rules as $rule) {
                $copy->rules()->save($rule->replicate(['promotion_id']));
            }

            return $copy;
        });

        return redirect()->route('admin.promotions.edit', $copy)->with('status', 'Copie créée, désactivée : ajustez-la puis activez-la.');
    }

    public function destroy(Request $request, Promotion $promotion): RedirectResponse
    {
        abort_unless(Promotion::canBeManagedBy($request->user()), 403);
        $promotion->delete();

        return redirect()->route('admin.promotions.index')->with('status', "Promotion « {$promotion->name} » supprimée.");
    }

    private function save(Promotion $promotion, PromotionRequest $request): Promotion
    {
        $data = $request->validated();

        DB::transaction(function () use ($promotion, $data, $request): void {
            $promotion->fill([
                'name' => $data['name'],
                'label' => $data['label'] ?? null,
                'is_active' => $request->boolean('is_active'),
                'combinable_with_coupon' => $request->boolean('combinable_with_coupon'),
                'priority' => (int) ($data['priority'] ?? 0),
                'starts_at' => $data['starts_at'] ?? null,
                'ends_at' => $data['ends_at'] ?? null,
                'updated_by' => $request->user()->id,
            ])->save();

            $promotion->rules()->delete();
            $position = 0;

            foreach ($data['products'] as $row) {
                foreach ($row['rules'] as $rule) {
                    $type = PromotionRuleType::from($rule['type']);
                    $gift = $type === PromotionRuleType::Gift;
                    $promotion->rules()->create([
                        'product_id' => $row['product_id'],
                        'type' => $type,
                        'min_qty' => $rule['min_qty'],
                        'value' => in_array($type, [PromotionRuleType::Lot, PromotionRuleType::Percent], true) ? $rule['value'] : null,
                        'gift_product_id' => $gift ? $rule['gift_product_id'] : null,
                        'gift_variant_id' => $gift ? ($rule['gift_variant_id'] ?? null) : null,
                        'gift_qty' => $gift ? ($rule['gift_qty'] ?? 1) : 1,
                        'max_times' => $gift ? ($rule['max_times'] ?? null) : null,
                        'position' => $position++,
                    ]);
                }
            }
        });

        Catalog::flush();

        return $promotion;
    }

    private function form(Promotion $promotion): View
    {
        $products = Product::query()->active()->with('variants')->orderBy('name')->get()->map(fn (Product $product): array => [
            'id' => $product->id,
            'label' => trim($product->name.' — '.$product->variant, ' —').($product->sku ? " ({$product->sku})" : ''),
            'price' => (float) $product->price,
            'variants' => $product->variants->where('is_active', true)->map(fn ($variant): array => ['id' => $variant->id, 'name' => $variant->name])->values()->all(),
        ])->all();

        $rows = old('products');

        if ($rows === null) {
            $rows = $promotion->rules->groupBy('product_id')->map(fn ($rules, $productId): array => [
                'product_id' => (int) $productId,
                'rules' => $rules->map(fn ($rule): array => [
                    'type' => $rule->type->value, 'min_qty' => $rule->min_qty, 'value' => $rule->value, 'gift_product_id' => $rule->gift_product_id,
                    'gift_variant_id' => $rule->gift_variant_id, 'gift_qty' => $rule->gift_qty, 'max_times' => $rule->max_times,
                ])->values()->all(),
            ])->values()->all();
        }

        return view('admin.promotions.form', [
            'promotion' => $promotion,
            'data' => [
                'products' => $products,
                'rows' => array_values($rows),
                'types' => collect(PromotionRuleType::cases())->mapWithKeys(fn (PromotionRuleType $type): array => [$type->value => $type->label()])->all(),
                'money' => Money::config(),
            ],
        ]);
    }
}
