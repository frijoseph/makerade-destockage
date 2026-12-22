<?php

namespace Tests\Feature;

use App\Models\Page;
use App\Models\Setting;
use App\PageType;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class SitePagesSwitchTest extends TestCase
{
    use RefreshDatabase;

    public function test_a_fixed_page_can_be_switched_off_and_its_links_disappear(): void
    {
        $this->get(route('contact'))->assertOk();

        Setting::putMany(['page_contact_enabled' => false, 'page_blogs_enabled' => false, 'page_brands_enabled' => false, 'page_track_enabled' => false]);

        foreach (['contact', 'blogs', 'brands', 'track'] as $name) {
            $this->get(route($name))->assertNotFound();
        }

        $this->get(route('home'))->assertOk()->assertDontSee('href="'.route('contact').'"', false)->assertDontSee('href="'.route('blogs').'"', false);
    }

    public function test_an_unpublished_information_page_is_hidden_from_the_footer(): void
    {
        Page::factory()->create(['type' => PageType::Page, 'slug' => 'shipping', 'title' => 'Livraison', 'is_published' => true]);
        $this->get(route('home'))->assertSee('/page/shipping', false);

        Page::query()->where('slug', 'shipping')->update(['is_published' => false]);
        $this->get(route('home'))->assertDontSee('/page/shipping', false);
    }
}
