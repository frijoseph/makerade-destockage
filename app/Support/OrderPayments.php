<?php

namespace App\Support;

use App\Models\Order;
use App\Models\OrderPayment;
use App\Models\Setting;
use App\Models\User;
use App\PaymentProofStatus;
use App\PaymentStatus;
use DomainException;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;

/**
 * Payments declared by customers (transfer reference + optional screenshot) and their verification by the manager.
 */
class OrderPayments
{
    /**
     * Records a payment declared by the customer, waiting for the manager's check.
     *
     * @param  array{reference: string, amount: float|int|string, sender_phone?: string|null}  $data
     *
     * @throws DomainException when the order cannot receive a payment or too many declarations are waiting
     */
    public static function declare(Order $order, array $data, ?UploadedFile $proof = null): OrderPayment
    {
        if (! $order->acceptsPayment()) {
            throw new DomainException('Cette commande n’attend plus de paiement.');
        }

        $waiting = $order->payments()->where('status', PaymentProofStatus::Pending)->count();

        if ($waiting >= max(1, (int) Setting::get('payment_proof_max_per_order'))) {
            throw new DomainException('Vos preuves de paiement sont en cours de vérification. Merci de patienter.');
        }

        return $order->payments()->create([
            'method' => $order->payment_method,
            'amount' => min((float) $data['amount'], max((float) $order->total, 0)),
            'reference' => trim($data['reference']),
            'sender_phone' => ($data['sender_phone'] ?? null) ?: null,
            'proof_path' => $proof?->store('payment-proofs', 'local'),
            'status' => PaymentProofStatus::Pending,
        ]);
    }

    /**
     * Confirms (whole or part of the declared amount) or rejects a declared payment, then updates the order's payment state.
     */
    public static function review(OrderPayment $payment, bool $confirm, ?float $amount, ?string $note, ?User $by): OrderPayment
    {
        return DB::transaction(function () use ($payment, $confirm, $amount, $note, $by): OrderPayment {
            $order = Order::query()->lockForUpdate()->findOrFail($payment->order_id);
            $payment = OrderPayment::query()->lockForUpdate()->findOrFail($payment->id);

            $payment->update([
                'status' => $confirm ? PaymentProofStatus::Confirmed : PaymentProofStatus::Rejected,
                'confirmed_amount' => $confirm ? max(0, min($amount ?? (float) $payment->amount, (float) $payment->amount)) : null,
                'review_note' => $note !== null && trim($note) !== '' ? trim($note) : null,
                'reviewed_by' => $by?->id,
                'reviewed_at' => now(),
            ]);

            static::recalculate($order);

            return $payment->refresh();
        });
    }

    /**
     * Order paid amount = sum of the confirmed payments; the state follows (unpaid, partial, paid). A refunded order stays refunded.
     */
    public static function recalculate(Order $order): Order
    {
        $paid = (float) $order->payments()->where('status', PaymentProofStatus::Confirmed)->sum('confirmed_amount');

        $order->amount_paid = min($paid, (float) $order->total);

        if ($order->payment_status !== PaymentStatus::Refunded) {
            $order->payment_status = $paid + 0.005 >= (float) $order->total && $paid > 0
                ? PaymentStatus::Paid
                : ($paid > 0 ? PaymentStatus::Partial : PaymentStatus::Unpaid);
            $order->paid_at = $order->payment_status === PaymentStatus::Paid ? ($order->paid_at ?? now()) : null;
        }

        $order->save();

        return $order;
    }
}
