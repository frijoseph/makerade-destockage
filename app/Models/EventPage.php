<?php

namespace App\Models;

use Database\Factories\EventPageFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

/**
 * A themed offers page (Black Friday, Noël, offre de l'année…) with its own menu link, colours, timer and offers.
 * Each offer is {id, title, items: [{slug, qty}], offer_price, old_price, badge, is_active}.
 */
#[Fillable([
    'name', 'slug', 'title', 'subtitle', 'intro', 'badge', 'countdown_label', 'bg_color', 'text_color', 'accent_color', 'ribbon_color', 'effect', 'pattern',
    'is_active', 'show_in_menu', 'position', 'starts_at', 'ends_at', 'offers',
])]
class EventPage extends Model
{
    /** @use HasFactory<EventPageFactory> */
    use HasFactory;

    public const EFFECTS = ['none' => 'Aucun', 'blink' => 'Clignotant', 'pulse' => 'Pulsation', 'shine' => 'Reflet brillant', 'rainbow' => 'Couleurs qui défilent'];

    public const PATTERNS = ['none' => 'Aucun', 'gingham' => 'Vichy (carreaux)', 'wicker' => 'Osier (panier)', 'dots' => 'Pois'];

    /**
     * « Du lundi 25 au samedi 31 octobre 2026 », built from the start and end dates.
     */
    public function periodLabel(): string
    {
        $start = $this->starts_at?->copy()->locale('fr');
        $end = $this->ends_at?->copy()->locale('fr');

        if ($start && $end) {
            $sameMonth = $start->isSameMonth($end);

            return 'Du '.$start->translatedFormat($sameMonth ? 'l j' : 'l j F').' au '.$end->translatedFormat('l j F Y');
        }

        return $end ? 'Jusqu’au '.$end->translatedFormat('l j F Y') : ($start ? 'À partir du '.$start->translatedFormat('l j F Y') : '');
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'is_active' => 'boolean',
            'show_in_menu' => 'boolean',
            'starts_at' => 'datetime',
            'ends_at' => 'datetime',
            'offers' => 'array',
        ];
    }

    /**
     * Pages that are switched on and inside their dates.
     *
     * @param  Builder<EventPage>  $query
     * @return Builder<EventPage>
     */
    public function scopeLive(Builder $query): Builder
    {
        return $query->where('is_active', true)
            ->where(fn (Builder $q) => $q->whereNull('starts_at')->orWhere('starts_at', '<=', now()))
            ->where(fn (Builder $q) => $q->whereNull('ends_at')->orWhere('ends_at', '>', now()));
    }

    public function isLive(): bool
    {
        return $this->is_active && (! $this->starts_at || $this->starts_at->isPast()) && (! $this->ends_at || $this->ends_at->isFuture());
    }

    public function getRouteKeyName(): string
    {
        return 'slug';
    }
}
