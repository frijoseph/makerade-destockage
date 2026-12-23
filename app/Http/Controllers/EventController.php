<?php

namespace App\Http\Controllers;

use App\Models\EventPage;
use App\Support\EventOffers;
use Illuminate\View\View;

class EventController extends Controller
{
    /**
     * A live event page; an administrator can preview a page that is switched off or scheduled.
     */
    public function show(EventPage $event): View
    {
        abort_unless($event->isLive() || auth()->user()?->canAccessAdmin(), 404);

        return view('pages.event', ['event' => $event, 'offers' => EventOffers::present($event)]);
    }

    /**
     * Detail of one offer: its composition and the pack price.
     */
    public function pack(EventPage $event, string $offer): View
    {
        abort_unless($event->isLive() || auth()->user()?->canAccessAdmin(), 404);

        $presented = collect(EventOffers::present($event))->firstWhere('id', $offer);
        abort_if($presented === null, 404);

        return view('pages.pack', ['event' => $event, 'offer' => $presented]);
    }
}
