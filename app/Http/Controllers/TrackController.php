<?php

namespace App\Http\Controllers;

use App\Models\VisitEvent;
use App\Support\Analytics\VisitTracker;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Validation\Rule;

class TrackController extends Controller
{
    /**
     * Receives what the browser saw happen (cart, clicks…). Always answers 204: tracking must never get in the way.
     */
    public function __invoke(Request $request): Response
    {
        $data = $request->validate([
            'type' => ['required', 'string', Rule::in(VisitEvent::CLIENT_TYPES)],
            'subject' => ['nullable', 'string', 'max:160'],
            'value' => ['nullable', 'integer', 'min:0', 'max:100000000'],
        ]);

        VisitTracker::event($request, $data['type'], $data['subject'] ?? null, isset($data['value']) ? (int) $data['value'] : null);

        return response()->noContent();
    }
}
