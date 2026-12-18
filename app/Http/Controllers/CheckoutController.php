<?php

namespace App\Http\Controllers;

use App\Http\Requests\CheckoutRequest;
use App\Models\Customer;
use App\Models\Order;
use App\Models\Setting;
use App\OrderChannel;
use App\PaymentMethod;
use App\Support\Analytics\VisitTracker;
use App\Support\CartResolver;
use App\Support\Mail\Notifier;
use App\Support\OrderPlacement;
use App\Support\Push;
use App\Support\WhatsApp;
use DomainException;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\URL;
use Illuminate\View\View;

class CheckoutController extends Controller
{
    /**
     * Turns the browser cart ({slug: quantity}) into an order. Prices, promotions and shipping are recomputed server-side.
     */
    public function store(CheckoutRequest $request): JsonResponse
    {
        $data = $request->validated();
        $lines = CartResolver::lines($data['items']);

        if ($lines === null) {
            return response()->json(['message' => 'Un des produits du panier n’est plus disponible. Actualisez la page.'], 422);
        }

        // the same cart from the same phone sent twice (double tap, slow network) gives one order, not two
        $fingerprint = sha1(Customer::normalizePhone((string) $request->input('phone'), $request->input('phone_country')).'|'.json_encode(collect($lines)->sortKeys()->all()).'|'.($data['coupon_code'] ?? '').'|'.$data['payment_method'].'|'.mb_strtolower(trim((string) ($data['city'] ?? '').($data['address'] ?? ''))));

        if ($done = Cache::get('checkout-done:'.$fingerprint)) {
            if ($existing = Order::query()->where('number', $done)->first()) {
                return $this->created($existing);
            }
        }

        $lock = Cache::lock('checkout:'.$fingerprint, 20);

        if (! $lock->get()) {
            return response()->json(['message' => 'Votre commande est en cours de validation, patientez quelques secondes.'], 409);
        }

        try {
            $order = OrderPlacement::place(
                $request->only(['name', 'phone', 'email', 'city', 'address']),
                $lines,
                OrderChannel::Web,
                PaymentMethod::from($data['payment_method']),
                $data['notes'] ?? null,
                couponCode: $data['coupon_code'] ?? null,
                account: $request->user(),
            );
        } catch (DomainException $exception) {
            return response()->json(['message' => $exception->getMessage()], 422);
        } finally {
            $lock->release();
        }

        Cache::put('checkout-done:'.$fingerprint, $order->number, now()->addMinutes(2));

        VisitTracker::purchase($request, $order);

        Notifier::orderPlaced($order);
        Push::orderPlaced($order);

        return $this->created($order);
    }

    private function created(Order $order): JsonResponse
    {
        return response()->json([
            'number' => $order->number,
            'total' => (float) $order->total,
            'whatsapp' => WhatsApp::orderUrl($order),
            'redirect' => URL::temporarySignedRoute('checkout.show', now()->addDays(7), ['order' => $order->number]),
        ], 201);
    }

    /**
     * Order confirmation page; the signed URL keeps other customers' orders private.
     */
    public function show(Order $order): View
    {
        return view('pages.order-confirmation', [
            'order' => $order->load('items'),
            'whatsappUrl' => WhatsApp::orderUrl($order),
            'proofUrl' => WhatsApp::proofUrl($order),
            'pushUrl' => Push::enabled() && Setting::get('push_customer_order') ? URL::temporarySignedRoute('push.customer', now()->addDays(7), ['order' => $order->number]) : null,
            'receiptUrl' => URL::temporarySignedRoute('checkout.receipt', now()->addHour(), ['order' => $order->number]),
        ]);
    }

    /**
     * Printable receipt for the customer (same signed-link protection as the confirmation page).
     */
    public function receipt(Order $order): View
    {
        return view('documents.order', [
            'order' => $order->load(['customer', 'items']),
            'mode' => 'receipt',
            'auto' => request()->boolean('auto'),
            'back' => null,
            'switch' => [],
        ]);
    }
}
