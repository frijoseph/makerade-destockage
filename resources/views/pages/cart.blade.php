@extends('layouts.app')
@section('title', 'Mon panier')

@section('content')
@php $title = 'Mon panier'; @endphp
@include('partials.page-head')
<section class="container section tight">
    <div class="cart-wrap">
        <div class="cart-main">
            <div class="cart-list" id="cartList"></div>
            <div class="cart-deals" id="cartDeals" hidden></div>
            <form class="checkout-form" id="checkoutForm" hidden novalidate>
                <h3>Livraison</h3>
                <label>Nom complet<input name="name" required autocomplete="name" placeholder="Prénom et nom"></label>
                <label>Téléphone <x-phone-input name="phone" required /></label>
                <label>Votre quartier (zone de livraison)<input name="city" required autocomplete="address-level2" value="" placeholder="Tapez puis choisissez dans la liste" list="deliveryCities"></label>
                <datalist id="deliveryCities">@foreach ($shop->zones() as $zone)<option value="{{ $zone['name'] }}">@endforeach</datalist>
                <label>Adresse / point de repère<input name="address" required autocomplete="street-address" placeholder="Quartier, rue, repère"></label>
                <fieldset class="pay-field">
                    <legend>Moyen de paiement</legend>
                    <div class="pay-grid" role="radiogroup">
                        @foreach ($shop->paymentOptions() as $option)
                            <label class="pay-opt">
                                <input type="radio" name="payment_method" value="{{ $option['value'] }}" @checked($loop->first)>
                                <span><x-payment-icon :method="$option['value']" :size="34" /><b>{{ $option['label'] }}</b><i class="pay-check" aria-hidden="true"></i></span>
                            </label>
                        @endforeach
                    </div>
                    @foreach ($shop->paymentOptions() as $option)
                        @if ($option['online'] && ($option['number'] !== '' || $option['note'] !== ''))
                            <div class="pay-info" data-pay-info="{{ $option['value'] }}" hidden>
                                @if ($option['number'] !== '')
                                    <p class="pay-info-lbl">Numéro marchand {{ $option['label'] }}</p>
                                    <div class="pay-num"><b>{{ $option['number'] }}</b><button type="button" class="pay-copy" data-copy="{{ $option['number'] }}">Copier</button></div>
                                    @if ($option['holder'] !== '')<p class="pay-holder">{{ $option['holder'] }}</p>@endif
                                @endif
                                @if ($option['note'] !== '')<p class="pay-note">{!! nl2br(e($option['note'])) !!}</p>@endif
                                @if (\App\Support\WhatsApp::number() && \App\Models\Setting::get('payment_proof_enabled'))<p class="pay-hint">Après votre paiement, vous pourrez nous envoyer la capture sur WhatsApp pour valider votre commande.</p>@endif
                            </div>
                        @endif
                    @endforeach
                </fieldset>
                @if (trim((string) $shop->checkout_guest_note) !== '' && ! auth()->check())<p class="guest-note"><x-icon name="check" :size="16" /> {{ $shop->text('checkout_guest_note') }}</p>@endif
                <p class="checkout-hint">{{ $shop->text('checkout_hint') }}</p>
                <p class="checkout-err" id="checkoutErr" role="alert" hidden></p>
                <button class="btn btn-primary btn-lg block" id="checkoutSubmit">Confirmer la commande</button>
            </form>
        </div>
        <aside class="summary reveal" id="cartSummary">
            <h3>Récapitulatif</h3>
            <div class="srow"><span>Sous-total</span><b data-sub>{{ $shop->money(0) }}</b></div>
            <div class="srow"><span>Livraison</span><b data-ship>{{ $shop->money(0) }}</b></div>
            <div class="srow disc" data-discount-row hidden><span data-discount-label>Réduction</span><b data-discount>—</b></div>
            <div class="ship-bar"><i id="shipBar"></i></div>
            <p class="ship-note" id="shipNote"></p>
            <p class="zone-info" id="zoneInfo"></p>
            <div class="promo-box" id="promoBox">
                <button type="button" class="promo-toggle" id="promoToggle"><x-icon name="percent" :size="16" :stroke="2" /> J’ai un code promo</button>
                <form class="promo-form" id="promoForm" hidden>
                    <input id="promoInput" placeholder="VOTRE CODE" autocomplete="off" autocapitalize="characters" aria-label="Code promo">
                    <button class="btn btn-primary">Appliquer</button>
                </form>
                <div class="promo-applied" id="promoApplied" hidden>
                    <span class="promo-chip"><x-icon name="tag" :size="15" :stroke="2" /><b data-promo-code></b><small data-promo-benefit></small></span>
                    <button type="button" id="promoRemove" aria-label="Retirer le code">×</button>
                </div>
            </div>
            <div class="srow total"><span>Total</span><b data-grand>{{ $shop->money(0) }}</b></div>
            <button class="btn btn-primary btn-lg block" id="checkout">Passer la commande</button>
            <a href="{{ route('shop') }}" class="btn btn-ghost block">Continuer mes achats</a>
        </aside>
    </div>
    <div id="artStore" hidden>
        @foreach ($catalog as $p)
            <div data-art="{{ $p['slug'] }}"><x-product-art :kind="$p['kind']" :c1="$p['c1']" :c2="$p['c2']" :label="$p['name']" :image="$p['image'] ?? null" /></div>
        @endforeach
    </div>
</section>
<div class="cart-bar" id="cartBar" hidden>
    <div><small>Total</small><b id="cartBarTotal">{{ $shop->money(0) }}</b></div>
    <button type="button" class="btn btn-primary" id="cartBarGo">Passer la commande <x-icon name="arrow-right" :size="16" /></button>
</div>
@endsection
