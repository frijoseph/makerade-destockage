<?php

namespace App\Console\Commands;

use App\Models\Setting;
use App\Models\Visit;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;

#[Signature('visits:prune')]
#[Description('Supprime les visites plus anciennes que la durée de conservation réglée dans Paramètres')]
class PruneVisits extends Command
{
    public function handle(): int
    {
        $days = (int) Setting::get('analytics_retention_days');

        if ($days <= 0) {
            $this->info('Conservation illimitée : rien à supprimer.');

            return self::SUCCESS;
        }

        $count = Visit::query()->where('started_at', '<', now()->subDays($days))->delete();
        $this->info("{$count} visite(s) supprimée(s).");

        return self::SUCCESS;
    }
}
