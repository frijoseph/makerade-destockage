<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable(['audience', 'user_id', 'order_id', 'endpoint_hash', 'endpoint', 'public_key', 'auth_token', 'content_encoding', 'last_used_at'])]
class PushSubscription extends Model
{
    public const AUDIENCE_ADMIN = 'admin';

    public const AUDIENCE_CUSTOMER = 'customer';

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return ['last_used_at' => 'datetime'];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function order(): BelongsTo
    {
        return $this->belongsTo(Order::class);
    }
}
