<?php

namespace App\Models;

use Database\Factories\VisitFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * A browsing session on the shop, anonymous (no IP address, no personal data).
 */
#[Fillable([
    'visitor_key', 'is_returning', 'started_at', 'last_seen_at', 'landing_path', 'referrer_host', 'source', 'utm_source', 'utm_medium', 'utm_campaign',
    'device', 'browser', 'os', 'country', 'city', 'region', 'pages_count', 'events_count', 'order_id', 'order_total',
])]
class Visit extends Model
{
    /** @use HasFactory<VisitFactory> */
    use HasFactory;

    public const SOURCES = ['direct' => 'Accès direct', 'search' => 'Moteurs de recherche', 'social' => 'Réseaux sociaux', 'email' => 'E-mail / WhatsApp', 'campaign' => 'Campagne', 'other' => 'Autres sites'];

    public const DEVICES = ['mobile' => 'Mobile', 'tablet' => 'Tablette', 'desktop' => 'Ordinateur'];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'is_returning' => 'boolean',
            'started_at' => 'datetime',
            'last_seen_at' => 'datetime',
            'order_total' => 'decimal:2',
        ];
    }

    /**
     * @return HasMany<VisitEvent, $this>
     */
    public function events(): HasMany
    {
        return $this->hasMany(VisitEvent::class);
    }

    /**
     * @return BelongsTo<Order, $this>
     */
    public function order(): BelongsTo
    {
        return $this->belongsTo(Order::class);
    }
}
