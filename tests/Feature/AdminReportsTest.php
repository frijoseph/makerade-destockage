<?php

namespace Tests\Feature;

use App\Models\Order;
use App\Models\User;
use App\OrderStatus;
use App\Support\SalesReport;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class AdminReportsTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->actingAs(User::factory()->admin()->create());
    }

    public function test_orders_list_shows_pending_orders_by_default(): void
    {
        Order::factory()->create(['number' => 'MK-9-PEND', 'status' => OrderStatus::Pending]);
        Order::factory()->delivered()->create(['number' => 'MK-9-DONE']);

        $this->get(route('admin.orders.index'))
            ->assertOk()
            ->assertSee('MK-9-PEND')
            ->assertDontSee('MK-9-DONE');

        $this->get(route('admin.orders.index', ['status' => 'all']))
            ->assertOk()
            ->assertSee('MK-9-PEND')
            ->assertSee('MK-9-DONE');
    }

    public function test_all_orders_list_puts_pending_ones_first(): void
    {
        Order::factory()->delivered()->create(['number' => 'MK-9-DONE', 'placed_at' => now()]);
        Order::factory()->create(['number' => 'MK-9-PEND', 'status' => OrderStatus::Pending, 'placed_at' => now()->subDays(3)]);

        $this->get(route('admin.orders.index', ['status' => 'all']))
            ->assertSeeInOrder(['MK-9-PEND', 'MK-9-DONE']);
    }

    public function test_orders_can_be_filtered_by_date_range(): void
    {
        Order::factory()->create(['number' => 'MK-9-OLD', 'placed_at' => now()->subDays(20)]);
        Order::factory()->create(['number' => 'MK-9-NEW', 'placed_at' => now()]);

        $this->get(route('admin.orders.index', ['status' => 'all', 'from' => now()->subDays(2)->format('Y-m-d'), 'to' => now()->format('Y-m-d')]))
            ->assertOk()
            ->assertSee('MK-9-NEW')
            ->assertDontSee('MK-9-OLD');

        $this->get(route('admin.orders.index', ['status' => 'all', 'period' => 'today']))
            ->assertSee('MK-9-NEW')
            ->assertDontSee('MK-9-OLD');
    }

    public function test_report_periods_and_custom_dates(): void
    {
        $yesterday = new SalesReport('yesterday');
        $this->assertTrue($yesterday->from->isYesterday());
        $this->assertTrue($yesterday->to->isYesterday());

        $custom = SalesReport::fromRequest(null, '2026-01-10', '2026-01-20');
        $this->assertSame('custom', $custom->period);
        $this->assertSame('2026-01-10', $custom->from->format('Y-m-d'));
        $this->assertSame(11, $custom->days());

        $swapped = SalesReport::fromRequest(null, '2026-01-20', '2026-01-10');
        $this->assertSame('2026-01-10', $swapped->from->format('Y-m-d'));

        $this->assertSame('30d', SalesReport::fromRequest('nope', 'garbage')->period);
    }

    public function test_dashboard_shows_todays_sales(): void
    {
        Order::factory()->create(['status' => OrderStatus::Confirmed, 'total' => 12500, 'placed_at' => now()]);
        Order::factory()->create(['status' => OrderStatus::Pending, 'total' => 3000, 'placed_at' => now()]);

        $this->get(route('admin.dashboard'))
            ->assertOk()
            ->assertSee('Ventes du jour')
            ->assertSee('12')
            ->assertSee('En attente', false);

        $today = SalesReport::today();
        $this->assertSame(12500.0, $today['revenue']);
        $this->assertSame(1, $today['orders']);
        $this->assertSame(2, $today['received']);
        $this->assertSame(1, $today['pending']);
    }

    public function test_reports_page_and_export(): void
    {
        Order::factory()->create(['status' => OrderStatus::Confirmed, 'total' => 8000, 'placed_at' => now()->subDay()]);
        Order::factory()->create(['status' => OrderStatus::Pending, 'total' => 500, 'placed_at' => now()->subDays(3)]);

        foreach (['', '?period=today', '?period=year&group=month', '?from=2026-01-01&to=2026-01-31&group=week'] as $query) {
            $this->get('/admin/reports'.$query)->assertOk()->assertSee('Analyse intelligente');
        }

        $this->get(route('admin.reports.index', ['period' => '7d']))->assertSee('en attente depuis plus de');

        $csv = $this->get(route('admin.reports.export', ['period' => '7d']))->assertOk()->streamedContent();
        $this->assertStringContainsString('chiffre_affaires', $csv);
        $this->assertStringContainsString('8000', $csv);
    }

    public function test_report_can_be_printed_as_pdf_document(): void
    {
        Order::factory()->create(['status' => OrderStatus::Confirmed, 'total' => 8000, 'placed_at' => now()->subDay()]);

        $this->get(route('admin.reports.pdf', ['period' => '7d', 'auto' => 1]))
            ->assertOk()
            ->assertSee('Rapport des ventes')
            ->assertSee('window.print()', false)
            ->assertSee('Meilleurs produits');
    }

    public function test_two_periods_can_be_compared(): void
    {
        Order::factory()->create(['status' => OrderStatus::Confirmed, 'total' => 5000, 'placed_at' => now()->subDays(2)]);
        Order::factory()->create(['status' => OrderStatus::Confirmed, 'total' => 2000, 'placed_at' => now()->subDays(10)]);

        $this->get(route('admin.reports.compare', ['period' => '7d']))
            ->assertOk()
            ->assertSee('Comparer deux périodes')
            ->assertViewHas('metrics', fn (array $metrics): bool => $metrics[0]['a'] === 5000.0 && $metrics[0]['b'] === 2000.0 && $metrics[0]['change'] === 150.0);

        $this->get(route('admin.reports.compare', ['period' => '7d', 'b_period' => 'yesterday']))
            ->assertOk()
            ->assertViewHas('metrics', fn (array $metrics): bool => $metrics[0]['b'] === 0.0 && $metrics[0]['change'] === null);
    }

    public function test_comparison_has_a_print_ready_pdf_document(): void
    {
        Order::factory()->create(['status' => OrderStatus::Confirmed, 'total' => 5000, 'placed_at' => now()->subDays(2)]);

        $this->get(route('admin.reports.compare.pdf', ['period' => '7d', 'auto' => 1]))
            ->assertOk()
            ->assertSee('Comparaison de périodes')
            ->assertSee('Période A')
            ->assertSee('window.print()', false);

        $this->get(route('admin.reports.compare', ['period' => '7d']))->assertOk()->assertSee(route('admin.reports.compare.pdf', ['period' => '7d', 'auto' => 1]));
    }

    public function test_comparison_can_be_exported_to_excel(): void
    {
        Order::factory()->create(['status' => OrderStatus::Confirmed, 'total' => 5000, 'placed_at' => now()->subDays(2)]);
        Order::factory()->create(['status' => OrderStatus::Confirmed, 'total' => 2000, 'placed_at' => now()->subDays(10)]);

        $response = $this->get(route('admin.reports.compare.excel', ['period' => '7d']))->assertOk();

        $zip = new \ZipArchive;
        $this->assertTrue($zip->open($response->baseResponse->getFile()->getPathname()) === true);
        $this->assertStringContainsString('Résumé', $zip->getFromName('xl/workbook.xml'));
        $this->assertStringContainsString('Paiements', $zip->getFromName('xl/workbook.xml'));
        $summary = $zip->getFromName('xl/worksheets/sheet1.xml');
        $this->assertStringContainsString('<v>5000</v>', $summary);
        $this->assertStringContainsString('<v>2000</v>', $summary);
        $this->assertStringContainsString('<v>150</v>', $summary);
        $zip->close();
    }

    public function test_report_can_be_exported_to_excel(): void
    {
        Order::factory()->create(['status' => OrderStatus::Confirmed, 'total' => 8000, 'placed_at' => now()->subDay()]);

        $response = $this->get(route('admin.reports.excel', ['period' => '30d', 'group' => 'week']))->assertOk();
        $file = $response->baseResponse->getFile()->getPathname();

        $zip = new \ZipArchive;
        $this->assertTrue($zip->open($file) === true);
        $workbook = $zip->getFromName('xl/workbook.xml');
        $this->assertStringContainsString('Ventes par semaine', $workbook);
        $this->assertStringContainsString('Résumé', $workbook);
        $this->assertStringContainsString('<v>8000</v>', $zip->getFromName('xl/worksheets/sheet1.xml'));
        $zip->close();
    }

    public function test_reports_require_admin_access(): void
    {
        auth()->logout();

        $this->get(route('admin.reports.index'))->assertRedirect();
    }
}
