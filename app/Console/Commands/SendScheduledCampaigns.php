<?php

namespace App\Console\Commands;

use App\Models\Campaign;
use App\Support\Messaging\CustomerMessenger;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;

#[Signature('campaigns:dispatch')]
#[Description('Envoie les messages clients dont la date d’envoi programmée est arrivée')]
class SendScheduledCampaigns extends Command
{
    public function handle(): int
    {
        $count = 0;

        Campaign::query()->where('status', 'scheduled')->where('scheduled_at', '<=', now())->orderBy('scheduled_at')->each(function (Campaign $campaign) use (&$count): void {
            // claimed first: two overlapping runs must never send the same message twice
            if (Campaign::query()->whereKey($campaign->id)->where('status', 'scheduled')->update(['status' => 'sending']) === 1) {
                CustomerMessenger::send($campaign);
                $count++;
            }
        });

        $this->info("{$count} message(s) envoyé(s).");

        return self::SUCCESS;
    }
}
