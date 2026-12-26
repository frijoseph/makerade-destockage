<?php

namespace App\Http\Controllers;

use App\Models\Page;
use App\Models\Product;
use App\Models\Setting;
use App\PageType;
use App\Support\Catalog;
use App\Support\Seo;
use App\Support\ShopSettings;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Str;
use Illuminate\View\View;

class ShopController extends Controller
{
    public function home(): View
    {
        return view('pages.home', [
            'categories' => Catalog::categories(),
            'featured' => array_slice(Catalog::products(), 0, (int) Setting::get('featured_count')),
            'flash' => array_slice(collect(Catalog::deals())->sortByDesc('off')->values()->all(), 0, (int) Setting::get('flash_count')),
            'brands' => Setting::get('brands_enabled') ? Catalog::featuredBrands() : [],
            'categoryRows' => $this->categoryRows(),
        ]);
    }

    /**
     * Best-selling products per category for the home page rows.
     *
     * @return array<int, array{category: array<string, mixed>, products: array<int, array<string, mixed>>}>
     */
    private function categoryRows(): array
    {
        if (! Setting::get('rows_enabled') || (int) Setting::get('rows_categories') < 1) {
            return [];
        }

        $products = collect(Catalog::products());
        $limit = (int) Setting::get('rows_products');

        return collect(Catalog::categories())
            ->map(fn ($category) => [
                'category' => $category,
                'products' => $products->where('category', $category['slug'])->sortByDesc(fn ($p) => (int) ($p['sold'] ?? 0))->take($limit)->values()->all(),
            ])
            ->filter(fn ($row) => count($row['products']) >= 2)
            ->sortByDesc(fn ($row) => count($row['products']))
            ->take((int) Setting::get('rows_categories'))
            ->values()
            ->all();
    }

    /**
     * @param  array<int, array<string, mixed>>  $products
     */
    private function listing(string $title, string $sub, array $products, string $active): View
    {
        $cat = request('cat');
        if ($cat && $cat !== 'all') {
            $products = array_values(array_filter($products, fn ($p) => $p['category'] === $cat));
        }
        if ($q = trim((string) request('q'))) {
            $words = collect(Product::searchWords($q))->map(fn (string $word) => Str::lower(Str::ascii($word)));
            $products = array_values(array_filter($products, function (array $p) use ($words) {
                $text = Str::lower(Str::ascii($p['name'].' '.$p['brand'].' '.$p['variant']));

                return $words->every(fn (string $word) => str_contains($text, $word));
            }));
        }

        $sort = in_array(request('sort'), ['low', 'high', 'off'], true) ? request('sort') : 'default';
        $products = match ($sort) {
            'low' => collect($products)->sortBy('price')->values()->all(),
            'high' => collect($products)->sortByDesc('price')->values()->all(),
            'off' => collect($products)->sortByDesc('off')->values()->all(),
            default => $products,
        };

        $perPage = (int) request('per');
        $perPage = in_array($perPage, [12, 24, 48, 96], true) ? $perPage : max(4, (int) Setting::get('shop_per_page'));
        $total = count($products);
        $paginator = (new LengthAwarePaginator(array_slice($products, (max(1, (int) request('page', 1)) - 1) * $perPage, $perPage), $total, $perPage, null, ['path' => request()->url()]))
            ->appends(request()->query())->onEachSide(1);

        if ($paginator->currentPage() > $paginator->lastPage() && $total > 0) {
            abort(redirect($paginator->url($paginator->lastPage())));
        }

        app(Seo::class)->description($sub);

        if ($cat && $cat !== 'all' && ($category = collect(Catalog::categories())->firstWhere('slug', $cat))) {
            app(Seo::class)->category($category['slug'], $category['name']);

            if ($active === 'shop') {
                $title = $category['name'];
            }
        }

        return view('pages.listing', [
            'title' => $title, 'sub' => $sub, 'products' => $paginator->items(), 'total' => $total, 'paginator' => $paginator, 'sort' => $sort, 'perPage' => $perPage, 'active' => $active,
            'categories' => Catalog::categories(), 'cat' => $cat,
        ]);
    }

    public function shop(): View
    {
        return $this->listing('Tous les produits', 'Tout pour votre maison, au même endroit.', Catalog::products(), 'shop');
    }

    public function deals(): View
    {
        return $this->listing('Bons plans', 'Nos produits remisés, du plus fort au plus faible rabais.', collect(Catalog::deals())->sortByDesc('off')->values()->all(), 'deals');
    }

    public function promotions(): View
    {
        return $this->listing('Promotions', 'Prix de lot, produits offerts et remises en cours.', array_values(array_filter(Catalog::products(), fn ($p) => ! empty($p['promo']))), 'promotions');
    }

    public function arrivals(): View
    {
        return $this->listing('Nouveautés', 'Les derniers arrivages en rayon.',
            array_values(array_filter(Catalog::products(), fn ($p) => $p['is_new'])), 'arrivals');
    }

    public function brands(): View
    {
        abort_unless(Setting::get('page_brands_enabled'), 404);

        return view('pages.brands', ['brands' => Catalog::brands(), 'products' => Catalog::products()]);
    }

    public function product(string $slug): View
    {
        $product = Catalog::product($slug) ?? abort(404);
        $related = array_slice(array_values(array_filter(Catalog::products(),
            fn ($p) => $p['slug'] !== $slug && $p['category'] === $product['category'])), 0, 4);

        $categoryName = collect(Catalog::categories())->firstWhere('slug', $product['category'])['name'] ?? null;
        app(Seo::class)->product($product, $categoryName);

        return view('pages.product', compact('product', 'related'));
    }

    public function blogs(): View
    {
        abort_unless(Setting::get('page_blogs_enabled'), 404);

        return view('pages.blogs', [
            'posts' => Page::query()->ofType(PageType::Article)->published()->latest('published_at')->paginate(max(3, (int) Setting::get('blog_per_page')))->onEachSide(1),
        ]);
    }

    public function article(string $slug): View
    {
        $post = Page::query()->ofType(PageType::Article)->published()->where('slug', $slug)->firstOrFail();

        app(Seo::class)->article($post);

        return view('pages.article', [
            'post' => $post,
            'others' => Page::query()->ofType(PageType::Article)->published()->whereKeyNot($post->id)->latest('published_at')->limit(3)->get(),
        ]);
    }

    public function sites(): View
    {
        abort_if((new ShopSettings)->sites() === [], 404);

        return view('pages.sites');
    }

    public function contact(): View
    {
        abort_unless(Setting::get('page_contact_enabled'), 404);

        return view('pages.contact');
    }

    public function cart(): View
    {
        return view('pages.cart', ['catalog' => Catalog::products()]);
    }

    public function wishlist(): View
    {
        return view('pages.wishlist', ['catalog' => Catalog::products()]);
    }

    public function track(): View
    {
        abort_unless(Setting::get('page_track_enabled'), 404);

        return view('pages.track');
    }

    public function info(string $slug): View
    {
        $page = Page::query()->ofType(PageType::Page)->published()->where('slug', $slug)->firstOrFail();

        app(Seo::class)->title($page->title ? Setting::interpolate($page->title) : null)->description($page->excerpt ?: strip_tags((string) $page->body));

        return view('pages.info', compact('page'));
    }
}
