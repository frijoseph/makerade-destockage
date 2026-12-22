@extends('layouts.app')
@section('title', $event->title)

@section('content')
@php
    $live = $event->isLive();
    $style = "--ev-bg: {$event->bg_color}; --ev-fg: {$event->text_color}; --ev-ac: {$event->accent_color}; --ev-rb: {$event->ribbon_color}";
    $period = $event->periodLabel();
@endphp
<section class="ev-hero ev-fx-{{ $event->effect }} ev-pat-{{ $event->pattern }}" style="{{ $style }}">
    <div class="ev-sparks" aria-hidden="true">@for ($i = 0; $i < 9; $i++)<span style="--i: {{ $i }}"></span>@endfor</div>
    @php $maxPercent = collect($offers)->max('percent'); @endphp
    @if ($maxPercent)
        <div class="ev-burst" aria-hidden="true"><span><small>{{ $shop->text('badge_discount_prefix') }}</small><b>-{{ $maxPercent }}%</b><small>{{ $shop->text('badge_discount_suffix') }}</small></span></div>
    @endif
    <div class="container ev-hero-in">
        @if ($event->badge)<span class="ev-badge">{{ $event->badge }}</span>@endif
        <h1>{{ $event->title }}</h1>
        @if ($event->subtitle)<p class="ev-sub">{{ $event->subtitle }}</p>@endif
        @if ($period)<p class="ev-period"><x-icon name="clock" :size="16" :stroke="2" /> {{ $period }}</p>@endif
        @if ($event->ends_at && $event->ends_at->isFuture())
            <div class="ev-time">
                @if ($event->countdown_label)<span>{{ $event->countdown_label }}</span>@endif
                <div class="cd ev-cd" data-countdown="{{ $event->ends_at->toIso8601String() }}" aria-label="Temps restant">
                    <div><b data-d>0</b><small data-dl>jours</small></div><div><b data-h>00</b><small>h</small></div><div><b data-m>00</b><small>min</small></div><div><b data-s>00</b><small>sec</small></div>
                </div>
            </div>
        @endif
        @unless ($live)<p class="ev-off">Aperçu : cette page n’est pas visible par les clients (désactivée, programmée ou terminée).</p>@endunless
    </div>
</section>

@if (count($offers))
<div class="ev-ticker" style="{{ $style }}" aria-hidden="true"><div class="ev-ticker-track">@for ($loop2 = 0; $loop2 < 2; $loop2++)<div>@foreach ($offers as $offer)<span><i>★</i>{{ $offer['title'] }} <b>{{ $shop->money($offer['price']) }}</b></span>@endforeach</div>@endfor</div></div>

<section class="ev-slider-wrap" style="{{ $style }}" aria-label="{{ $event->title }}"><div class="container"><div class="ev-slider" data-ev-slider>
    @foreach ($offers as $offer)
        @php $thumb = $offer['image'] ?: collect($offer['items'])->pluck('image')->filter()->first(); @endphp
        <a class="ev-slide" href="#offre-{{ $offer['id'] }}">@if ($thumb)<img src="{{ $thumb }}" alt="" loading="lazy" decoding="async">@endif<span><b>{{ $offer['title'] }}</b><em>{{ $shop->money($offer['price']) }}</em>@if ($offer['old_price'])<s>{{ $shop->money($offer['old_price']) }}</s>@endif</span></a>
    @endforeach
</div></div></section>
@endif

<section class="ev-page ev-pat-{{ $event->pattern }}" style="{{ $style }}"><div class="container section tight">
    @if ($event->intro)<p class="ev-intro">{{ $event->intro }}</p>@endif

    @if ($offers)
        <div class="ev-grid">
            @foreach ($offers as $offer)
                <article class="ev-card reveal" id="offre-{{ $offer['id'] }}" data-offer style="--d: {{ $loop->index * 90 }}ms">
                    @if ($offer['badge'] || $offer['percent'])
                        <span class="ev-tag ev-fx-{{ $event->effect }}">{{ $offer['badge'] ?: '-'.$offer['percent'].' %' }}</span>
                    @endif
                    @php $detailUrl = $offer['mode'] === 'pack' ? $offer['url'] : (count($offer['items']) === 1 ? route('product', $offer['items'][0]['slug']) : null); @endphp
                    @if ($detailUrl)<a class="ev-media" href="{{ $detailUrl }}" aria-label="{{ $offer['title'] }} : voir le détail">@endif
                    @if ($offer['image'])
                        <div class="ev-photo"><img src="{{ $offer['image'] }}" alt="{{ $offer['title'] }}" width="600" height="600" loading="lazy" decoding="async"></div>
                    @else
                        @php $shown = collect($offer['items'])->filter(fn ($item) => $item['image'])->flatMap(fn ($item) => array_fill(0, min($item['qty'], 3), $item))->take(5)->values(); @endphp
                        <div class="ev-basket n{{ $shown->count() }}" role="img" aria-label="{{ $offer['title'] }}">
                            <span class="ev-handle"></span>
                            <span class="ev-tissue"></span>
                            <div class="ev-row">
                                @foreach ($shown as $item)
                                    <img src="{{ $item['image'] }}" alt="{{ $item['name'] }}" loading="lazy" decoding="async" style="--k: {{ $loop->index }}">
                                @endforeach
                            </div>
                            <span class="ev-front"><i></i></span>
                        </div>
                    @endif
                    @if ($detailUrl)</a>@endif
                    <div class="ev-body">
                        <h3>@if ($detailUrl)<a href="{{ $detailUrl }}">{{ $offer['title'] }}</a>@else{{ $offer['title'] }}@endif</h3>
                        @if ($offer['text'])<p>{{ $offer['text'] }}</p>@endif
                        <ul class="ev-items">@foreach ($offer['items'] as $item)<li>{{ $item['qty'] > 1 ? $item['qty'].' × ' : '' }}@if ($offer['mode'] === 'pack'){{ $item['name'] }}@else<a href="{{ route('product', $item['slug']) }}">{{ $item['name'] }}</a>@endif</li>@endforeach</ul>
                        <div class="ev-price"><b>{{ $shop->money($offer['price']) }}</b>@if ($offer['old_price'])<s>{{ $shop->money($offer['old_price']) }}</s>@endif</div>
                        @if ($offer['mode'] === 'pack')
                            @if ($offer['available'] && ($offer['stock'] === null || $offer['stock'] > 0))
                                <button type="button" class="btn btn-primary block" data-add="{{ $offer['cart_key'] }}">{{ $offer['button'] ?: $shop->text('button_pack_label') }}</button>
                            @else
                                <button type="button" class="btn btn-ghost block" disabled>Pack épuisé</button>
                            @endif
                            <a class="ev-more" href="{{ $offer['url'] }}">{{ $shop->text('button_details_label') }}</a>
                        @elseif ($offer['available'])
                            <button type="button" class="btn btn-primary block" data-offer-add='{{ $offer['payload'] }}' data-offer-name="{{ $offer['title'] }}">{{ $offer['button'] ?: $shop->text('button_offer_label') }}</button>
                        @else
                            <button type="button" class="btn btn-ghost block" disabled>Stock insuffisant</button>
                        @endif
                    </div>
                </article>
            @endforeach
        </div>
        <p class="ev-note">Les packs sont vendus complets au prix du pack. Les autres offres s’appliquent automatiquement dans votre panier tant que tous leurs produits y sont.</p>
    @else
        <div class="empty-state"><p>Les offres arrivent bientôt. Revenez nous voir !</p></div>
    @endif
</div></section>
@endsection

@push('scripts')
<script @nonce>
document.addEventListener('click', e => {
  const btn = e.target.closest('[data-offer-add]'); if (!btn || !window.MK) return;
  const lines = JSON.parse(btn.dataset.offerAdd), store = window.MK.store, cat = JSON.parse(document.getElementById('catalog').textContent);
  for (const l of lines) { const stock = cat[l.slug]?.stock, have = store.cart[l.slug] || 0; if (stock != null && have + l.qty > stock) return window.MK.toast('Stock insuffisant pour cette offre.', null, 'error'); }
  lines.forEach(l => { store.cart[l.slug] = (store.cart[l.slug] || 0) + l.qty; });
  store.sync(); btn.classList.add('added');
  window.MK.toast(`${btn.dataset.offerName} ajouté au panier.`, ['Voir le panier', (window.MK_BASE || '') + '/cart']);
  setTimeout(() => btn.classList.remove('added'), 1200);
});
</script>
@endpush
