<?php

namespace App\Support\Mail;

use App\Mail\ShopMail;
use App\Models\Setting;
use App\Support\Money;
use App\Support\SalesInsights;
use App\Support\SalesReport;
use App\Support\Spreadsheet\ReportSpreadsheet;
use Carbon\CarbonInterface;
use Illuminate\Support\Facades\Mail;

/**
 * Sends the sales report by e-mail, on the schedule chosen in the admin (daily, weekly, monthly) or on demand.
 */
class ReportMailer
{
    public const FREQUENCIES = [
        'daily' => 'Chaque jour (ventes de la veille)',
        'weekly' => 'Chaque semaine (7 derniers jours)',
        'monthly' => 'Chaque mois (mois précédent)',
    ];

    private const LAST_SENT_KEY = 'report_mail_last_sent';

    /**
     * Valid addresses typed in the settings (commas, semicolons, spaces or new lines), else the shop's alert address.
     *
     * @return list<string>
     */
    public static function recipients(): array
    {
        $typed = preg_split('/[\s,;]+/', (string) Setting::get('report_mail_recipients'), -1, PREG_SPLIT_NO_EMPTY) ?: [];
        $valid = array_values(array_unique(array_filter($typed, fn (string $address): bool => filter_var($address, FILTER_VALIDATE_EMAIL) !== false)));

        if ($valid !== []) {
            return $valid;
        }

        $fallback = trim((string) Setting::get('mail_admin_address')) ?: trim((string) Setting::get('contact_email'));

        return filter_var($fallback, FILTER_VALIDATE_EMAIL) ? [$fallback] : [];
    }

    /**
     * The period a scheduled report covers (always complete days, ending yesterday).
     */
    public static function reportFor(string $frequency): SalesReport
    {
        return match ($frequency) {
            'daily' => new SalesReport('yesterday'),
            'monthly' => new SalesReport('last_month'),
            default => SalesReport::fromRequest(null, now()->subDays(7)->format('Y-m-d'), now()->subDay()->format('Y-m-d')),
        };
    }

    /**
     * Key of the period to send now, or null when nothing is due (switched off, too early, wrong day, already sent).
     */
    public static function dueKey(CarbonInterface $now): ?string
    {
        if (! Setting::get('report_mail_enabled')) {
            return null;
        }

        $frequency = (string) Setting::get('report_mail_frequency');
        $time = preg_match('/^([01]?\d|2[0-3]):([0-5]\d)$/', (string) Setting::get('report_mail_time'), $match) ? [(int) $match[1], (int) $match[2]] : [7, 0];

        if ($now->lt($now->copy()->setTime($time[0], $time[1]))) {
            return null;
        }

        $day = match ($frequency) {
            'weekly' => $now->dayOfWeekIso === (int) Setting::get('report_mail_weekday'),
            'monthly' => $now->day === 1,
            default => true,
        };

        $key = $frequency.'|'.$now->toDateString();

        if (! $day || Setting::query()->where('key', self::LAST_SENT_KEY)->value('value') === $key) {
            return null;
        }

        return $key;
    }

    public static function markSent(string $key): void
    {
        Setting::putMany([self::LAST_SENT_KEY => $key]);
    }

    /**
     * Mails the report to the given addresses. Throws when the mail server refuses the message.
     *
     * @param  list<string>  $to
     */
    public static function send(SalesReport $report, string $group, array $to, bool $attachExcel = true): void
    {
        $totals = $report->totals();
        $change = $totals['revenue_change'];
        $insights = (new SalesInsights($report))->all();
        $shopName = (string) Setting::get('shop_name');

        $paragraphs = ['Voici le rapport des ventes : '.mb_strtolower($report->label()).' ('.$report->from->translatedFormat('j M Y').' → '.$report->to->translatedFormat('j M Y').').'];

        if ($insights->isNotEmpty()) {
            $paragraphs[] = $insights->take(4)->map(fn (array $insight): string => '• '.$insight['title'].' — '.$insight['text'])->implode("\n");
        }

        $file = $attachExcel ? ReportSpreadsheet::build($report, $group) : null;

        try {
            Mail::to($to)->send(new ShopMail(
                mailSubject: 'Rapport des ventes — '.$report->label().' · '.$shopName,
                paragraphs: $paragraphs,
                details: [
                    ['label' => 'Chiffre d’affaires', 'value' => Money::format($totals['revenue']).($change !== null ? ' ('.($change >= 0 ? '+' : '−').' '.number_format(abs($change), 1, ',', ' ').' %)' : '')],
                    ['label' => 'Commandes confirmées', 'value' => (string) $totals['orders']],
                    ['label' => 'Panier moyen', 'value' => Money::format($totals['average_basket'])],
                    ['label' => 'Articles vendus', 'value' => (string) $totals['units']],
                ],
                actionLabel: 'Ouvrir le rapport complet',
                actionUrl: route('admin.reports.index', ['from' => $report->from->format('Y-m-d'), 'to' => $report->to->format('Y-m-d'), 'group' => $group]),
                attachFiles: $file ? [$file => 'rapport-ventes-'.$report->from->format('Y-m-d').'_'.$report->to->format('Y-m-d').'.xlsx'] : [],
            ));
        } finally {
            if ($file && is_file($file)) {
                unlink($file);
            }
        }
    }
}
