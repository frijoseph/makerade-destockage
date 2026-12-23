<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\CampaignRequest;
use App\Models\Campaign;
use App\Models\Customer;
use App\Models\EventPage;
use App\Support\Messaging\CustomerMessenger;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/**
 * Messages written by the shop to its customers: groups, one customer, immediately or scheduled.
 */
class CampaignController extends Controller
{
    public function index(): View
    {
        return view('admin.campaigns.index', ['campaigns' => Campaign::query()->latest()->paginate(20)]);
    }

    public function create(Request $request): View
    {
        $selected = $request->integer('customer') ? Customer::query()->find($request->integer('customer')) : null;

        return view('admin.campaigns.create', [
            'selected' => $selected,
            'events' => EventPage::query()->where('is_active', true)->orderByDesc('id')->get(['title', 'slug']),
            'customers' => Customer::query()->orderBy('name')->get(['id', 'name', 'phone', 'email']),
        ]);
    }

    public function store(CampaignRequest $request): RedirectResponse
    {
        $data = $request->validated();
        $campaign = Campaign::query()->create([
            ...$data,
            'customer_ids' => $data['audience'] === 'selected' ? array_map('intval', $data['customer_ids']) : null,
            'audience_days' => $data['audience'] === 'inactive' ? $data['audience_days'] : null,
            'status' => ! empty($data['scheduled_at']) ? 'scheduled' : 'draft',
            'user_id' => $request->user()->id,
        ]);

        if ($campaign->status === 'scheduled') {
            return redirect()->route('admin.campaigns.show', $campaign)->with('status', 'Message programmé pour le '.$campaign->scheduled_at->translatedFormat('j F Y à H:i').'.');
        }

        $result = CustomerMessenger::send($campaign);

        return redirect()->route('admin.campaigns.show', $campaign)->with('status', 'Message envoyé à '.$result['recipients'].' client(s).');
    }

    public function show(Campaign $campaign): View
    {
        return view('admin.campaigns.show', ['campaign' => $campaign, 'reach' => CustomerMessenger::audience($campaign)->count()]);
    }

    public function destroy(Campaign $campaign): RedirectResponse
    {
        if ($campaign->status === 'sent') {
            return back()->with('error', 'Un message déjà envoyé ne peut pas être supprimé.');
        }

        $campaign->delete();

        return redirect()->route('admin.campaigns.index')->with('status', 'Message programmé annulé.');
    }
}
