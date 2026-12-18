<?php

namespace App\Models;

use Database\Factories\VisitEventFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * One action of a visitor. `subject` holds the product slug, the search words or the clicked item; `value` a quantity or an amount.
 */
#[Fillable(['visit_id', 'type', 'path', 'subject', 'value', 'created_at'])]
class VisitEvent extends Model
{
    /** @use HasFactory<VisitEventFactory> */
    use HasFactory;

    public const UPDATED_AT = null;

    /**
     * What the shop records, with the label shown in the admin. Anything else sent by a browser is ignored.
     *
     * @var array<string, string>
     */
    public const TYPES = [
        'page_view' => 'Page vue',
        'product_view' => 'Fiche produit vue',
        'add_to_cart' => 'Ajout au panier',
        'remove_from_cart' => 'Retrait du panier',
        'begin_checkout' => 'Début de commande',
        'purchase' => 'Commande passée',
        'search' => 'Recherche',
        'coupon' => 'Code promo utilisé',
        'wishlist' => 'Ajout aux favoris',
        'whatsapp' => 'Clic WhatsApp',
        'call' => 'Clic appel',
        'wheel_spin' => 'Roue jouée',
        'newsletter' => 'Inscription newsletter',
        'event_click' => 'Clic sur l’événement',
    ];

    /**
     * Events the browser may report itself (the rest are recorded on the server).
     *
     * @var list<string>
     */
    public const CLIENT_TYPES = ['add_to_cart', 'remove_from_cart', 'begin_checkout', 'search', 'coupon', 'wishlist', 'whatsapp', 'call', 'wheel_spin', 'newsletter', 'event_click'];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return ['created_at' => 'datetime'];
    }

    /**
     * @return BelongsTo<Visit, $this>
     */
    public function visit(): BelongsTo
    {
        return $this->belongsTo(Visit::class);
    }
}
