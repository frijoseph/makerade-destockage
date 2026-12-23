<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\AbandonedCart;
use App\Models\Automation;
use App\Models\Campaign;
use App\Models\Product;
use App\Support\Messaging\AutomationCatalog;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

class AutomationController extends Controller
{
    public function index(): View
    {
        return view('admin.automations.index', [
            'automations' => Automation::ensureAll(),
            'definitions' => AutomationCatalog::definitions(),
            'sentCounts' => DB::table('automation_logs')->where('sent_at', '>=', now()->subDays(30))->select('automation_key', DB::raw('count(*) as total'))->groupBy('automation_key')->pluck('total', 'automation_key'),
        ]);
    }

    public function carts(): View
    {
        return view('admin.automations.carts', [
            'carts' => AbandonedCart::query()->with('customer')->latest('updated_at')->paginate(30),
            'names' => Product::query()->pluck('name', 'slug'),
        ]);
    }

    public function update(Request $request, Automation $automation): RedirectResponse
    {
        $data = $request->validate([
            'is_enabled' => ['nullable', 'boolean'],
            'delay' => ['required', 'integer', 'min:0', 'max:1000'],
            'channels' => ['nullable', 'array'],
            'channels.*' => [Rule::in(array_keys(Campaign::CHANNELS))],
            'subject' => ['required', 'string', 'max:150'],
            'body' => ['required', 'string', 'max:3000'],
            'button_label' => ['nullable', 'string', 'max:40'],
            'url' => ['nullable', 'string', 'max:255', 'regex:/^(\/|https?:\/\/)/'],
            'coupon_code' => ['nullable', 'string', 'max:40'],
        ], ['url.regex' => 'Le lien doit commencer par / (page du site) ou https://.'], ['subject' => 'objet', 'body' => 'message', 'delay' => 'délai']);

        $automation->update([...$data, 'is_enabled' => $request->boolean('is_enabled'), 'channels' => array_values($data['channels'] ?? []), 'coupon_code' => mb_strtoupper(preg_replace('/\s+/', '', (string) ($data['coupon_code'] ?? '')) ?? '')]);

        return back()->with('status', 'Automatisation « '.(AutomationCatalog::definitions()[$automation->key]['label'] ?? $automation->key).' » enregistrée.');
    }
}
