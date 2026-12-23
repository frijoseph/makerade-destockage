<?php

namespace App\Http\Controllers;

use App\Models\AbandonedCart;
use App\Models\Customer;
use App\Support\CartResolver;
use App\Support\Phone;
use DomainException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Remembers the cart of a signed-in customer so that a reminder can be sent if the order is never placed.
 */
class CartSyncController extends Controller
{
    public function __invoke(Request $request): JsonResponse
    {
        $data = $request->validate([
            'items' => ['present', 'array', 'max:50'],
            'items.*' => ['integer', 'min:1', 'max:99'],
        ]);

        $customer = Customer::query()->where('user_id', $request->user()->id)->latest('updated_at')->first();

        if (! $customer) {
            return response()->json(['stored' => false]);
        }

        if ($data['items'] === []) {
            AbandonedCart::query()->where('customer_id', $customer->id)->delete();

            return response()->json(['stored' => false]);
        }

        try {
            $subtotal = CartResolver::subtotal($data['items']);
        } catch (DomainException) {
            return response()->json(['stored' => false]);
        }

        $cart = AbandonedCart::query()->updateOrCreate(['customer_id' => $customer->id], ['items' => $data['items'], 'subtotal' => $subtotal]);

        // a changed cart can be reminded again
        if ($cart->wasChanged('items')) {
            $cart->update(['reminded_at' => null]);
        }

        return response()->json(['stored' => true]);
    }

    /**
     * Cart of a visitor without account who typed a phone number at checkout: kept so the shop can follow up.
     * A known customer's cart goes to the customer; otherwise it is kept under the phone number.
     */
    public function guest(Request $request): JsonResponse
    {
        $request->merge(['phone' => Phone::normalize($request->input('phone'), $request->input('phone_country'))]);

        $data = $request->validate([
            'phone' => ['required', 'string', 'regex:/^\+\d{8,15}$/'],
            'name' => ['nullable', 'string', 'max:120'],
            'email' => ['nullable', 'email', 'max:190'],
            'items' => ['required', 'array', 'min:1', 'max:50'],
            'items.*' => ['integer', 'min:1', 'max:99'],
        ]);

        try {
            $subtotal = CartResolver::subtotal($data['items']);
        } catch (DomainException) {
            return response()->json(['stored' => false]);
        }

        $customer = Customer::query()->where('phone', $data['phone'])->first();
        $key = $customer ? ['customer_id' => $customer->id] : ['phone' => $data['phone']];

        $cart = AbandonedCart::query()->updateOrCreate($key, ['items' => $data['items'], 'subtotal' => $subtotal] + ($customer ? [] : ['name' => $data['name'] ?? null, 'email' => $data['email'] ?? null, 'phone' => $data['phone']]));

        if ($cart->wasChanged('items')) {
            $cart->update(['reminded_at' => null]);
        }

        return response()->json(['stored' => true]);
    }
}
