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
}
