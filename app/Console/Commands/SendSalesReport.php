<?php

namespace App\Console\Commands;

use App\Models\Setting;
use App\Support\Mail\ReportMailer;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Throwable;

#[Signature('reports:send {--force : Envoyer maintenant, même si ce n’est pas l’heure ni le jour prévus}')]
#[Description('Envoie le rapport des ventes par e-mail selon la fréquence choisie dans les réglages')]
class SendSalesReport extends Command
{
    public function handle(): int
    {
        $key = ReportMailer::dueKey(now());

        if ($key === null && ! $this->option('force')) {
            return self::SUCCESS;
        }

        $to = ReportMailer::recipients();

        if ($to === []) {
            $this->warn('Aucun destinataire : renseignez-en un dans Paramètres > E-mails.');

            return self::FAILURE;
        }

        $frequency = (string) Setting::get('report_mail_frequency');
        $report = ReportMailer::reportFor($frequency);

        try {
            ReportMailer::send($report, $report->days() > 45 ? 'week' : 'day', $to, (bool) Setting::get('report_mail_attach_excel'));
        } catch (Throwable $exception) {
            report($exception);
            $this->error('Envoi impossible : '.$exception->getMessage());

            return self::FAILURE;
        }

        if ($key !== null) {
            ReportMailer::markSent($key);
        }

        $this->info('Rapport envoyé à '.implode(', ', $to).'.');

        return self::SUCCESS;
    }
}
