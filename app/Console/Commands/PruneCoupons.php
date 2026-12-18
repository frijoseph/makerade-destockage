<?php

namespace App\Console\Commands;

use App\Models\Coupon;
use App\Models\Setting;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;

#[Signature('coupons:prune')]
#[Description('Supprime les codes promo personnels expirés et jamais utilisés (roue, bienvenue, newsletter)')]
class PruneCoupons extends Command
{
    public function handle(): int
    {
        $days = (int) Setting::get('coupon_personal_retention_days');

        if ($days <= 0) {
            $this->info('Conservation illimitée : rien à supprimer.');

            return self::SUCCESS;
        }

        $count = Coupon::query()
            ->whereNotNull('customer_phone')
            ->where('used_count', 0)
            ->whereNotNull('ends_at')
            ->where('ends_at', '<', now()->subDays($days))
            ->delete();

        $this->info("{$count} code(s) promo personnel(s) supprimé(s).");

        return self::SUCCESS;
    }
}
