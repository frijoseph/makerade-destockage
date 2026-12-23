<?php

namespace App\Http\Controllers;

use App\Models\AbandonedCart;
use App\Models\Customer;
use App\Support\CartResolver;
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
}
