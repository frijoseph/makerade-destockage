<?php

namespace Tests\Feature;

use App\Models\Setting;
use App\Models\User;
use App\Models\Visit;
use App\Models\VisitEvent;
use App\Support\Analytics\UserAgent;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class VisitorAnalyticsTest extends TestCase
{
    use RefreshDatabase;

    private const PHONE = 'Mozilla/5.0 (Linux; Android 13; SM-A135F) AppleWebKit/537.36 Chrome/120 Mobile Safari/537.36';

    public function test_a_real_visitor_is_counted_with_device_source_and_pages(): void
    {
        $this->withHeaders(['User-Agent' => self::PHONE, 'Referer' => 'https://www.google.com/search?q=lessive'])->get('/')->assertOk();
        $this->withHeaders(['User-Agent' => self::PHONE])->get('/shop?q=Lessive')->assertOk();

        $visit = Visit::query()->sole();
        $this->assertSame(['mobile', 'Chrome', 'Android', 'search', '/'], [$visit->device, $visit->browser, $visit->os, $visit->source, $visit->landing_path]);
        $this->assertSame(2, $visit->pages_count);
        $this->assertDatabaseHas('visit_events', ['type' => 'search', 'subject' => 'lessive']);
        $this->assertStringNotContainsString('127.0.0.1', json_encode($visit->getAttributes()));
    }

    public function test_the_visitor_city_and_region_come_silently_from_the_host_headers(): void
    {
        $this->withHeaders(['User-Agent' => self::PHONE, 'CF-IPCountry' => 'CI', 'CF-IPCity' => 'Abidjan', 'CF-Region' => 'Lagunes'])->get('/')->assertOk();
        $this->flushSession();
        $this->withHeaders(['User-Agent' => self::PHONE, 'CF-IPCity' => '<script>x</script>'])->get('/')->assertOk();
        $this->assertSame(2, Visit::query()->count());

        $visit = Visit::query()->oldest('id')->first();
        $this->assertSame(['CI', 'Abidjan', 'Lagunes'], [$visit->country, $visit->city, $visit->region]);
        $this->assertNull(Visit::query()->latest('id')->first()->city);

        $this->actingAs(User::factory()->admin()->create())->get(route('admin.visitors.index'))->assertOk()->assertSee('Villes des visiteurs')->assertSee('Abidjan')->assertSee('Lagunes');
    }

    public function test_robots_admin_staff_and_do_not_track_are_ignored(): void
    {
        $this->withHeaders(['User-Agent' => 'Googlebot/2.1'])->get('/')->assertOk();
        $this->withHeaders(['User-Agent' => self::PHONE, 'DNT' => '1'])->get('/')->assertOk();
        $this->actingAs(User::factory()->admin()->create())->withHeaders(['User-Agent' => self::PHONE])->get('/')->assertOk();

        $this->assertSame(0, Visit::query()->count());
    }

    public function test_tracking_can_be_switched_off(): void
    {
        Setting::putMany(['analytics_enabled' => false]);

        $this->withHeaders(['User-Agent' => self::PHONE])->get('/')->assertOk();

        $this->assertSame(0, Visit::query()->count());
    }

    public function test_the_browser_reports_cart_actions_but_only_known_types(): void
    {
        $this->withHeaders(['User-Agent' => self::PHONE])->get('/')->assertOk();

        $this->postJson(route('track.event'), ['type' => 'add_to_cart', 'subject' => 'savon'])->assertNoContent();
        $this->postJson(route('track.event'), ['type' => 'purchase', 'subject' => 'MK-1'])->assertUnprocessable();

        $this->assertDatabaseHas('visit_events', ['type' => 'add_to_cart', 'subject' => 'savon']);
        $this->assertDatabaseMissing('visit_events', ['type' => 'purchase']);
        $this->assertSame(1, Visit::query()->sole()->events_count);
    }

    public function test_user_agents_are_read(): void
    {
        $this->assertTrue(UserAgent::isBot('Mozilla/5.0 (compatible; bingbot/2.0)'));
        $this->assertSame('tablet', UserAgent::device('Mozilla/5.0 (iPad; CPU OS 16_0 like Mac OS X)'));
        $this->assertSame('social', UserAgent::source('l.facebook.com', null, null));
        $this->assertSame('email', UserAgent::source(null, 'newsletter', 'email'));
    }

    public function test_the_admin_report_shows_visits_funnel_and_requires_staff(): void
    {
        $this->get(route('admin.visitors.index'))->assertRedirect();

        $visit = Visit::factory()->create(['source' => 'search', 'order_id' => null]);
        VisitEvent::factory()->create(['visit_id' => $visit->id, 'type' => 'product_view', 'subject' => 'savon-doux']);
        VisitEvent::factory()->create(['visit_id' => $visit->id, 'type' => 'search', 'subject' => 'savon']);

        $this->actingAs(User::factory()->admin()->create())
            ->get(route('admin.visitors.index', ['period' => 'today']))
            ->assertOk()
            ->assertSee('Visiteurs uniques')
            ->assertSee('Moteurs de recherche')
            ->assertSee('Ont ajouté au panier')
            ->assertSee('savon');
    }

    public function test_old_visits_are_pruned(): void
    {
        Setting::putMany(['analytics_retention_days' => 30]);
        Visit::factory()->create(['started_at' => now()->subDays(40), 'last_seen_at' => now()->subDays(40)]);
        Visit::factory()->create();

        $this->artisan('visits:prune')->assertSuccessful();

        $this->assertSame(1, Visit::query()->count());
    }
}
