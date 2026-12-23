<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\EventPageRequest;
use App\Models\EventPage;
use App\Models\Product;
use App\Support\EventOffers;
use App\Support\Money;
use Illuminate\Http\RedirectResponse;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

class EventPageController extends Controller
{
    public function index(): View
    {
        return view('admin.events.index', ['events' => EventPage::query()->orderByDesc('is_active')->orderBy('position')->latest()->get()]);
    }

    public function create(): View
    {
        return view('admin.events.form', ['event' => new EventPage([
            'bg_color' => '#0f4a1f', 'text_color' => '#ffffff', 'accent_color' => '#f2a516', 'ribbon_color' => '#c8202f', 'effect' => 'pulse', 'pattern' => 'gingham',
            'is_active' => true, 'show_in_menu' => true, 'position' => 0, 'offers' => [],
        ]), 'catalog' => $this->catalog()]);
    }

    public function store(EventPageRequest $request): RedirectResponse
    {
        $event = EventPage::query()->create($this->payload($request));

        return redirect()->route('admin.events.index')->with('status', "Page « {$event->name} » créée.");
    }

    public function edit(EventPage $event): View
    {
        return view('admin.events.form', ['event' => $event, 'catalog' => $this->catalog()]);
    }

    public function update(EventPageRequest $request, EventPage $event): RedirectResponse
    {
        $event->update($this->payload($request));

        return redirect()->route('admin.events.index')->with('status', "Page « {$event->name} » mise à jour.");
    }

    /**
     * Switch a page on or off without opening it.
     */
    public function toggle(EventPage $event): RedirectResponse
    {
        $event->update(['is_active' => ! $event->is_active]);

        return back()->with('status', $event->is_active ? "Page « {$event->name} » activée." : "Page « {$event->name} » désactivée.");
    }

    public function destroy(EventPage $event): RedirectResponse
    {
        $event->delete();

        return redirect()->route('admin.events.index')->with('status', "Page « {$event->name} » supprimée.");
    }

    /**
     * Products an offer can contain (those with variants are left out: a pack needs one fixed article), for the product picker.
     *
     * @return array{money: array<string, mixed>, products: list<array<string, mixed>>}
     */
    private function catalog(): array
    {
        $products = Product::query()->active()->with('variants')->orderBy('name')->get()
            ->reject(fn (Product $product): bool => $product->hasVariants())
            ->map(fn (Product $product): array => ['slug' => $product->slug, 'name' => $product->name, 'price' => (float) $product->price, 'image' => $product->image_url])
            ->values()->all();

        return ['money' => Money::config(), 'products' => $products];
    }

    /**
     * @return array<string, mixed>
     *
     * @throws ValidationException
     */
    private function payload(EventPageRequest $request): array
    {
        $data = $request->safe()->except('offers');
        $data['position'] = (int) ($data['position'] ?? 0);
        $rows = (array) $request->input('offers', []);
        foreach ($rows as $index => $row) {
            $upload = $request->file("files.offers.{$index}.image");
            $rows[$index]['image'] = $upload ? $upload->store('events', 'public') : ($row['image'] ?? null);
        }
        $data['offers'] = EventOffers::normalize($rows);

        foreach ($data['offers'] as $i => $offer) {
            if ($offer['items'] === []) {
                throw ValidationException::withMessages(["offers.$i.items" => 'Indiquez au moins un produit (un par ligne : adresse du produit | quantité).']);
            }

            if ($offer['offer_price'] <= 0) {
                throw ValidationException::withMessages(["offers.$i.offer_price" => 'Indiquez le prix de l’offre.']);
            }
        }

        if ($unknown = EventOffers::unknownSlugs($data['offers'])) {
            throw ValidationException::withMessages(['offers' => 'Produit introuvable : '.implode(', ', $unknown).'. Utilisez l’adresse du produit (celle de sa fiche).']);
        }

        return $data;
    }
}
