<?php

namespace App\Http\Requests;

use App\Models\Product;
use App\Models\Promotion;
use App\PromotionRuleType;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

class PromotionRequest extends FormRequest
{
    public function authorize(): bool
    {
        return Promotion::canBeManagedBy($this->user());
    }

    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'name' => ['required', 'string', 'max:120'],
            'label' => ['nullable', 'string', 'max:60'],
            'is_active' => ['boolean'],
            'combinable_with_coupon' => ['boolean'],
            'priority' => ['nullable', 'integer', 'min:0', 'max:999'],
            'starts_at' => ['nullable', 'date'],
            'ends_at' => ['nullable', 'date', 'after:starts_at'],
            'products' => ['required', 'array', 'min:1', 'max:200'],
            'products.*.product_id' => ['required', 'integer', 'distinct', 'exists:products,id'],
            'products.*.rules' => ['required', 'array', 'min:1', 'max:10'],
            'products.*.rules.*.type' => ['required', Rule::enum(PromotionRuleType::class)],
            'products.*.rules.*.min_qty' => ['required', 'integer', 'min:1', 'max:999'],
            'products.*.rules.*.value' => ['nullable', 'numeric', 'min:1', 'max:999999999'],
            'products.*.rules.*.gift_product_id' => ['nullable', 'integer', 'exists:products,id'],
            'products.*.rules.*.gift_variant_id' => ['nullable', 'integer', 'exists:product_variants,id'],
            'products.*.rules.*.gift_qty' => ['nullable', 'integer', 'min:1', 'max:99'],
            'products.*.rules.*.max_times' => ['nullable', 'integer', 'min:1', 'max:99'],
        ];
    }

    /**
     * @return list<callable(Validator): void>
     */
    public function after(): array
    {
        return [function (Validator $validator): void {
            if ($validator->errors()->isNotEmpty()) {
                return;
            }

            $rows = (array) $this->input('products');
            $ids = collect($rows)->pluck('product_id')->merge(collect($rows)->pluck('rules')->flatten(1)->pluck('gift_product_id'))->filter();
            $products = Product::query()->with('variants')->whereIn('id', $ids)->get()->keyBy('id');

            foreach ($rows as $index => $row) {
                $product = $products[(int) $row['product_id']];

                foreach ($row['rules'] as $number => $rule) {
                    $type = PromotionRuleType::from($rule['type']);
                    $key = "products.{$index}.rules.{$number}";
                    $name = "« {$product->name} »";

                    if (in_array($type, [PromotionRuleType::Lot, PromotionRuleType::Percent], true) && ! is_numeric($rule['value'] ?? null)) {
                        $validator->errors()->add("{$key}.value", "{$name} : indiquez le prix du lot ou le pourcentage.");

                        continue;
                    }

                    if ($type === PromotionRuleType::Percent && (float) $rule['value'] > 90) {
                        $validator->errors()->add("{$key}.value", "{$name} : la remise ne peut pas dépasser 90 %.");
                    }

                    if ($type === PromotionRuleType::Lot) {
                        if ((int) $rule['min_qty'] < 2) {
                            $validator->errors()->add("{$key}.min_qty", "{$name} : un prix de lot commence à 2 unités.");
                        }

                        $regular = (float) $product->price * (int) $rule['min_qty'];

                        if ((float) $rule['value'] >= $regular) {
                            $validator->errors()->add("{$key}.value", "{$name} : le prix du lot doit être inférieur à {$regular} (prix normal de {$rule['min_qty']} unités).");
                        }
                    }

                    if ($type === PromotionRuleType::Gift) {
                        $gift = $products[(int) ($rule['gift_product_id'] ?? 0)] ?? null;

                        if (! $gift || ! $gift->is_active) {
                            $validator->errors()->add("{$key}.gift_product_id", "{$name} : choisissez un produit offert en vente.");
                        } elseif ($gift->variants->where('is_active', true)->isNotEmpty() && ! $gift->variants->where('is_active', true)->contains('id', (int) ($rule['gift_variant_id'] ?? 0))) {
                            $validator->errors()->add("{$key}.gift_variant_id", "{$name} : choisissez l’option du produit offert « {$gift->name} ».");
                        }
                    }
                }
            }
        }];
    }

    /**
     * @return array<string, string>
     */
    public function attributes(): array
    {
        return ['name' => 'nom', 'label' => 'pastille', 'starts_at' => 'début', 'ends_at' => 'fin', 'products' => 'produits', 'priority' => 'priorité'];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'ends_at.after' => 'La fin doit être postérieure au début.',
            'products.required' => 'Ajoutez au moins un produit.',
            'products.*.product_id.required' => 'Choisissez un produit dans la liste.',
            'products.*.product_id.distinct' => 'Un produit est ajouté deux fois : regroupez ses avantages.',
            'products.*.rules.required' => 'Ajoutez au moins un avantage à chaque produit.',
        ];
    }
}
