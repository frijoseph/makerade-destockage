<?php

namespace App\Support;

use App\Models\Order;
use App\Models\Setting;

/**
 * WhatsApp click-to-chat links (wa.me) toward the shop: a product question (name, price, photo, link)
 * or the details of an order. Message templates come from the shop settings.
 */
class WhatsApp
{
    public static function number(): ?string
    {
        $number = preg_replace('/\D/', '', (string) Setting::get('whatsapp_number'));

        return $number !== '' ? $number : null;
    }

    public static function url(string $text): ?string
    {
        $number = self::number();

        return $number ? 'https://wa.me/'.$number.'?text='.rawurlencode($text) : null;
    }

    /**
     * @param  array<string, string>  $values  placeholder => value
     */
    public static function fill(string $template, array $values): string
    {
        return strtr(Setting::interpolate($template), collect($values)->mapWithKeys(fn (string $value, string $key): array => ['{'.$key.'}' => $value])->all());
    }

    /**
     * Public configuration for the scripts (contact page, chat): number and product message template.
     *
     * @return array{number: string, productMessage: string}|null
     */
    public static function config(): ?array
    {
        if (! self::number() || ! Setting::get('whatsapp_product_enabled')) {
            return null;
        }

        return ['number' => self::number(), 'productMessage' => Setting::interpolate((string) Setting::get('whatsapp_product_message'))];
    }

    /**
     * @return list<array{slug: string, name: string, price: string, image: string|null, url: string}>
     */
    public static function productChoices(): array
    {
        return collect(Catalog::products())->map(fn (array $product): array => [
            'slug' => $product['slug'],
            'name' => trim($product['name'].' '.($product['variant'] ?? '')),
            'price' => ! empty($product['price_from']) ? 'Dès '.Money::format($product['price_from']) : Money::format($product['price']),
            'image' => ! empty($product['image']) ? self::absolute((string) $product['image']) : null,
            'url' => route('product', $product['slug']),
        ])->values()->all();
    }

    public static function orderUrl(Order $order): ?string
    {
        if (! Setting::get('whatsapp_order_enabled')) {
            return null;
        }

        $order->loadMissing('items');

        return self::url(self::fill((string) Setting::get('whatsapp_order_message'), [
            'number' => $order->number,
            'items' => $order->items->map(fn ($item): string => "- {$item->quantity} × {$item->product_name} : ".Money::format($item->line_total))->implode("\n"),
            'shipping' => (float) $order->shipping_fee ? Money::format($order->shipping_fee) : 'gratuite',
            'total' => Money::format($order->total),
            'payment' => $order->payment_method->label(),
            'name' => (string) $order->shipping_name,
            'phone' => (string) $order->shipping_phone,
            'address' => collect([$order->shipping_address, $order->shipping_city])->filter()->implode(', '),
        ]));
    }

    /**
     * Link to send the payment screenshot for an order to the shop (the customer attaches the image in WhatsApp).
     */
    public static function proofUrl(Order $order): ?string
    {
        if (! Setting::get('payment_proof_enabled') || ! $order->payment_method->isOnline()) {
            return null;
        }

        return self::url(self::fill((string) Setting::get('payment_proof_message'), [
            'number' => $order->number,
            'total' => Money::format($order->total),
            'payment' => $order->payment_method->label(),
            'name' => (string) $order->shipping_name,
            'phone' => (string) $order->shipping_phone,
        ]));
    }

    private static function absolute(string $path): string
    {
        return preg_match('#^https?://#', $path) ? $path : url('/'.ltrim($path, '/'));
    }
}
