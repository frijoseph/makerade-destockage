<?php

namespace App\Console\Commands;

use App\Models\Customer;
use App\Models\Order;
use App\Models\Setting;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;

#[Signature('demo:clear')]
#[Description('Supprime les clients, commandes et avis de démonstration créés par demo:fill')]
class ClearDemoData extends Command
{
    public function handle(): int
    {
        $orders = Order::query()->where('notes', FillDemoData::NOTE)->delete();
        $customers = Customer::query()->where('email', 'like', '%'.FillDemoData::EMAIL_DOMAIN)->doesntHave('orders')->delete();

        Setting::putMany(['testimonials_enabled' => false, 'testimonials' => []]);

        $this->info("Démonstration supprimée : {$orders} commandes, {$customers} clients, avis masqués.");

        return self::SUCCESS;
    }
}
