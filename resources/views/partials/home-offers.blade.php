@php
    use App\Support\EventOffers;

    $homeEvents = $shop->home_offers_enabled ? EventOffers::liveEvents() : collect();
    $limit = max(1, (int) $shop->home_offers_count);
    $homeCards = collect();

    foreach ($homeEvents as $homeEvent) {
        foreach (EventOffers::present($homeEvent) as $homeOffer) {
            $homeCards->push(['event' => $homeEvent, 'offer' => $homeOffer]);
        }
    }

    // pas de creux : si les offres ne suffisent pas, on complète avec les produits qui les composent
    $shownSlugs = [];
    $homeCards = $homeCards->map(fn (array $card): array => $card + ['kind' => 'offer']);
    foreach ($homeEvents as $homeEvent) {
        foreach (EventOffers::present($homeEvent) as $homeOffer) {
            foreach ($homeOffer['items'] as $item) {
                if (! isset($shownSlugs[$item['slug']])) {
                    $shownSlugs[$item['slug']] = true;
                    $homeCards->push(['kind' => 'product', 'event' => $homeEvent, 'item' => $item]);
                }
            }
        }
    }
    $homeCards = $homeCards->take($limit);
    $main = $homeEvents->first();
@endphp
@if ($main && $homeCards->isNotEmpty())
<section class="container fsec home-offers" style="--ev-bg: {{ $main->bg_color }}; --ev-fg: {{ $main->text_color }}; --ev-ac: {{ $main->accent_color }}; --ev-rb: {{ $main->ribbon_color }}" aria-label="{{ $shop->text('home_offers_title') }}">
    <div class="ho-head">
        <div class="ho-title">
            <span class="ho-tag ev-fx-{{ $main->effect }}">{{ $main->badge ?: $shop->text('home_offers_title') }}</span>
            <h2>{{ $main->title }}</h2>
        </div>
        @if ($main->ends_at && $main->ends_at->isFuture())
            <div class="cd ev-cd ho-cd" data-countdown="{{ $main->ends_at->toIso8601String() }}" aria-label="Temps restant">
                <div><b data-d>0</b><small data-dl>jours</small></div><div><b data-h>00</b><small>h</small></div><div><b data-m>00</b><small>min</small></div><div><b data-s>00</b><small>sec</small></div>
            </div>
        @endif
        <a class="btn btn-primary ho-all" href="{{ route('event', $main) }}">{{ $shop->text('home_offers_button') }} <x-icon name="arrow-right" :size="16" :stroke="2.2" /></a>
    </div>
    <div class="ho-row">
        @foreach ($homeCards as $card)
            @if ($card['kind'] === 'product')
                @php $item = $card['item']; @endphp
                <a class="ho-card reveal" href="{{ route('product', $item['slug']) }}" style="--d: {{ $loop->index * 80 }}ms">
                    <span class="ho-img">@if ($item['image'])<img src="{{ $item['image'] }}" alt="" loading="lazy" decoding="async">@endif</span>
                    <b class="ho-name">{{ $item['name'] }}</b>
                    <span class="ho-price"><b>{{ $shop->money($item['price']) }}</b></span>
                </a>
                @continue
            @endif
            @php
                $offer = $card['offer'];
                $thumb = $offer['image'] ?: collect($offer['items'])->pluck('image')->filter()->first();
                $href = $offer['mode'] === 'pack' ? $offer['url'] : route('event', $card['event']).'#offre-'.$offer['id'];
            @endphp
            <a class="ho-card reveal" href="{{ $href }}" style="--d: {{ $loop->index * 80 }}ms">
                @if ($offer['badge'] || $offer['percent'])<span class="ho-off">{{ $offer['badge'] ?: '-'.$offer['percent'].' %' }}</span>@endif
                <span class="ho-img">@if ($thumb)<img src="{{ $thumb }}" alt="" loading="lazy" decoding="async">@endif</span>
                <b class="ho-name">{{ $offer['title'] }}</b>
                <span class="ho-price"><b>{{ $shop->money($offer['price']) }}</b>@if ($offer['old_price'])<s>{{ $shop->money($offer['old_price']) }}</s>@endif</span>
            </a>
        @endforeach
    </div>
</section>
@endif
