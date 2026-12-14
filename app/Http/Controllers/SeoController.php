<?php

namespace App\Http\Controllers;

use App\Models\Page;
use App\Models\Product;
use App\Models\Setting;
use App\PageType;
use App\Support\Catalog;
use App\Support\Seo;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Cache;
use Throwable;

class SeoController extends Controller
{
    /**
     * robots.txt: private areas stay out of the index; the whole site is closed while indexing is switched off.
     */
    public function robots(): Response
    {
        $lines = ['User-agent: *'];

        if (! Setting::get('seo_indexing')) {
            $lines[] = 'Disallow: /';
        } else {
            foreach (['/admin', '/cart', '/wishlist', '/account', '/track-order', '/commande/', '/checkout', '/push/', '/assistant/', '/offline', '/forgot-password', '/reset-password/', '/*?q=', '/*?sort='] as $path) {
                $lines[] = 'Disallow: '.$path;
            }

            $lines[] = 'Allow: /';
            $lines[] = '';
            $lines[] = 'Sitemap: '.route('seo.sitemap');
        }

        return response(implode("\n", $lines)."\n", 200, ['Content-Type' => 'text/plain; charset=UTF-8', 'Cache-Control' => 'public, max-age=3600']);
    }

    /**
     * XML sitemap: static pages, categories, products (with pictures), articles and information pages.
     */
    public function sitemap(): Response
    {
        if (! Setting::get('seo_indexing')) {
            abort(404);
        }

        $xml = Cache::remember('seo.sitemap', 600, fn (): string => $this->build());

        return response($xml, 200, ['Content-Type' => 'application/xml; charset=UTF-8', 'Cache-Control' => 'public, max-age=600']);
    }

    private function build(): string
    {
        $urls = [];
        $add = function (string $loc, ?string $modified = null, string $frequency = 'weekly', string $priority = '0.5', array $images = []) use (&$urls): void {
            $urls[] = compact('loc', 'modified', 'frequency', 'priority', 'images');
        };

        $add(route('home'), null, 'daily', '1.0');
        $add(route('shop'), null, 'daily', '0.9');
        $add(route('deals'), null, 'daily', '0.8');
        $add(route('arrivals'), null, 'daily', '0.8');
        $add(route('brands'), null, 'weekly', '0.6');
        $add(route('blogs'), null, 'weekly', '0.6');
        $add(route('contact'), null, 'monthly', '0.5');

        foreach (Catalog::categories() as $category) {
            $add(route('shop', ['cat' => $category['slug']]), null, 'weekly', '0.8');
        }

        $modified = $this->productDates();

        foreach (Catalog::products() as $product) {
            $images = array_map(fn (string $url): string => Seo::absolute($url), array_values(array_filter($product['images'] ?? [$product['image'] ?? null])));
            $add(route('product', $product['slug']), $modified[$product['slug']] ?? null, 'weekly', '0.7', $images);
        }

        foreach (Page::query()->published()->get() as $page) {
            $isPost = $page->type === PageType::Article;
            $add($isPost ? route('blog.show', $page->slug) : route('info', $page->slug), $page->updated_at?->toIso8601String(), $isPost ? 'monthly' : 'yearly', $isPost ? '0.6' : '0.4');
        }

        $out = '<?xml version="1.0" encoding="UTF-8"?>'."\n".'<urlset xmlns="http://www.sitemaps.org/schemas/sitemap/0.9" xmlns:image="http://www.google.com/schemas/sitemap-image/1.1">'."\n";

        foreach ($urls as $url) {
            $out .= '  <url><loc>'.e($url['loc']).'</loc>';
            $out .= $url['modified'] ? '<lastmod>'.e($url['modified']).'</lastmod>' : '';
            $out .= '<changefreq>'.$url['frequency'].'</changefreq><priority>'.$url['priority'].'</priority>';

            foreach ($url['images'] as $image) {
                $out .= '<image:image><image:loc>'.e($image).'</image:loc></image:image>';
            }

            $out .= "</url>\n";
        }

        return $out.'</urlset>'."\n";
    }

    /**
     * @return array<string, string>
     */
    private function productDates(): array
    {
        try {
            return Product::query()->active()->pluck('updated_at', 'slug')->map(fn ($date): ?string => $date?->toIso8601String())->filter()->all();
        } catch (Throwable) {
            return [];
        }
    }
}
