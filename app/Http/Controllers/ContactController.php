<?php

namespace App\Http\Controllers;

use App\Models\ContactMessage;
use App\Models\Coupon;
use App\Models\Customer;
use App\Models\NewsletterSubscriber;
use App\Models\Order;
use App\Models\Popup;
use App\Models\Setting;
use App\OrderStatus;
use App\Support\Analytics\VisitTracker;
use App\Support\Mail\Notifier;
use App\Support\Money;
use App\Support\Phone;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Storefront forms: contact message, newsletter sign-up and order tracking.
 */
class ContactController extends Controller
{
    public function message(Request $request): JsonResponse
    {
        if ($request->filled('website')) {
            return response()->json(['message' => 'Message envoyé. Nous vous répondons très vite.'], 201);
        }

        $request->merge(['phone' => Phone::normalize($request->input('phone'), $request->input('phone_country'))]);

        $data = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'phone' => ['required', 'string', 'regex:/^\+\d{8,15}$/'],
            'email' => ['nullable', 'email', 'max:255'],
            'subject' => ['nullable', 'string', 'max:255'],
            'message' => ['required', 'string', 'max:5000'],
        ], ['phone.required' => 'Indiquez un numéro de téléphone.', 'phone.regex' => 'Numéro de téléphone invalide.']);

        Notifier::contactReceived(ContactMessage::query()->create($data));

        return response()->json(['message' => 'Message envoyé. Nous vous répondons très vite.'], 201);
    }

    public function subscribe(Request $request): JsonResponse
    {
        if ($request->filled('website')) {
            VisitTracker::event($request, 'newsletter');

            return response()->json(['message' => 'Merci pour votre inscription !', 'code' => null], 201);
        }

        $request->merge(['phone' => Phone::normalize($request->input('phone'), $request->input('phone_country'))]);

        $data = $request->validate([
            'phone' => ['nullable', 'string', 'regex:/^\+\d{8,15}$/', 'required_without:email'],
            'email' => ['nullable', 'email', 'max:255', 'required_without:phone'],
            'popup_id' => ['nullable', 'integer'],
        ], ['phone.required_without' => 'Indiquez votre numéro de téléphone.', 'phone.regex' => 'Numéro de téléphone invalide.', 'email.required_without' => 'Indiquez votre numéro de téléphone.']);

        NewsletterSubscriber::subscribe($data['phone'] ?? null, $data['email'] ?? null);

        $popup = isset($data['popup_id']) ? Popup::query()->live()->where('kind', 'newsletter')->find($data['popup_id']) : null;
        $gift = $popup?->coupon_code ? Coupon::query()->usable()->where('code', Coupon::normalize($popup->coupon_code))->first() : null;
        // with a phone number the gift is a personal code reserved to that number; with an e-mail only, the shared code
        $code = $gift ? ($data['phone'] ?? null ? Coupon::issuePersonal($gift, $data['phone'], (int) Setting::get('wheel_code_days'), 'MERCI')?->code : $gift->code) : null;
        $popup?->increment('clicks');

        VisitTracker::event($request, 'newsletter');

        return response()->json(['message' => 'Merci pour votre inscription !', 'code' => $code], 201);
    }

    /**
     * Order status for a customer who knows both the order number and the phone used.
     */
    public function track(Request $request): JsonResponse
    {
        if (filled($request->input('phone'))) {
            $request->merge(['phone' => Phone::normalize($request->input('phone'), $request->input('phone_country'))]);
        }

        $data = $request->validate([
            'number' => ['nullable', 'string', 'max:20', 'required_without:phone'],
            'phone' => ['nullable', 'string', 'regex:/^\+\d{8,15}$/', 'required_without:number'],
        ], ['phone.regex' => 'Numéro de téléphone invalide.', 'number.required_without' => 'Saisissez votre numéro de commande ou votre téléphone.', 'phone.required_without' => 'Saisissez votre numéro de commande ou votre téléphone.']);

        // the order number, the phone used for the order, or both: only the matching orders are returned, with no address or article detail
        $orders = Order::query()
            ->when(filled($data['number'] ?? null), fn ($query) => $query->where('number', mb_strtoupper(trim($data['number']))))
            ->when(filled($data['phone'] ?? null), fn ($query) => $query->where('shipping_phone', $data['phone']))
            ->latest('placed_at')->limit(10)->get();

        if ($orders->isEmpty()) {
            return response()->json(['message' => 'Aucune commande ne correspond à votre recherche.'], 404);
        }

        $flow = [OrderStatus::Pending, OrderStatus::Confirmed, OrderStatus::Processing, OrderStatus::Shipped, OrderStatus::Delivered];

        $list = $orders->map(function (Order $order) use ($flow): array {
            $reached = array_search($order->status, $flow, true);

            return [
                'number' => $order->number,
                'placed_at' => $order->placed_at->translatedFormat('j F Y'),
                'total' => Money::format($order->total),
                'status' => $order->status->label(),
                'cancelled' => $order->status === OrderStatus::Cancelled,
                'steps' => array_map(fn (OrderStatus $status, int $index): array => [
                    'label' => $status->label(),
                    'state' => $reached === false ? 'todo' : ($index < $reached ? 'done' : ($index === $reached ? 'cur' : 'todo')),
                ], $flow, array_keys($flow)),
                'payment' => [
                    'status' => $order->payment_status->label(),
                    'tone' => $order->payment_status->tone(),
                    'method' => $order->payment_method->label(),
                    'paid' => Money::format($order->amount_paid),
                    'due' => Money::format($order->amountDue()),
                    'owes' => $order->amountDue() > 0,
                    'pay_url' => $order->acceptsPayment() && Setting::get('payment_form_enabled') ? $order->payUrl(60) : null,
                ],
            ];
        })->all();

        return response()->json($list[0] + ['orders' => $list]);
    }
}
