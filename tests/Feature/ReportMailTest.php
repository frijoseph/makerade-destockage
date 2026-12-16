<?php

namespace Tests\Feature;

use App\Mail\ShopMail;
use App\Models\Order;
use App\Models\Setting;
use App\Models\User;
use App\OrderStatus;
use App\Support\Mail\ReportMailer;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Mail;
use Tests\TestCase;

class ReportMailTest extends TestCase
{
    use RefreshDatabase;

    public function test_recipients_come_from_settings_and_fall_back_to_the_alert_address(): void
    {
        Setting::putMany(['mail_admin_address' => 'alertes@example.com']);
        $this->assertSame(['alertes@example.com'], ReportMailer::recipients());

        Setting::putMany(['report_mail_recipients' => "patron@example.com, compta@example.com;nope\npatron@example.com"]);
        $this->assertSame(['patron@example.com', 'compta@example.com'], ReportMailer::recipients());
    }

    public function test_report_is_only_due_at_the_chosen_time_and_day_and_once(): void
    {
        Setting::putMany(['report_mail_enabled' => true, 'report_mail_frequency' => 'weekly', 'report_mail_weekday' => '1', 'report_mail_time' => '07:30']);

        $this->assertNull(ReportMailer::dueKey(now()->next('Monday')->setTime(7, 0)), 'too early');
        $this->assertNull(ReportMailer::dueKey(now()->next('Tuesday')->setTime(9, 0)), 'wrong day');

        $monday = now()->next('Monday')->setTime(8, 0);
        $key = ReportMailer::dueKey($monday);
        $this->assertNotNull($key);

        ReportMailer::markSent($key);
        $this->assertNull(ReportMailer::dueKey($monday->copy()->setTime(9, 0)), 'already sent today');

        Setting::putMany(['report_mail_enabled' => false]);
        $this->assertNull(ReportMailer::dueKey($monday->copy()->addWeek()), 'switched off');
    }

    public function test_command_sends_the_report_with_the_excel_attached(): void
    {
        Mail::fake();
        Setting::putMany(['report_mail_enabled' => true, 'report_mail_frequency' => 'daily', 'report_mail_time' => '00:00', 'report_mail_recipients' => 'patron@example.com', 'report_mail_attach_excel' => true]);
        Order::factory()->create(['status' => OrderStatus::Confirmed, 'total' => 9000, 'placed_at' => now()->subDay()]);

        $this->artisan('reports:send')->assertSuccessful();

        Mail::assertSent(ShopMail::class, function (ShopMail $mail): bool {
            return $mail->hasTo('patron@example.com')
                && str_contains($mail->mailSubject, 'Rapport des ventes')
                && count($mail->attachments()) === 1;
        });

        $this->artisan('reports:send')->assertSuccessful();
        Mail::assertSentCount(1);
    }

    public function test_command_does_nothing_when_disabled_unless_forced(): void
    {
        Mail::fake();
        Setting::putMany(['mail_admin_address' => 'alertes@example.com']);

        $this->artisan('reports:send')->assertSuccessful();
        Mail::assertNothingSent();

        $this->artisan('reports:send', ['--force' => true])->assertSuccessful();
        Mail::assertSentCount(1);
    }

    public function test_admin_can_mail_the_report_on_demand(): void
    {
        Mail::fake();
        Setting::putMany(['report_mail_recipients' => 'patron@example.com']);

        $this->actingAs(User::factory()->admin()->create())->post(route('admin.reports.mail'), ['period' => '7d'])->assertRedirect();

        Mail::assertSent(ShopMail::class, fn (ShopMail $mail): bool => $mail->hasTo('patron@example.com'));
    }
}
