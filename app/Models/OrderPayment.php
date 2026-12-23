<?php

namespace App\Models;

use App\PaymentMethod;
use App\PaymentProofStatus;
use Database\Factories\OrderPaymentFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * A payment declared by a customer for an order (transfer reference, amount, optional screenshot),
 * to be checked and confirmed — in whole or in part — by the shop manager.
 */
#[Fillable(['order_id', 'method', 'amount', 'reference', 'sender_phone', 'proof_path', 'status', 'confirmed_amount', 'review_note', 'reviewed_by', 'reviewed_at'])]
class OrderPayment extends Model
{
    /** @use HasFactory<OrderPaymentFactory> */
    use HasFactory;

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'method' => PaymentMethod::class,
            'status' => PaymentProofStatus::class,
            'amount' => 'decimal:2',
            'confirmed_amount' => 'decimal:2',
            'reviewed_at' => 'datetime',
        ];
    }

    /**
     * @return BelongsTo<Order, $this>
     */
    public function order(): BelongsTo
    {
        return $this->belongsTo(Order::class);
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function reviewer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'reviewed_by');
    }
}
