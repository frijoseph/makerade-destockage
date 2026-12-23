<?php

namespace App\Support\Messaging;

use App\Models\AbandonedCart;
use App\Models\Automation;
use App\Models\Customer;
use App\Models\Order;
use App\Models\Product;
use App\Models\Setting;
use App\OrderStatus;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * Looks for the customers each enabled automation applies to and sends them its message, once per event.
 * Nothing is sent at night (21 h – 8 h) and a customer gets at most one automatic message per day.
 */
class AutomationRunner
{
    /**
     * @return array<string, int> messages sent per automation
     */
    public static function run(): array
    {
        $sent = [];

        if (now()->hour >= 21 || now()->hour < 8) {
            return $sent;
        }

        foreach (Automation::ensureAll() as $automation) {
            if (! $automation->is_enabled || $automation->channels === []) {
                continue;
            }

            $sent[$automation->key] = 0;

            if ($automation->key === 'abandoned_cart') {
                $sent[$automation->key] += self::remindGuests($automation);
            }

            foreach (self::candidates($automation) as [$customer, $subjectId, $context]) {
                if (self::alreadyHandled($automation->key, $customer, $subjectId) || self::contactedToday($customer)) {
                    continue;
                }

                self::send($automation, $customer, $context);
                DB::table('automation_logs')->insert(['automation_key' => $automation->key, 'customer_id' => $customer->id, 'subject_id' => $subjectId, 'sent_at' => now()]);
                $sent[$automation->key]++;
            }
        }

        return $sent;
    }

    /**
     * @return iterable<array{0: Customer, 1: int, 2: array<string, string>}>
     */
    private static function candidates(Automation $automation): iterable
    {
        $delay = max(0, $automation->delay);

        switch ($automation->key) {
            case 'welcome':
                foreach (Customer::query()->whereBetween('created_at', [now()->subDays(7), now()->subHours($delay)])->limit(200)->get() as $customer) {
                    yield [$customer, 0, []];
                }
                break;

            case 'abandoned_cart':
                $carts = AbandonedCart::query()->with('customer')->whereNull('reminded_at')->whereBetween('updated_at', [now()->subDays(7), now()->subHours($delay)])->limit(200)->get();

                foreach ($carts as $cart) {
                    if ($cart->customer && ! $cart->customer->orders()->where('placed_at', '>=', $cart->updated_at)->exists()) {
                        yield [$cart->customer, $cart->id, ['panier' => self::cartLines($cart)]];
                        $cart->update(['reminded_at' => now()]);
                    }
                }
                break;

            case 'pending_order':
                foreach (Order::query()->with('customer')->where('status', OrderStatus::Pending)->whereBetween('placed_at', [now()->subDays(7), now()->subHours($delay)])->limit(200)->get() as $order) {
                    if ($order->customer) {
                        yield [$order->customer, $order->id, ['commande' => $order->number]];
                    }
                }
                break;

            case 'after_delivery':
                foreach (Order::query()->with('customer')->where('status', OrderStatus::Delivered)->whereBetween('delivered_at', [now()->subDays(14), now()->subHours($delay)])->limit(200)->get() as $order) {
                    if ($order->customer) {
                        yield [$order->customer, $order->id, ['commande' => $order->number]];
                    }
                }
                break;

            case 'reactivation':
                $billable = array_map(fn (OrderStatus $status): string => $status->value, OrderStatus::billable());
                $quarter = now()->year * 10 + intdiv(now()->dayOfYear - 1, 90);
                $customers = Customer::query()->whereHas('orders', fn (Builder $orders) => $orders->whereIn('status', $billable))
                    ->whereDoesntHave('orders', fn (Builder $orders) => $orders->where('placed_at', '>=', now()->subDays(max(1, $delay)))->whereIn('status', $billable))
                    ->limit(200)->get();

                foreach ($customers as $customer) {
                    yield [$customer, $quarter, []];
                }
                break;

            case 'anniversary':
                $first = Order::query()->select('customer_id', DB::raw('MIN(placed_at) as first_at'))->groupBy('customer_id')->get();

                foreach ($first as $row) {
                    $date = Carbon::parse($row->first_at);

                    if ($date->year < now()->year && $date->month === now()->month && $date->day === now()->day && ($customer = Customer::query()->find($row->customer_id))) {
                        yield [$customer, now()->year, []];
                    }
                }
                break;
        }
    }

    /**
     * @param  array<string, string>  $context
     * @param  list<string>|null  $onlyChannels
     */
    private static function send(Automation $automation, Customer $customer, array $context, ?array $onlyChannels = null): void
    {
        $code = trim((string) $automation->coupon_code);
        $values = [
            '{prenom}' => explode(' ', trim($customer->name))[0],
            '{boutique}' => (string) Setting::get('shop_name', config('app.name')),
            '{commande}' => $context['commande'] ?? '',
            '{panier}' => $context['panier'] ?? '',
            '{code}' => $code !== '' ? 'Votre code promo : '.$code : '',
        ];

        $replace = fn (string $text): string => trim(preg_replace("/\n{3,}/", "\n\n", strtr($text, $values)) ?? $text);

        CustomerMessenger::deliverMessage($customer, $replace($automation->subject), $replace($automation->body), $automation->button_label, $automation->url, $onlyChannels ?? (array) $automation->channels);
    }

    /**
     * Visitors without account who left an e-mail address at checkout: they only get the e-mail channel.
     */
    private static function remindGuests(Automation $automation): int
    {
        if (! in_array('mail', (array) $automation->channels, true)) {
            return 0;
        }

        $count = 0;
        $carts = AbandonedCart::query()->whereNull('customer_id')->whereNotNull('email')->whereNull('reminded_at')
            ->whereBetween('updated_at', [now()->subDays(7), now()->subHours(max(0, $automation->delay))])->limit(200)->get();

        foreach ($carts as $cart) {
            $guest = new Customer(['name' => $cart->name ?: 'cliente', 'email' => $cart->email, 'phone' => $cart->phone]);
            self::send($automation, $guest, ['panier' => self::cartLines($cart)], ['mail']);
            $cart->update(['reminded_at' => now()]);
            $count++;
        }

        return $count;
    }

    private static function cartLines(AbandonedCart $cart): string
    {
        $names = Product::query()->whereIn('slug', array_map(fn ($key): string => explode('~', (string) $key, 2)[0], array_keys((array) $cart->items)))->pluck('name', 'slug');

        return collect((array) $cart->items)->map(function ($quantity, $key) use ($names): ?string {
            $name = $names[explode('~', (string) $key, 2)[0]] ?? null;

            return $name ? '• '.$quantity.' × '.$name : null;
        })->filter()->implode("\n");
    }

    private static function alreadyHandled(string $key, Customer $customer, int $subjectId): bool
    {
        return DB::table('automation_logs')->where('automation_key', $key)->where('customer_id', $customer->id)->where('subject_id', $subjectId)->exists();
    }

    private static function contactedToday(Customer $customer): bool
    {
        return DB::table('automation_logs')->where('customer_id', $customer->id)->where('sent_at', '>=', now()->startOfDay())->exists();
    }
}
