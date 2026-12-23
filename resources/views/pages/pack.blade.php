@extends('layouts.app')
@section('title', $offer['title'].' — '.$event->name)

@section('content')
@php
    $style = "--ev-bg: {$event->bg_color}; --ev-fg: {$event->text_color}; --ev-ac: {$event->accent_color}; --ev-rb: {$event->ribbon_color}";
    $photo = $offer['image'] ?: collect($offer['items'])->pluck('image')->filter()->first();
    $count = collect($offer['items'])->sum('qty');
@endphp
<section class="pk-page" style="{{ $style }}"><div class="container section tight">
    <nav class="crumbs"><a href="{{ route('home') }}">Accueil</a> › <a href="{{ route('event', $event) }}">{{ $event->name }}</a> › <span>{{ $offer['title'] }}</span></nav>
    <div class="pk-grid">
        <div class="pk-photo">
            @if ($offer['badge'] || $offer['percent'])<span class="ev-tag">{{ $offer['badge'] ?: '-'.$offer['percent'].' %' }}</span>@endif
            @if ($photo)<img src="{{ $photo }}" alt="{{ $offer['title'] }}" width="640" height="640">@endif
        </div>
        <div class="pk-info">
            <span class="pk-kind">Pack de {{ $count }} produit{{ $count > 1 ? 's' : '' }}</span>
            <h1>{{ $offer['title'] }}</h1>
            @if ($offer['text'])<p class="pk-text">{{ $offer['text'] }}</p>@endif
            <div class="ev-price"><b>{{ $shop->money($offer['price']) }}</b>@if ($offer['old_price'])<s>{{ $shop->money($offer['old_price']) }}</s>@endif @if ($offer['percent'])<em class="pk-save">Vous économisez {{ $offer['percent'] }} %</em>@endif</div>

            <h2>Ce que contient le pack</h2>
            <ul class="pk-items">
                @foreach ($offer['items'] as $item)
                    <li>@if ($item['image'])<img src="{{ $item['image'] }}" alt="" width="56" height="56" loading="lazy">@endif<span><b>{{ $item['qty'] }} ×</b> {{ $item['name'] }}</span><em>{{ $shop->money($item['price'] * $item['qty']) }}</em></li>
                @endforeach
            </ul>
            <p class="pk-note">Ce pack est vendu complet : tous les produits sont livrés ensemble au prix du pack.</p>

            @if ($offer['available'] && ($offer['stock'] === null || $offer['stock'] > 0))
                <div class="pk-buy">
                    <div class="qty"><button type="button" data-qty-dec="#pkQty" aria-label="Moins">−</button><input id="pkQty" value="1" inputmode="numeric" readonly><button type="button" data-qty-inc="#pkQty" aria-label="Plus">+</button></div>
                    <button type="button" class="btn btn-primary btn-lg" data-add="{{ $offer['cart_key'] }}" data-qty-from="#pkQty">{{ $offer['button'] ?: $shop->text('button_pack_label') }}</button>
                </div>
            @else
                <button type="button" class="btn btn-ghost block" disabled>Pack épuisé</button>
            @endif
        </div>
    </div>
</div></section>
@endsection

@push('scripts')
<script @nonce>
document.addEventListener('click', e => {
  const b = e.target.closest('[data-qty-dec],[data-qty-inc]'); if (!b) return;
  const input = document.querySelector(b.dataset.qtyDec || b.dataset.qtyInc), max = {{ $offer['stock'] === null ? 99 : max(1, $offer['stock']) }};
  input.value = Math.min(max, Math.max(1, (+input.value || 1) + (b.dataset.qtyInc ? 1 : -1)));
});
</script>
@endpush
