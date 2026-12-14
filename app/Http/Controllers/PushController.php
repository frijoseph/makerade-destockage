<?php

namespace App\Http\Controllers;

use App\Models\Order;
use App\Models\PushSubscription;
use App\Support\Push;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class PushController extends Controller
{
    public function key(): JsonResponse
    {
        abort_unless(Push::enabled(), 404);

        return response()->json(['key' => Push::publicKey()]);
    }

    /**
     * A customer subscribes from the confirmation page: the subscription is tied to that order only.
     */
    public function subscribeCustomer(Request $request, Order $order): JsonResponse
    {
        abort_unless(Push::enabled(), 404);
        $data = $this->validated($request);

        $this->store($data, PushSubscription::AUDIENCE_CUSTOMER, null, $order->id);
        Push::orderConfirmedToCustomer($order);

        return response()->json(['ok' => true]);
    }

    public function subscribeAdmin(Request $request): JsonResponse
    {
        abort_unless(Push::enabled(), 404);
        $this->store($this->validated($request), PushSubscription::AUDIENCE_ADMIN, $request->user()->id, null);

        return response()->json(['ok' => true]);
    }

    public function unsubscribe(Request $request): JsonResponse
    {
        $endpoint = $request->validate(['endpoint' => ['required', 'string', 'max:2000']])['endpoint'];
        PushSubscription::query()->where('endpoint_hash', hash('sha256', $endpoint))->delete();

        return response()->json(['ok' => true]);
    }

    public function test(Request $request): JsonResponse
    {
        abort_unless(Push::enabled(), 404);

        Push::send(
            PushSubscription::query()->where('audience', PushSubscription::AUDIENCE_ADMIN)->where('user_id', $request->user()->id)->get(),
            Push::message('Notifications actives ✅', 'Vous recevrez ici chaque nouvelle commande.', route('admin.orders.index'), 'push-test'),
        );

        return response()->json(['ok' => true]);
    }

    /**
     * @return array{endpoint: string, keys: array{p256dh: string, auth: string}, contentEncoding?: string}
     */
    private function validated(Request $request): array
    {
        return $request->validate([
            'endpoint' => ['required', 'url:https', 'max:2000'],
            'keys.p256dh' => ['required', 'string', 'max:255'],
            'keys.auth' => ['required', 'string', 'max:255'],
            'contentEncoding' => ['nullable', 'in:aes128gcm,aesgcm'],
        ]);
    }

    /**
     * @param  array{endpoint: string, keys: array{p256dh: string, auth: string}, contentEncoding?: string}  $data
     */
    private function store(array $data, string $audience, ?int $userId, ?int $orderId): void
    {
        PushSubscription::query()->updateOrCreate(
            ['endpoint_hash' => hash('sha256', $data['endpoint'])],
            [
                'audience' => $audience, 'user_id' => $userId, 'order_id' => $orderId,
                'endpoint' => $data['endpoint'], 'public_key' => $data['keys']['p256dh'], 'auth_token' => $data['keys']['auth'],
                'content_encoding' => $data['contentEncoding'] ?? 'aes128gcm',
            ],
        );
    }
}
