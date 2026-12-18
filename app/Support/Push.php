<?php

namespace App\Support;

use App\Models\Order;
use App\Models\OrderPayment;
use App\Models\PushSubscription;
use App\Models\Setting;
use App\PaymentProofStatus;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Log;
use Minishlink\WebPush\Subscription;
use Minishlink\WebPush\VAPID;
use Minishlink\WebPush\WebPush;
use Throwable;

/**
 * Web Push notifications (order placed, order status changed), delivered even when the site is closed
 * or the app is not installed. The VAPID key pair is generated once and kept in storage, never in the code.
 */
class Push
{
    /**
     * @return array{publicKey: string, privateKey: string}
     */
    public static function keys(): array
    {
        $path = storage_path('app/vapid.json');

        if (! File::exists($path)) {
            File::put($path, json_encode(self::createKeys()), LOCK_EX);
            @chmod($path, 0600);
        }

        return json_decode(File::get($path), true);
    }

    /**
     * Generates the P-256 VAPID pair. Windows builds of PHP ship openssl.cnf next to the binary without
     * always pointing OpenSSL to it, so it is passed explicitly when it exists.
     *
     * @return array{publicKey: string, privateKey: string}
     */
    private static function createKeys(): array
    {
        $options = ['curve_name' => 'prime256v1', 'private_key_type' => OPENSSL_KEYTYPE_EC];
        $config = dirname(PHP_BINARY).DIRECTORY_SEPARATOR.'extras'.DIRECTORY_SEPARATOR.'ssl'.DIRECTORY_SEPARATOR.'openssl.cnf';

        if (! getenv('OPENSSL_CONF') && is_file($config)) {
            $options['config'] = $config;
        }

        $key = openssl_pkey_new($options);
        $ec = $key ? (openssl_pkey_get_details($key)['ec'] ?? null) : null;

        if (! $ec) {
            return VAPID::createVapidKeys();
        }

        $encode = fn (string $binary): string => rtrim(strtr(base64_encode($binary), '+/', '-_'), '=');

        return [
            'publicKey' => $encode("\x04".str_pad($ec['x'], 32, "\0", STR_PAD_LEFT).str_pad($ec['y'], 32, "\0", STR_PAD_LEFT)),
            'privateKey' => $encode(str_pad($ec['d'], 32, "\0", STR_PAD_LEFT)),
        ];
    }

    public static function enabled(): bool
    {
        return (bool) Setting::get('push_enabled') && extension_loaded('openssl');
    }

    public static function publicKey(): string
    {
        return self::keys()['publicKey'];
    }

    public static function orderPlaced(Order $order): void
    {
        if (! self::enabled()) {
            return;
        }

        $shop = app(ShopSettings::class);

        if (Setting::get('push_admin_new_order')) {
            self::send(
                PushSubscription::query()->where('audience', PushSubscription::AUDIENCE_ADMIN)->get(),
                self::message(
                    Setting::interpolate((string) Setting::get('push_admin_title')).' '.$order->number,
                    $shop->money($order->total).' · '.($order->shipping_name ?: 'Client').($order->shipping_city ? ' · '.$order->shipping_city : ''),
                    route('admin.orders.show', $order),
                    'order-admin-'.$order->id,
                ),
            );
        }
    }

    /**
     * Alerts the team that a payment proof is waiting for a check.
     */
    public static function paymentProofReceived(Order $order, OrderPayment $payment): void
    {
        if (! self::enabled() || ! Setting::get('push_admin_payment_proof')) {
            return;
        }

        self::send(
            PushSubscription::query()->where('audience', PushSubscription::AUDIENCE_ADMIN)->get(),
            self::message(
                'Preuve de paiement '.$order->number,
                app(ShopSettings::class)->money($payment->amount).' · '.$payment->method->label().' · réf. '.$payment->reference,
                route('admin.orders.show', $order),
                'proof-admin-'.$payment->id,
            ),
        );
    }

    public static function orderConfirmedToCustomer(Order $order): void
    {
        if (! self::enabled() || ! Setting::get('push_customer_order')) {
            return;
        }

        self::send(
            PushSubscription::query()->where('order_id', $order->id)->get(),
            self::message(
                self::fill((string) Setting::get('push_customer_title'), $order),
                self::fill((string) Setting::get('push_customer_body'), $order),
                route('track'),
                'order-'.$order->id,
            ),
        );
    }

    /**
     * Tells the customer (on the device that opted in for this order) what happened to his payment proof.
     */
    public static function paymentReviewed(Order $order, OrderPayment $payment): void
    {
        if (! self::enabled() || ! Setting::get('push_customer_payment')) {
            return;
        }

        $confirmed = $payment->status === PaymentProofStatus::Confirmed;
        $shop = app(ShopSettings::class);

        self::send(
            PushSubscription::query()->where('order_id', $order->id)->get(),
            self::message(
                $confirmed ? 'Paiement reçu — '.$order->number : 'Paiement non validé — '.$order->number,
                strtr(self::fill((string) Setting::get($confirmed ? 'push_customer_payment_confirmed' : 'push_customer_payment_rejected'), $order), [
                    '{amount}' => $shop->money($payment->confirmed_amount ?? 0),
                    '{due}' => $shop->money($order->amountDue()),
                    '{note}' => (string) $payment->review_note,
                ]),
                $confirmed && $order->amountDue() <= 0 ? route('track') : $order->payUrl(60 * 24 * 7),
                'pay-'.$order->id,
            ),
        );
    }

    public static function orderStatusChanged(Order $order): void
    {
        if (! self::enabled() || ! Setting::get('push_customer_status')) {
            return;
        }

        self::send(
            PushSubscription::query()->where('order_id', $order->id)->get(),
            self::message(
                self::fill((string) Setting::get('push_customer_status_title'), $order),
                self::fill((string) Setting::get('push_customer_status_body'), $order),
                route('track'),
                'order-'.$order->id,
            ),
        );
    }

    /**
     * @return array{title: string, body: string, url: string, tag: string, icon: string}
     */
    public static function message(string $title, string $body, string $url, string $tag): array
    {
        return ['title' => $title, 'body' => $body, 'url' => $url, 'tag' => $tag, 'icon' => route('pwa.icon', ['size' => 192])];
    }

    /**
     * @param  iterable<PushSubscription>  $subscriptions
     * @param  array<string, string>  $message
     */
    public static function send(iterable $subscriptions, array $message): void
    {
        $subscriptions = collect($subscriptions);

        if ($subscriptions->isEmpty()) {
            return;
        }

        // sent after the response (see Notifier::send): the visitor never waits for the push service
        $deliver = function () use ($subscriptions, $message): void {
            try {
                $keys = self::keys();
                $webPush = new WebPush(['VAPID' => [
                    'subject' => config('app.url'),
                    'publicKey' => $keys['publicKey'],
                    'privateKey' => $keys['privateKey'],
                ]], ['TTL' => 86400, 'urgency' => 'high']);

                foreach ($subscriptions as $subscription) {
                    $webPush->queueNotification(Subscription::create([
                        'endpoint' => $subscription->endpoint,
                        'publicKey' => $subscription->public_key,
                        'authToken' => $subscription->auth_token,
                        'contentEncoding' => $subscription->content_encoding,
                    ]), json_encode($message, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
                }

                foreach ($webPush->flush() as $report) {
                    $hash = hash('sha256', $report->getEndpoint());

                    if ($report->isSuccess()) {
                        PushSubscription::query()->where('endpoint_hash', $hash)->update(['last_used_at' => now()]);
                    } elseif ($report->isSubscriptionExpired()) {
                        PushSubscription::query()->where('endpoint_hash', $hash)->delete();
                    } else {
                        Log::warning('Notification push non envoyée : '.$report->getReason());
                    }
                }
            } catch (Throwable $exception) {
                Log::warning('Notification push impossible : '.$exception->getMessage());
            }
        };

        app()->runningInConsole() ? $deliver() : defer($deliver);
    }

    private static function fill(string $text, Order $order): string
    {
        $shop = app(ShopSettings::class);

        return strtr(Setting::interpolate($text), [
            '{number}' => $order->number,
            '{total}' => $shop->money($order->total),
            '{status}' => $order->status->label(),
            '{name}' => (string) ($order->shipping_name ?: 'cher client'),
        ]);
    }
}
