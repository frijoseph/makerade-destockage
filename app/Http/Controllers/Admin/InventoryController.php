<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Category;
use App\Models\Product;
use App\Support\Inventory;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Collection;
use Illuminate\View\View;

/**
 * Grouped inventories: count a whole category or every product, enter a list product by product,
 * or give a fictitious quantity to some or all products. Reserved to the owner and the accounts he allows.
 */
class InventoryController extends Controller
{
    public function index(Request $request): View|Response
    {
        if (! Inventory::canCount($request->user())) {
            return response()->view('admin.stock.inventory-denied', ['owner' => Inventory::ownerEmail()], 403);
        }

        $products = $this->filteredProducts($request);

        return view('admin.stock.inventory', [
            'rows' => $this->rows($products),
            'categories' => Category::query()->orderBy('name')->get(['id', 'name']),
            'filters' => $request->only(['category', 'q', 'inactive']),
            'choices' => $this->rows(Product::query()->with('variants')->orderBy('name')->get()),
        ]);
    }

    public function store(Request $request): RedirectResponse|Response
    {
        if (! Inventory::canCount($request->user())) {
            return response()->view('admin.stock.inventory-denied', ['owner' => Inventory::ownerEmail()], 403);
        }

        $data = $request->validate([
            'action' => ['required', 'in:count,list,fictive'],
            'mode' => ['nullable', 'in:count,add'],
            'counts' => ['nullable', 'array'],
            'counts.*' => ['nullable', 'integer', 'min:0', 'max:1000000'],
            'list' => ['nullable', 'array'],
            'list.*' => ['nullable', 'integer', 'min:0', 'max:1000000'],
            'pick' => ['nullable', 'array'],
            'pick.*' => ['regex:/^\d+(:\d+)?$/'],
            'fictive_quantity' => ['nullable', 'integer', 'min:0', 'max:1000000'],
            'fictive_mode' => ['nullable', 'in:count,add'],
            'fictive_scope' => ['nullable', 'in:picked,all'],
            'reason' => ['nullable', 'string', 'max:255'],
        ], [], ['fictive_quantity' => 'quantité fictive', 'counts.*' => 'quantité', 'list.*' => 'quantité']);

        if ($data['action'] === 'fictive') {
            if (! isset($data['fictive_quantity'])) {
                return back()->withInput()->withErrors(['fictive_quantity' => 'Indiquez la quantité fictive à appliquer.']);
            }

            $keys = ($data['fictive_scope'] ?? 'picked') === 'all'
                ? array_keys($this->rows($this->filteredProducts($request)))
                : array_values((array) ($data['pick'] ?? []));

            if ($keys === []) {
                return back()->withInput()->withErrors(['fictive_quantity' => 'Cochez au moins un produit, ou choisissez « Tous les produits affichés ».']);
            }

            $lines = array_fill_keys($keys, (int) $data['fictive_quantity']);
            $result = Inventory::applyBatch($lines, $data['fictive_mode'] ?? 'add', 'Quantité fictive', $request->user());
        } else {
            $source = $data['action'] === 'list' ? ($data['list'] ?? []) : ($data['counts'] ?? []);
            $lines = array_map('intval', array_filter((array) $source, fn ($value): bool => $value !== null && $value !== ''));

            if ($lines === []) {
                return back()->withInput()->withErrors(['counts' => 'Renseignez au moins une quantité.']);
            }

            $result = Inventory::applyBatch($lines, $data['mode'] ?? 'count', $data['reason'] ?? null, $request->user());
        }

        $message = "{$result['changed']} produit(s) mis à jour, {$result['unchanged']} inchangé(s).";

        return back()->with('status', $message)->withErrors($result['errors'] === [] ? [] : ['inventory' => implode(' ', array_slice($result['errors'], 0, 5))]);
    }

    /**
     * @return Collection<int, Product>
     */
    private function filteredProducts(Request $request): Collection
    {
        return Product::query()->with(['variants', 'category'])
            ->when($request->query('category', $request->input('category')), fn ($query, $category) => $query->where('category_id', $category))
            ->when($request->query('q', $request->input('q')), fn ($query, $term) => $query->where(fn ($inner) => $inner->where('name', 'like', "%{$term}%")->orWhere('sku', 'like', "%{$term}%")))
            ->unless($request->query('inactive', $request->input('inactive')), fn ($query) => $query->where('is_active', true))
            ->orderBy('name')
            ->get();
    }

    /**
     * One row per product, or per variant when a product has options. Keyed "productId" or "productId:variantId".
     *
     * @param  Collection<int, Product>  $products
     * @return array<string, array{key: string, name: string, option: string, sku: string, stock: int, category: string, active: bool}>
     */
    private function rows(Collection $products): array
    {
        $rows = [];

        foreach ($products as $product) {
            if ($product->variants->isNotEmpty()) {
                foreach ($product->variants as $variant) {
                    $key = $product->id.':'.$variant->id;
                    $rows[$key] = ['key' => $key, 'name' => $product->name, 'option' => $variant->name, 'sku' => (string) ($variant->sku ?: $product->sku), 'stock' => (int) $variant->stock, 'category' => (string) $product->category?->name, 'active' => (bool) $product->is_active];
                }

                continue;
            }

            $rows[(string) $product->id] = ['key' => (string) $product->id, 'name' => $product->name, 'option' => (string) $product->variant, 'sku' => (string) $product->sku, 'stock' => (int) $product->stock, 'category' => (string) $product->category?->name, 'active' => (bool) $product->is_active];
        }

        return $rows;
    }
}
