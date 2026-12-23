<?php

namespace App\Models;

use Database\Factories\CampaignFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

#[Fillable(['subject', 'body', 'button_label', 'url', 'audience', 'audience_days', 'customer_ids', 'channels', 'status', 'scheduled_at', 'sent_at', 'recipients_count', 'delivered', 'user_id'])]
class Campaign extends Model
{
    /** @use HasFactory<CampaignFactory> */
    use HasFactory;

    public const CHANNELS = ['mail' => 'E-mail', 'inbox' => 'Espace client', 'push' => 'Notification push'];

    public const AUDIENCES = [
        'all' => 'Tous les clients',
        'with_orders' => 'Clients ayant déjà commandé',
        'no_orders' => 'Clients sans commande',
        'inactive' => 'Clients inactifs depuis X jours',
        'selected' => 'Clients choisis',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'customer_ids' => 'array',
            'channels' => 'array',
            'delivered' => 'array',
            'scheduled_at' => 'datetime',
            'sent_at' => 'datetime',
        ];
    }

    /**
     * @return HasMany<InboxMessage, $this>
     */
    public function inboxMessages(): HasMany
    {
        return $this->hasMany(InboxMessage::class);
    }
}
