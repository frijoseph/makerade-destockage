<?php

namespace App\Console\Commands;

use App\Support\Messaging\AutomationRunner;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;

#[Signature('automations:run')]
#[Description('Envoie les messages automatiques aux clients concernés (panier abandonné, relances, bienvenue…)')]
class RunAutomations extends Command
{
    public function handle(): int
    {
        foreach (AutomationRunner::run() as $key => $count) {
            $this->info("{$key} : {$count} message(s)");
        }

        return self::SUCCESS;
    }
}
