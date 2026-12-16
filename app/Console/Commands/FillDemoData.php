<?php

namespace App\Console\Commands;

use App\Models\Customer;
use App\Models\Order;
use App\Models\Product;
use App\Models\Setting;
use App\Models\StockMovement;
use App\OrderChannel;
use App\OrderStatus;
use App\PaymentMethod;
use App\PaymentStatus;
use App\Support\OrderPlacement;
use DomainException;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;

#[Signature('demo:fill {--days=60 : Nombre de jours d’historique} {--customers=36 : Nombre de clients de démonstration}')]
#[Description('Remplit la boutique de clients, commandes et avis de démonstration (supprimables avec demo:clear)')]
class FillDemoData extends Command
{
    public const NOTE = '[DEMO]';

    public const EMAIL_DOMAIN = '@demo.makerade.test';

    /** @var list<string> */
    private const NAMES = ['Aminata Koné', 'Yao Kouassi', 'Fatou Traoré', 'Kouadio Brou', 'Mariam Diallo', 'Serge N’Guessan', 'Awa Coulibaly', 'Jean-Marc Aka', 'Salimata Ouattara', 'Ibrahim Sanogo', 'Estelle Yapi', 'Cédric Gnahoré', 'Nadège Tano', 'Moussa Bamba', 'Chantal Zadi', 'Désiré Kacou', 'Rokia Soro', 'Patrice Ehui', 'Adjoua Konan', 'Aboubacar Cissé', 'Sandrine Koffi', 'Mamadou Fofana', 'Grâce Kouamé', 'Hervé Dago', 'Bintou Camara', 'Landry Bohui', 'Clarisse Ahoua', 'Bakary Touré', 'Marie-Laure Assi', 'Lassina Diomandé', 'Viviane Amani', 'Éric Gbané', 'Habiba Sylla', 'Roland Tchimou', 'Sylvie Lago', 'Tiémoko Silué'];

    /** @var list<string> */
    private const CITIES = ['Abidjan', 'Bouaké', 'Yamoussoukro', 'San-Pédro', 'Daloa', 'Korhogo', 'Man', 'Grand-Bassam'];

    public function handle(): int
    {
        if (Order::query()->where('notes', self::NOTE)->exists()) {
            $this->warn('Des données de démonstration existent déjà : lancez d’abord demo:clear.');

            return self::FAILURE;
        }

        $products = Product::query()->where('stock', '>', 0)->get();

        if ($products->isEmpty()) {
            $this->error('Aucun produit en stock.');

            return self::FAILURE;
        }

        $stockBefore = Product::query()->pluck('stock', 'id');
        $customers = collect();

        foreach (range(0, (int) $this->option('customers') - 1) as $i) {
            $name = self::NAMES[$i % count(self::NAMES)];
            $customers->push(Customer::query()->create([
                'name' => $name,
                'phone' => '+22507'.str_pad((string) (10000000 + $i * 7919 % 89999999), 8, '0', STR_PAD_LEFT),
                'email' => 'demo'.($i + 1).self::EMAIL_DOMAIN,
                'city' => self::CITIES[$i % count(self::CITIES)],
                'address' => 'Quartier '.self::CITIES[$i % count(self::CITIES)],
            ]));
        }

        $days = max(7, (int) $this->option('days'));
        $created = 0;

        for ($daysAgo = $days - 1; $daysAgo >= 0; $daysAgo--) {
            foreach (range(1, mt_rand(1, 3 + intdiv($days - $daysAgo, 15))) as $unused) {
                $customer = $customers->random();
                $lines = $products->random(min($products->count(), mt_rand(1, 4)))->mapWithKeys(fn (Product $p): array => [$p->id => mt_rand(1, 3)])->all();

                try {
                    $order = OrderPlacement::place(
                        ['name' => $customer->name, 'phone' => $customer->phone, 'city' => $customer->city, 'address' => $customer->address],
                        $lines,
                        collect([OrderChannel::Web, OrderChannel::Web, OrderChannel::WhatsApp, OrderChannel::Phone])->random(),
                        collect(PaymentMethod::cases())->random(),
                        notes: self::NOTE,
                    );
                } catch (DomainException) {
                    continue;
                }

                $placedAt = now()->subDays($daysAgo)->setTime(mt_rand(8, 21), mt_rand(0, 59));
                $status = $this->statusFor($daysAgo);
                $paid = in_array($status, [OrderStatus::Delivered, OrderStatus::Shipped], true)
                    || ($status !== OrderStatus::Cancelled && $order->payment_method !== PaymentMethod::CashOnDelivery);

                $order->forceFill([
                    'status' => $status,
                    'payment_status' => $paid ? PaymentStatus::Paid : PaymentStatus::Unpaid,
                    'placed_at' => $placedAt,
                    'paid_at' => $paid ? $placedAt->copy()->addHours(2) : null,
                    'delivered_at' => $status === OrderStatus::Delivered ? $placedAt->copy()->addDays(2) : null,
                    'created_at' => $placedAt,
                    'updated_at' => $placedAt,
                ])->save();
                $created++;
            }
        }

        // Le stock réel ne doit pas bouger : on le rétablit et on retire les mouvements de démonstration.
        StockMovement::query()->whereIn('order_id', Order::query()->where('notes', self::NOTE)->select('id'))->delete();
        foreach ($stockBefore as $id => $stock) {
            Product::query()->whereKey($id)->update(['stock' => $stock]);
        }

        Setting::putMany([
            'testimonials_enabled' => true,
            'testimonials' => [
                ['name' => 'Aminata K.', 'city' => 'Abidjan', 'rating' => 5, 'text' => 'Commande reçue le lendemain, les produits sont bien emballés et authentiques. Je recommande.'],
                ['name' => 'Yao B.', 'city' => 'Bouaké', 'rating' => 5, 'text' => 'Le paiement à la livraison m’a rassuré. Livreur courtois et prix vraiment intéressants.'],
                ['name' => 'Fatou T.', 'city' => 'Yamoussoukro', 'rating' => 4, 'text' => 'Bon choix de lessives et de produits d’entretien, et un service client qui répond vite.'],
                ['name' => 'Serge N.', 'city' => 'San-Pédro', 'rating' => 5, 'text' => 'Les packs sont très avantageux. J’ai pris celui de la cuisine, tout est arrivé en parfait état.'],
            ],
        ]);

        $this->info("Démonstration prête : {$customers->count()} clients, {$created} commandes, avis clients affichés.");

        return self::SUCCESS;
    }

    private function statusFor(int $daysAgo): OrderStatus
    {
        if (mt_rand(1, 100) <= 6) {
            return OrderStatus::Cancelled;
        }

        return match (true) {
            $daysAgo > 5 => OrderStatus::Delivered,
            $daysAgo > 2 => collect([OrderStatus::Shipped, OrderStatus::Delivered])->random(),
            $daysAgo > 0 => collect([OrderStatus::Confirmed, OrderStatus::Processing, OrderStatus::Shipped])->random(),
            default => collect([OrderStatus::Pending, OrderStatus::Pending, OrderStatus::Confirmed])->random(),
        };
    }
}
