<?php

namespace App\Support;

use App\Models\Page;
use App\Models\Setting;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Str;

/**
 * Search-engine data of the current page: title, description, canonical URL, robots rule, social cards
 * and JSON-LD structured data. Controllers describe the page, the layout prints it (partials/seo.blade.php).
 */
class Seo
{
    /** Routes that must never be indexed: private, transactional or technical pages. */
    private const NOINDEX_ROUTES = ['cart', 'wishlist', 'account', 'track', 'checkout.show', 'checkout.receipt', 'pwa.offline', 'password.*', 'login*', 'register*'];

    /** Query parameters that give a page its own identity (everything else is ignored in the canonical URL). */
    private const CANONICAL_QUERY = ['cat'];

    public ?string $title = null;

    public ?string $description = null;

    public ?string $image = null;

    public string $type = 'website';

    public bool $noindex = false;

    /** @var list<array<string, mixed>> */
    private array $graph = [];

    public function title(?string $title): static
    {
        $this->title = $title;

        return $this;
    }

    public function description(?string $text): static
    {
        $this->description = $text ? self::excerpt($text, 160) : null;

        return $this;
    }

    public function image(?string $url): static
    {
        $this->image = $url ? self::absolute($url) : null;

        return $this;
    }

    public function noindex(bool $noindex = true): static
    {
        $this->noindex = $noindex;

        return $this;
    }

    public function add(array $node): static
    {
        $this->graph[] = $node;

        return $this;
    }

    /**
     * Full <title>: page title and shop name, or the dedicated home title.
     */
    public function documentTitle(string $sectionTitle = ''): string
    {
        $shop = (string) Setting::get('shop_name');
        $page = trim($this->title ?? $sectionTitle);

        if ($page === '') {
            return Setting::interpolate((string) Setting::get('seo_home_title')) ?: $shop;
        }

        return Str::contains($page, $shop) ? $page : $page.' — '.$shop;
    }

    public function metaDescription(): string
    {
        return $this->description ?: self::excerpt(Setting::interpolate((string) Setting::get('meta_description')), 160);
    }

    public function metaImage(): string
    {
        $configured = Setting::imageUrl((string) Setting::get('seo_default_image')) ?: Setting::imageUrl((string) Setting::get('logo'));

        return self::absolute($this->image ?: (string) $configured);
    }

    public function canonical(): string
    {
        $request = request();
        $query = array_filter($request->only(self::CANONICAL_QUERY), fn ($value): bool => filled($value) && $value !== 'all');
        $url = url($request->path() === '/' ? '/' : $request->path());

        return $query === [] ? $url : $url.'?'.http_build_query($query);
    }

    public function robots(): string
    {
        if (! Setting::get('seo_indexing') || $this->noindex || $this->isPrivateRoute() || request()->filled('q')) {
            return 'noindex, nofollow';
        }

        return 'index, follow, max-image-preview:large, max-snippet:-1, max-video-preview:-1';
    }

    public function indexable(): bool
    {
        return str_starts_with($this->robots(), 'index');
    }

    /**
     * @return list<array<string, mixed>>
     */
    public function graph(): array
    {
        return array_merge($this->defaultNodes(), $this->graph);
    }

    /**
     * @param  array<string, mixed>  $product  catalogue entry (see Catalog::product())
     */
    public function product(array $product, ?string $categoryName = null): static
    {
        $replacements = $this->productReplacements($product, $categoryName);
        $title = trim(strtr(Setting::interpolate((string) Setting::get('seo_product_title')), $replacements), ' —-');
        $description = trim((string) strip_tags((string) ($product['description'] ?? '')));

        $customTitle = trim((string) ($product['meta_title'] ?? ''));
        $customDescription = trim((string) ($product['meta_description'] ?? ''));

        $this->title($customTitle !== '' ? $customTitle : ($title ?: $product['name']))
            ->description($customDescription !== '' ? $customDescription : ($description !== '' ? $description : strtr(Setting::interpolate((string) Setting::get('seo_product_description')), $replacements)))
            ->image($product['image'] ?? ($product['images'][0] ?? null));
        $this->type = 'product';

        $offer = [
            '@type' => 'Offer',
            'url' => route('product', $product['slug']),
            'priceCurrency' => (string) Setting::get('currency_code'),
            'price' => number_format((float) $product['price'], 2, '.', ''),
            'availability' => Inventory::unitsOf($product) > 0 ? 'https://schema.org/InStock' : 'https://schema.org/OutOfStock',
            'itemCondition' => 'https://schema.org/NewCondition',
            'seller' => ['@type' => 'Organization', 'name' => (string) Setting::get('shop_name')],
        ];

        $node = array_filter([
            '@type' => 'Product',
            'name' => trim($product['name'].' '.($product['variant'] ?? '')),
            'description' => $this->description,
            'image' => array_map(fn (string $url): string => self::absolute($url), array_values(array_filter($product['images'] ?? [$product['image'] ?? null]))),
            'sku' => $product['slug'],
            'brand' => ($product['brand'] ?? '') !== '' ? ['@type' => 'Brand', 'name' => $product['brand']] : null,
            'category' => $categoryName,
            'offers' => $offer,
        ]);

        if (Setting::get('show_ratings') && ($product['reviews'] ?? 0) > 0 && ($product['rating'] ?? 0) > 0) {
            $node['aggregateRating'] = ['@type' => 'AggregateRating', 'ratingValue' => (float) $product['rating'], 'reviewCount' => (int) $product['reviews']];
        }

        $crumbs = [['Accueil', route('home')], ['Boutique', route('shop')]];

        if ($categoryName && ! empty($product['category'])) {
            $crumbs[] = [$categoryName, route('shop', ['cat' => $product['category']])];
        }

        $crumbs[] = [$product['name'], route('product', $product['slug'])];

        return $this->add($node)->breadcrumbs($crumbs);
    }

    public function category(string $slug, string $name): static
    {
        $replacements = ['{category}' => $name];
        $this->title(strtr(Setting::interpolate((string) Setting::get('seo_category_title')), $replacements))
            ->description(strtr(Setting::interpolate((string) Setting::get('seo_category_description')), $replacements));

        return $this->breadcrumbs([['Accueil', route('home')], ['Boutique', route('shop')], [$name, route('shop', ['cat' => $slug])]]);
    }

    public function article(Page $post): static
    {
        $this->title($post->title)->description($post->excerpt ?: strip_tags((string) $post->body))->image($post->cover ? Setting::imageUrl($post->cover) : null);
        $this->type = 'article';

        return $this->add(array_filter([
            '@type' => 'BlogPosting',
            'headline' => Str::limit($post->title, 110, ''),
            'description' => $this->description,
            'image' => $this->metaImage(),
            'datePublished' => ($post->published_at ?? $post->created_at)?->toIso8601String(),
            'dateModified' => $post->updated_at?->toIso8601String(),
            'mainEntityOfPage' => route('blog.show', $post->slug),
            'author' => ['@type' => 'Organization', 'name' => (string) Setting::get('shop_name')],
            'publisher' => $this->organization(),
        ]))->breadcrumbs([['Accueil', route('home')], ['Blog', route('blogs')], [$post->title, route('blog.show', $post->slug)]]);
    }

    /**
     * @param  list<array{0: string, 1: string}>  $items  label and URL pairs, from the home page down to the current page
     */
    public function breadcrumbs(array $items): static
    {
        return $this->add([
            '@type' => 'BreadcrumbList',
            'itemListElement' => array_map(fn (array $item, int $index): array => [
                '@type' => 'ListItem', 'position' => $index + 1, 'name' => $item[0], 'item' => $item[1],
            ], $items, array_keys($items)),
        ]);
    }

    /**
     * @return array<string, mixed>
     */
    public function organization(): array
    {
        $social = array_values(array_filter(array_map(fn (string $key): ?string => Setting::get($key) ?: null, [
            'social_facebook', 'social_instagram', 'social_tiktok', 'social_youtube', 'social_pinterest', 'social_twitter', 'social_linkedin', 'social_telegram',
        ])));

        return array_filter([
            '@type' => 'Store',
            '@id' => url('/').'#organization',
            'name' => (string) Setting::get('shop_name'),
            'url' => url('/'),
            'logo' => self::absolute((string) Setting::imageUrl((string) Setting::get('logo'))),
            'image' => $this->metaImage(),
            'description' => self::excerpt(Setting::interpolate((string) Setting::get('meta_description')), 200),
            'telephone' => (string) Setting::get('contact_phone') ?: null,
            'email' => (string) Setting::get('contact_email') ?: null,
            'address' => ($address = (string) Setting::get('contact_address')) !== '' ? ['@type' => 'PostalAddress', 'streetAddress' => $address, 'addressCountry' => (string) Setting::get('default_country')] : null,
            'areaServed' => (string) Setting::get('delivery_zone') ?: null,
            'openingHours' => (string) Setting::get('opening_hours') ?: null,
            'currenciesAccepted' => (string) Setting::get('currency_code'),
            'paymentAccepted' => 'Cash, Mobile Money',
            'sameAs' => $social ?: null,
        ]);
    }

    public static function absolute(string $url): string
    {
        return str_starts_with($url, 'http://') || str_starts_with($url, 'https://') ? $url : url($url);
    }

    public static function excerpt(string $text, int $limit): string
    {
        $clean = trim((string) preg_replace('/\s+/u', ' ', html_entity_decode(strip_tags($text), ENT_QUOTES | ENT_HTML5)));

        return Str::limit($clean, $limit, '…', true);
    }

    /**
     * @return list<array<string, mixed>>
     */
    private function defaultNodes(): array
    {
        if (! in_array(Route::currentRouteName(), ['home', 'contact'], true)) {
            return [];
        }

        $nodes = [$this->organization()];

        if (Route::currentRouteName() === 'home') {
            $nodes[] = [
                '@type' => 'WebSite',
                '@id' => url('/').'#website',
                'url' => url('/'),
                'name' => (string) Setting::get('shop_name'),
                'inLanguage' => str_replace('_', '-', app()->getLocale()),
                'publisher' => ['@id' => url('/').'#organization'],
                'potentialAction' => ['@type' => 'SearchAction', 'target' => url('/shop').'?q={search_term_string}', 'query-input' => 'required name=search_term_string'],
            ];
        }

        return $nodes;
    }

    private function isPrivateRoute(): bool
    {
        $name = Route::currentRouteName();

        return $name !== null && Str::is(self::NOINDEX_ROUTES, $name);
    }

    /**
     * @param  array<string, mixed>  $product
     * @return array<string, string>
     */
    private function productReplacements(array $product, ?string $categoryName): array
    {
        return [
            '{name}' => (string) $product['name'],
            '{variant}' => (string) ($product['variant'] ?? ''),
            '{brand}' => (string) ($product['brand'] ?? ''),
            '{category}' => (string) $categoryName,
            '{price}' => Money::format((float) $product['price']),
        ];
    }
}
