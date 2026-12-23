@extends('layouts.app')
@section('title', 'Commande '.$order->number)

@section('content')
@php
    $money = fn ($amount) => $shop->money($amount);
    $first = trim(explode(' ', trim((string) ($order->shipping_name ?? $order->customer?->name)))[0] ?? '');
    $isPaid = $order->payment_status === \App\PaymentStatus::Paid;
    $address = collect([$order->shipping_address, $order->shipping_city])->filter()->implode(', ');
@endphp
<section class="container section tight ok-page" data-celebrate>
    <div class="ok-hero">
        <span class="ok-badge" aria-hidden="true"><x-icon name="check" :size="38" :stroke="2.6" /></span>
        <h1>Merci{{ $first !== '' ? ' '.$first : '' }} !</h1>
        <p>Votre commande est bien enregistrée. {{ $shop->text('checkout_hint') }}</p>
        <div class="ok-number"><small>Numéro de commande</small><b>{{ $order->number }}</b></div>
    </div>

    <ol class="ok-steps" aria-label="Étapes de votre commande">
        <li class="done"><i><x-icon name="check" :size="16" :stroke="2.8" /></i><span>Commande reçue</span></li>
        <li class="cur"><i><x-icon name="phone" :size="16" /></i><span>Confirmation par appel</span></li>
        <li><i><x-icon name="truck" :size="16" /></i><span>Livraison</span></li>
    </ol>

    <div class="ok-grid">
        <div class="ok-col">
            <article class="ok-card">
                <h2><x-icon name="truck" :size="18" /> Livraison</h2>
                <p><b>{{ $order->shipping_name ?? $order->customer?->name }}</b></p>
                <p><a href="tel:{{ $order->shipping_phone }}">{{ $shop->phone($order->shipping_phone) }}</a></p>
                <p class="muted">{{ $address ?: 'Adresse non renseignée' }}</p>
            </article>
            <article class="ok-card">
                <h2><x-icon name="package" :size="18" /> Paiement</h2>
                <p class="with-ic"><x-payment-icon :method="$order->payment_method" :size="28" /> <b>{{ $order->payment_method->label() }}</b></p>
                <p class="ok-due {{ $isPaid ? 'paid' : '' }}">{{ $isPaid ? 'Déjà réglée' : 'À régler : '.$money($order->amountDue() ?: $order->total) }}</p>
            </article>
            @php($pay = $shop->paymentDetails($order->payment_method))
            @if ($pay['online'] && ! $isPaid && ($pay['number'] !== '' || $pay['note'] !== '' || $proofUrl))
                <article class="ok-card ok-pay">
                    <h2><x-icon name="package" :size="18" /> {{ $shop->text('payment_proof_title') }}</h2>
                    @if ($pay['number'] !== '')
                        <p>{{ strtr($shop->text('payment_proof_text'), ['{total}' => $money($order->total), '{method}' => $pay['label'], '{merchant_number}' => $pay['number']]) }}</p>
                        <div class="pay-num"><b>{{ $pay['number'] }}</b><button type="button" class="pay-copy" data-copy="{{ $pay['number'] }}">Copier</button></div>
                        @if ($pay['holder'] !== '')<p class="pay-holder">{{ $pay['holder'] }}</p>@endif
                    @endif
                    @if ($pay['note'] !== '')<p class="pay-note">{!! nl2br(e($pay['note'])) !!}</p>@endif
                    @if ($shop->payment_form_enabled && $order->acceptsPayment())<a href="{{ $order->payUrl() }}" class="btn btn-primary block"><x-icon name="check" :size="18" /> {{ $shop->text('payment_form_title') }}</a>@endif
                    @if ($proofUrl)<a href="{{ $proofUrl }}" target="_blank" rel="noopener" class="btn btn-wa block"><x-icon name="chat" :size="18" /> {{ $shop->text('payment_proof_button') }}</a>@endif
                </article>
            @endif
            <article class="ok-card">
                <h2><x-icon name="package" :size="18" /> Vos articles ({{ $order->items->sum('quantity') }})</h2>
                <ul class="ok-items">
                    @foreach ($order->items as $item)
                        <li><span>{{ $item->product_name }}<small>{{ $item->quantity }} × {{ $money($item->unit_price) }}</small></span><b>{{ $money($item->line_total) }}</b></li>
                    @endforeach
                </ul>
                <div class="ok-sum">
                    <div><span>Sous-total</span><b>{{ $money($order->subtotal) }}</b></div>
                    <div><span>Livraison</span><b>{{ $order->shippingLabel('Gratuite') }}</b></div>
                    @if ((float) $order->discount)<div class="disc"><span>Réduction{{ $order->coupon_code ? ' · '.$order->coupon_code : '' }}</span><b>−{{ $money($order->discount) }}</b></div>@endif
                    <div class="tot"><span>{{ $order->shippingFeeToConfirm() ? 'Total hors livraison' : 'Total' }}</span><b>{{ $money($order->total) }}</b></div>
                </div>
                @if ($order->shippingFeeToConfirm())
                    <p class="ok-warn"><b>Livraison non incluse.</b> Votre zone n’est pas dans notre liste : la boutique vous confirmera le montant de la livraison avant l’envoi.</p>
                @endif
            </article>
        </div>

        <aside class="ok-side">
            @guest
                @if (trim((string) $shop->confirm_account_cta) !== '')
                    <article class="ok-card ok-account">
                        <h2><x-icon name="user" :size="18" /> Votre compte</h2>
                        <p>{{ $shop->text('confirm_account_cta') }}</p>
                        <a href="{{ route('account') }}" class="btn btn-ghost block">Créer mon compte</a>
                    </article>
                @endif
            @endguest
            @if ($pushUrl)
                <article class="ok-card ok-push" data-push-order data-url="{{ $pushUrl }}" hidden>
                    <h2><span class="bell">🔔</span> {{ $shop->text('push_prompt_title') }}</h2>
                    <p>{{ $shop->text('push_prompt_text') }}</p>
                    <button type="button">{{ $shop->text('push_prompt_button') }}</button>
                    <p data-state hidden></p>
                </article>
            @endif
            <div class="ok-actions">
                @if ($whatsappUrl)
                    <a href="{{ $whatsappUrl }}" target="_blank" rel="noopener" class="btn btn-wa block"><x-icon name="chat" :size="18" /> {{ $shop->text('whatsapp_order_button') }}</a>
                @endif
                <a href="{{ $receiptUrl }}" target="_blank" rel="noopener" class="btn btn-ghost block"><x-icon name="package" :size="18" /> Imprimer mon reçu</a>
                <a href="{{ route('track') }}" class="btn btn-ghost block"><x-icon name="truck" :size="18" /> Suivre ma commande</a>
                <a href="{{ route('shop') }}" class="btn btn-primary block">Continuer mes achats</a>
            </div>
        </aside>
    </div>
</section>
@endsection
