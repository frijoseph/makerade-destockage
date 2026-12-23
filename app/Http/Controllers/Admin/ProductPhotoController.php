<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Brand;
use App\Models\Category;
use App\Models\Product;
use App\Models\ProductPhotoEdit;
use App\Support\Media\ProductPhotoStudio;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;
use RuntimeException;
use Symfony\Component\HttpFoundation\BinaryFileResponse;
use ZipArchive;

/**
 * Background of the product photos: list with filters, processing one by one or in batches, review (before / after)
 * and validation. Nothing goes online until a proposal has been approved.
 */
class ProductPhotoController extends Controller
{
    private const PER_PAGE = 24;

    private const MAX_BULK = 500;

    private const MAX_EXPORT = 200;

    public function index(Request $request): View
    {
        $products = $this->filtered($request)->paginate(self::PER_PAGE)->withQueryString();

        return view('admin.photos.index', [
            'products' => $products,
            'categories' => Category::query()->orderBy('position')->get(),
            'brands' => Brand::query()->orderBy('name')->get(),
            'counts' => $this->counts(),
            'options' => ProductPhotoStudio::defaultOptions(),
            'total' => $products->total(),
        ]);
    }

    /**
     * Ids of every product matching the filters (the "select everything that is filtered" button, across pages).
     */
    public function ids(Request $request): JsonResponse
    {
        $ids = $this->filtered($request)->limit(self::MAX_BULK)->pluck('products.id');

        return response()->json(['ids' => $ids->values(), 'capped' => $ids->count() >= self::MAX_BULK]);
    }

    /**
     * Zip of the photos to hand to the local cut-out tool (one file per product, named after its id).
     */
    public function export(Request $request): BinaryFileResponse|RedirectResponse
    {
        $ids = collect((array) $request->query('ids'))->map(fn (mixed $id): int => (int) $id)->filter()->unique()->take(self::MAX_EXPORT)->values();

        if ($ids->isEmpty()) {
            return back()->withErrors(['photo' => 'Cochez au moins un produit à exporter.']);
        }

        $path = tempnam(sys_get_temp_dir(), 'photos');
        $zip = new ZipArchive;

        if ($zip->open($path, ZipArchive::OVERWRITE) !== true) {
            return back()->withErrors(['photo' => 'Impossible de créer l’archive.']);
        }

        $added = 0;

        foreach (Product::query()->with('photoEdit')->whereIn('id', $ids)->get() as $product) {
            if ($file = ProductPhotoStudio::exportable($product)) {
                $zip->addFromString($file['name'], $file['contents']);
                $added++;
            }
        }

        $zip->close();

        if ($added === 0) {
            @unlink($path);

            return back()->withErrors(['photo' => 'Aucune des photos choisies n’est exportable.']);
        }

        return response()->download($path, 'photos-a-detourer-'.now()->format('Ymd-His').'.zip')->deleteFileAfterSend(true);
    }

    /**
     * Applies a mask made by the local cut-out tool to one product (intact mode): creates a proposal to validate.
     */
    public function mask(Request $request, Product $product): JsonResponse|RedirectResponse
    {
        $input = $request->validate([
            'mask' => ['required', 'file', 'mimes:png', 'max:30720'],
            'background' => ['nullable', 'regex:/^#?[0-9a-fA-F]{3}([0-9a-fA-F]{3})?$/'],
            'margin' => ['nullable', 'integer', 'between:0,30'],
            'edge' => ['nullable', 'integer', 'between:-3,3'],
        ], ['mask.required' => 'Choisissez le masque PNG.', 'mask.mimes' => 'Le masque doit être un fichier PNG.']);

        try {
            $edit = ProductPhotoStudio::process($product, collect($input)->except('mask')->all(), (string) file_get_contents($request->file('mask')->getRealPath()));
        } catch (RuntimeException $exception) {
            return $this->failure($request, $exception->getMessage());
        }

        return $this->success($request, $product, $edit, 'Masque appliqué : comparez avant / après puis validez.');
    }

    public function show(Request $request, Product $product): View
    {
        $product->load(['category', 'brand', 'photoEdit']);
        $edit = $product->photoEdit;
        $queue = ProductPhotoEdit::query()->where('status', ProductPhotoEdit::PENDING)->orderBy('id');

        return view('admin.photos.show', [
            'product' => $product,
            'edit' => $edit,
            'options' => $edit?->settings ? ProductPhotoStudio::options($edit->settings) : ProductPhotoStudio::defaultOptions(),
            'hasPhoto' => ProductPhotoStudio::hasPhoto($product),
            'beforeUrl' => $edit ? $edit->source_url : $product->image_url,
            'next' => (clone $queue)->where('product_id', '!=', $product->id)->where('id', '>', $edit?->id ?? 0)->value('product_id')
                ?? (clone $queue)->where('product_id', '!=', $product->id)->value('product_id'),
            'pendingCount' => (clone $queue)->count(),
        ]);
    }

    /**
     * Processes (or reprocesses) one product. Answers JSON for the batch screen, redirects from the review screen.
     */
    public function process(Request $request, Product $product): JsonResponse|RedirectResponse
    {
        $input = $request->validate([
            'mode' => ['nullable', 'in:auto,cut,crop'],
            'tolerance' => ['nullable', 'integer', 'between:1,100'],
            'feather' => ['nullable', 'integer', 'between:0,3'],
            'edge' => ['nullable', 'integer', 'between:-3,3'],
            'margin' => ['nullable', 'integer', 'between:0,30'],
            'background' => ['nullable', 'regex:/^#?[0-9a-fA-F]{3}([0-9a-fA-F]{3})?$/'],
            'ignore_shadows' => ['nullable', 'boolean'],
            'intact' => ['nullable', 'boolean'],
            'force' => ['nullable', 'boolean'],
            'bg_points' => ['nullable'],
            'keep_points' => ['nullable'],
        ]);

        try {
            $edit = ProductPhotoStudio::process($product, $input);
        } catch (RuntimeException $exception) {
            return $this->failure($request, $exception->getMessage());
        }

        if ($edit->status === ProductPhotoEdit::SKIPPED) {
            return $this->success($request, $product, $edit, 'Photo non traitable automatiquement sans risque pour le produit : elle reste intacte, rien n’a été modifié.');
        }

        $message = $edit->cropped_only
            ? 'Fond déjà neutre : photo recadrée et centrée, sans détourage. À valider.'
            : 'Proposition prête : comparez avant / après puis validez.';

        return $this->success($request, $product, $edit, $message);
    }

    public function approve(Request $request, Product $product): JsonResponse|RedirectResponse
    {
        return $this->review($request, $product, fn (ProductPhotoEdit $edit) => ProductPhotoStudio::approve($edit), 'Photo validée : le nouveau fond est en ligne.');
    }

    public function reject(Request $request, Product $product): JsonResponse|RedirectResponse
    {
        return $this->review($request, $product, fn (ProductPhotoEdit $edit) => ProductPhotoStudio::reject($edit), 'Proposition refusée : la photo en ligne n’a pas changé.');
    }

    public function revert(Request $request, Product $product): JsonResponse|RedirectResponse
    {
        return $this->review($request, $product, fn (ProductPhotoEdit $edit) => ProductPhotoStudio::revert($edit), 'Photo d’origine rétablie.');
    }

    /**
     * Approve, reject or revert several products at once.
     */
    public function bulk(Request $request): JsonResponse|RedirectResponse
    {
        $data = $request->validate([
            'action' => ['required', 'in:approve,reject,revert'],
            'ids' => ['required', 'array', 'min:1', 'max:'.self::MAX_BULK],
            'ids.*' => ['integer'],
        ], ['ids.required' => 'Cochez au moins un produit.']);

        $done = 0;
        $skipped = 0;

        foreach (ProductPhotoEdit::query()->with('product')->whereIn('product_id', $data['ids'])->get() as $edit) {
            try {
                match ($data['action']) {
                    'approve' => $edit->risky ? throw new RuntimeException('Détourage peu fiable.') : ProductPhotoStudio::approve($edit),
                    'reject' => $edit->status === ProductPhotoEdit::PENDING ? ProductPhotoStudio::reject($edit) : throw new RuntimeException('Pas de proposition.'),
                    'revert' => ProductPhotoStudio::revert($edit),
                };
                $done++;
            } catch (RuntimeException) {
                $skipped++;
            }
        }

        $skipped += max(0, count($data['ids']) - $done - $skipped);
        $verb = ['approve' => 'validée(s)', 'reject' => 'refusée(s)', 'revert' => 'rétablie(s) à l’original'][$data['action']];
        $message = "{$done} photo(s) {$verb}".($skipped ? ", {$skipped} ignorée(s)".($data['action'] === 'approve' ? ' (rien à valider, ou détourage peu fiable : à valider une par une)' : ' (rien à traiter)') : '').'.';

        return $request->expectsJson() ? response()->json(['message' => $message, 'done' => $done, 'skipped' => $skipped]) : back()->with('status', $message);
    }

    /**
     * @param  callable(ProductPhotoEdit): mixed  $action
     */
    private function review(Request $request, Product $product, callable $action, string $message): JsonResponse|RedirectResponse
    {
        $edit = $product->photoEdit;

        if (! $edit) {
            return $this->failure($request, 'Ce produit n’a pas encore été traité.');
        }

        try {
            $action($edit);
        } catch (RuntimeException $exception) {
            return $this->failure($request, $exception->getMessage());
        }

        return $this->success($request, $product, $edit->refresh(), $message);
    }

    private function success(Request $request, Product $product, ProductPhotoEdit $edit, string $message): JsonResponse|RedirectResponse
    {
        if ($request->expectsJson()) {
            return response()->json([
                'message' => $message,
                'status' => $edit->status,
                'label' => $edit->statusLabel(),
                'warnings' => $edit->warnings ?? [],
                'before' => $edit->source_url,
                'after' => $edit->preview_url ?? $edit->applied_url,
            ]);
        }

        return $request->input('next') && $request->input('go') === 'next'
            ? redirect()->route('admin.photos.show', (int) $request->input('next'))->with('status', $message)
            : redirect()->route('admin.photos.show', $product)->with('status', $message);
    }

    private function failure(Request $request, string $message): JsonResponse|RedirectResponse
    {
        return $request->expectsJson()
            ? response()->json(['message' => $message], 422)
            : back()->withErrors(['photo' => $message]);
    }

    /**
     * @return Builder<Product>
     */
    private function filtered(Request $request): Builder
    {
        $edits = ProductPhotoEdit::query()->select('processed_at')->whereColumn('product_id', 'products.id');

        return Product::query()
            ->with(['category', 'brand', 'photoEdit'])
            ->when($request->query('q'), fn (Builder $query, string $search) => $query->where(fn (Builder $query) => $query
                ->where('name', 'like', "%{$search}%")
                ->orWhere('sku', 'like', "%{$search}%")
                ->orWhere('variant', 'like', "%{$search}%")))
            ->when($request->query('category'), fn (Builder $query, $category) => $query->where('category_id', $category))
            ->when($request->query('brand'), fn (Builder $query, $brand) => $brand === 'none' ? $query->whereNull('brand_id') : $query->where('brand_id', $brand))
            ->when($request->query('state'), fn (Builder $query, string $state) => match ($state) {
                'none' => $query->whereDoesntHave('photoEdit'),
                'any' => $query->whereHas('photoEdit'),
                'risky' => $query->whereHas('photoEdit', fn (Builder $edit) => $edit->where('status', ProductPhotoEdit::PENDING)->where('risky', true)),
                'busy' => $query->whereHas('photoEdit', fn (Builder $edit) => $edit->where('busy_background', true)),
                'warnings' => $query->whereHas('photoEdit', fn (Builder $edit) => $edit->where('status', ProductPhotoEdit::PENDING)->whereNotNull('warnings')),
                ProductPhotoEdit::PENDING, ProductPhotoEdit::APPROVED, ProductPhotoEdit::REJECTED, ProductPhotoEdit::REVERTED, ProductPhotoEdit::SKIPPED => $query->whereHas('photoEdit', fn (Builder $edit) => $edit->where('status', $state)),
                default => $query,
            })
            ->when($request->query('photo') === 'without', fn (Builder $query) => $query->whereNull('image'))
            ->when($request->query('photo') === 'with', fn (Builder $query) => $query->whereNotNull('image'))
            ->when($request->query('status') === 'active', fn (Builder $query) => $query->where('is_active', true))
            ->when($request->query('status') === 'inactive', fn (Builder $query) => $query->where('is_active', false))
            ->when(true, fn (Builder $query) => match ($request->query('sort')) {
                'recent' => $query->latest('products.id'),
                'processed' => $query->orderByDesc($edits)->orderBy('name'),
                'category' => $query->orderBy('category_id')->orderBy('name'),
                default => $query->orderBy('name'),
            });
    }

    /**
     * @return array{none: int, pending: int, approved: int, rejected: int, reverted: int, warnings: int}
     */
    private function counts(): array
    {
        $byStatus = ProductPhotoEdit::query()->selectRaw('status, count(*) as total')->groupBy('status')->pluck('total', 'status');

        return [
            'none' => Product::query()->whereDoesntHave('photoEdit')->count(),
            'pending' => (int) ($byStatus[ProductPhotoEdit::PENDING] ?? 0),
            'approved' => (int) ($byStatus[ProductPhotoEdit::APPROVED] ?? 0),
            'rejected' => (int) ($byStatus[ProductPhotoEdit::REJECTED] ?? 0),
            'reverted' => (int) ($byStatus[ProductPhotoEdit::REVERTED] ?? 0),
            'warnings' => ProductPhotoEdit::query()->where('status', ProductPhotoEdit::PENDING)->whereNotNull('warnings')->count(),
        ];
    }
}
