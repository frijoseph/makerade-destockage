<?php

namespace App\Http\Controllers;

use App\Models\Order;
use App\Models\Setting;
use App\Support\Mail\Notifier;
use App\Support\OrderPayments;
use App\Support\Push;
use DomainException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/**
 * Payment page of an order (reached from a signed link): merchant number, instructions and the form
 * where the customer declares his transfer and sends the proof.
 */
class PaymentController extends Controller
{
    public function show(Order $order): View
    {
        return view('pages.order-payment', ['order' => $order->load('payments')]);
    }

    public function store(Request $request, Order $order): RedirectResponse
    {
        abort_unless(Setting::get('payment_form_enabled'), 404);

        $data = $request->validate([
            'reference' => ['required', 'string', 'min:4', 'max:80'],
            'amount' => ['required', 'numeric', 'min:1'],
            'sender_phone' => ['nullable', 'string', 'max:30'],
            'proof' => [Setting::get('payment_proof_image_required') ? 'required' : 'nullable', 'image', 'mimes:jpg,jpeg,png,webp', 'max:5120'],
        ], [
            'reference.required' => 'Indiquez le numéro de la transaction reçu par SMS.',
            'reference.min' => 'Le numéro de transaction est trop court.',
            'amount.required' => 'Indiquez le montant que vous avez envoyé.',
            'proof.required' => 'Joignez la capture d’écran de votre paiement.',
            'proof.image' => 'La preuve doit être une image (jpg, png ou webp).',
            'proof.mimes' => 'La preuve doit être une image (jpg, png ou webp).',
        ]);

        try {
            $payment = OrderPayments::declare($order, $data, $request->file('proof'));
        } catch (DomainException $exception) {
            return back()->withErrors(['reference' => $exception->getMessage()])->withInput();
        }

        Notifier::paymentProofReceived($order, $payment);
        Push::paymentProofReceived($order, $payment);

        return back()->with('status', (string) Setting::get('payment_form_done'));
    }
}
