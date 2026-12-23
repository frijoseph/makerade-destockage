<?php

namespace Tests\Feature;

use App\Models\Category;
use App\Models\Page;
use App\Models\Product;
use App\Models\Setting;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class SeoTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        config(['shop.catalog_from_db' => true]);
        Setting::putMany(['shop_name' => 'Boutique Test', 'currency_code' => 'XOF']);
    }

    public function test_the_home_page_carries_canonical_social_cards_and_structured_data(): void
    {
        $this->get(route('home'))->assertOk()
            ->assertSee('<link rel="canonical" href="'.url('/').'">', false)
            ->assertSee('property="og:title"', false)
            ->assertSee('name="twitter:card"', false)
            ->assertSee('"@context":"https://schema.org"', false)
            ->assertSee('"@type":"WebSite"', false)
            ->assertSee('"@type":"Store"', false)
            ->assertSee('index, follow', false)
            ->assertSee('<title>Boutique Test — ', false);
    }

    public function test_a_product_page_exposes_price_availability_and_breadcrumbs(): void
    {
        $category = Category::factory()->create(['name' => 'Lessives', 'slug' => 'lessive']);
        Product::factory()->create(['name' => 'Lessive Aloe', 'slug' => 'lessive-aloe', 'price' => 3500, 'stock' => 5, 'category_id' => $category->id, 'description' => 'Une lessive douce pour toute la famille.']);

        $this->get(route('product', 'lessive-aloe'))->assertOk()
            ->assertSee('"@type":"Product"', false)
            ->assertSee('"price":"3500.00"', false)
            ->assertSee('"priceCurrency":"XOF"', false)
            ->assertSee('https://schema.org/InStock', false)
            ->assertSee('"@type":"BreadcrumbList"', false)
            ->assertSee('property="og:type" content="product"', false)
            ->assertSee('content="Une lessive douce pour toute la famille."', false)
            ->assertSee('<link rel="canonical" href="'.route('product', 'lessive-aloe').'">', false);
    }

    public function test_a_category_listing_has_its_own_title_and_canonical(): void
    {
        Category::factory()->create(['name' => 'Lessives', 'slug' => 'lessive']);

        $this->get(route('shop', ['cat' => 'lessive', 'utm_source' => 'x']))->assertOk()
            ->assertSee('<title>Lessives à prix déstockés — Boutique Test</title>', false)
            ->assertSee('<link rel="canonical" href="'.route('shop', ['cat' => 'lessive']).'">', false);
    }

    public function test_private_pages_and_searches_are_not_indexed(): void
    {
        $this->get(route('cart'))->assertOk()->assertSee('noindex, nofollow', false);
        $this->get(route('shop', ['q' => 'savon']))->assertOk()->assertSee('noindex, nofollow', false);
    }

    public function test_an_article_is_described_as_a_blog_posting(): void
    {
        Page::factory()->create(['type' => 'article', 'slug' => 'astuces', 'title' => 'Astuces ménage', 'excerpt' => 'Nos conseils.', 'is_published' => true, 'published_at' => now()->subDay()]);

        $this->get(route('blog.show', 'astuces'))->assertOk()
            ->assertSee('"@type":"BlogPosting"', false)
            ->assertSee('property="og:type" content="article"', false);
    }

    public function test_the_sitemap_lists_products_categories_and_articles(): void
    {
        Category::factory()->create(['slug' => 'lessive']);
        Product::factory()->create(['slug' => 'lessive-aloe']);
        Page::factory()->create(['type' => 'article', 'slug' => 'astuces', 'is_published' => true, 'published_at' => now()->subDay()]);

        $this->get(route('seo.sitemap'))->assertOk()
            ->assertHeader('Content-Type', 'application/xml; charset=UTF-8')
            ->assertSee(route('product', 'lessive-aloe'), false)
            ->assertSee(route('shop', ['cat' => 'lessive']), false)
            ->assertSee(route('blog.show', 'astuces'), false)
            ->assertDontSee('/admin', false);
    }

    public function test_robots_txt_points_to_the_sitemap_and_protects_private_areas(): void
    {
        $this->get(route('seo.robots'))->assertOk()
            ->assertSee('Disallow: /admin', false)
            ->assertSee('Disallow: /cart', false)
            ->assertSee('Sitemap: '.route('seo.sitemap'), false);
    }

    public function test_switching_indexing_off_closes_the_site_to_search_engines(): void
    {
        Setting::putMany(['seo_indexing' => false]);

        $this->get(route('seo.robots'))->assertOk()->assertSee('Disallow: /', false)->assertDontSee('Sitemap:', false);
        $this->get(route('seo.sitemap'))->assertNotFound();
        $this->get(route('home'))->assertOk()->assertSee('noindex, nofollow', false);
    }

    public function test_social_networks_contact_link_and_sites_page_are_configurable(): void
    {
        Setting::putMany(['social_facebook' => 'https://facebook.com/boutique', 'social_linkedin' => 'https://linkedin.com/company/boutique', 'whatsapp_number' => '22177000000']);

        $this->get(route('contact'))->assertOk()->assertSee('Suivez-nous')->assertSee('https://facebook.com/boutique', false)->assertSee('https://wa.me/22177000000', false);
        $this->get(route('home'))->assertOk()->assertSee('href="'.route('contact').'"', false);

        $this->get(route('sites'))->assertNotFound();

        Setting::putMany(['sites_list' => [['name' => 'Hubmox', 'url' => 'https://hubmox.com', 'description' => 'Notre autre site', 'image' => '']]]);

        $this->get(route('sites'))->assertOk()->assertSee('Hubmox')->assertSee('https://hubmox.com', false)->assertSee('Notre autre site');
        $this->get(route('home'))->assertSee('href="'.route('sites').'"', false);

        Setting::putMany(['sites_list' => [['name' => 'Treichville', 'address' => 'En face de l\'Ivosep', 'description' => 'Lundi au samedi, 8h à 18h30', 'url' => '', 'image' => '']]]);

        $this->get(route('sites'))->assertOk()->assertSee('Treichville')->assertSee('Ivosep', false)->assertSee('Lundi au samedi')->assertDontSee('Visiter le site');
    }
}
