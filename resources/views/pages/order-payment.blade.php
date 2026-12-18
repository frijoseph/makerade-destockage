@extends('layouts.app')
@section('title', 'Paiement de la commande '.$order->number)

@section('content')
@php
    $money = fn ($amount) => $shop->money($amount);
    $pay = $shop->paymentDetails($order->payment_method);
    $due = $order->amountDue();
    $formOn = (bool) $shop->payment_form_enabled;
@endphp
<section class="container section tight ok-page">
    <div class="ok-hero">
        <h1>Paiement de la commande {{ $order->number }}</h1>
        <div class="ok-number"><small>{{ $due > 0 ? 'Reste à payer' : 'Statut du paiement' }}</small><b>{{ $due > 0 ? $money($due) : $order->payment_status->label() }}</b></div>
        @if ((float) $order->amount_paid > 0 && $due > 0)<p>Déjà reçu : {{ $money($order->amount_paid) }} sur {{ $money($order->total) }}.</p>@endif
    </div>

    @if (session('status'))<p class="flash ok" role="status" style="text-align:center;font-weight:600">{{ session('status') }}</p>@endif

    <div class="ok-grid">
        <div class="ok-col">
            @if ($order->acceptsPayment())
                <article class="ok-card ok-pay">
                    <h2><x-icon name="package" :size="18" /> {{ $shop->text('payment_proof_title') }}</h2>
                    <p class="with-ic"><x-payment-icon :method="$order->payment_method" :size="28" /> <b>{{ $pay['label'] }}</b></p>
                    @if ($pay['number'] !== '')
                        <p>{{ strtr($shop->text('payment_proof_text'), ['{total}' => $money($due), '{method}' => $pay['label'], '{merchant_number}' => $pay['number']]) }}</p>
                        <div class="pay-num"><b>{{ $pay['number'] }}</b><button type="button" class="pay-copy" data-copy="{{ $pay['number'] }}">Copier</button></div>
                        @if ($pay['holder'] !== '')<p class="pay-holder">{{ $pay['holder'] }}</p>@endif
                    @endif
                    @if ($pay['note'] !== '')<p class="pay-note">{!! nl2br(e($pay['note'])) !!}</p>@endif
                </article>

                @if ($formOn)
                    <article class="ok-card">
                        <h2><x-icon name="check" :size="18" /> {{ $shop->text('payment_form_title') }}</h2>
                        <p class="muted">{{ $shop->text('payment_form_help') }}</p>
                        <form method="POST" action="{{ URL::signedRoute('checkout.pay.store', ['order' => $order->number]) }}" enctype="multipart/form-data" class="cform">
                            @csrf
                            <label>Numéro de la transaction<input name="reference" value="{{ old('reference') }}" required maxlength="80" autocomplete="off" placeholder="Ex. MP240101.1234.A56789"></label>
                            @error('reference')<p class="checkout-err" role="alert">{{ $message }}</p>@enderror
                            <div class="row2">
                                <label>Montant envoyé (FCFA)<input type="number" name="amount" value="{{ old('amount', (int) $due) }}" min="1" required inputmode="numeric"></label>
                                <label>Numéro qui a payé <em>(facultatif)</em><input name="sender_phone" value="{{ old('sender_phone', $order->shipping_phone) }}" maxlength="30" inputmode="tel"></label>
                            </div>
                            @error('amount')<p class="checkout-err" role="alert">{{ $message }}</p>@enderror
                            <label>Capture d’écran {{ $shop->payment_proof_image_required ? '' : '(facultatif)' }}<input type="file" name="proof" accept="image/jpeg,image/png,image/webp" @required($shop->payment_proof_image_required)></label>
                            @error('proof')<p class="checkout-err" role="alert">{{ $message }}</p>@enderror
                            <button class="btn btn-primary btn-lg block">Envoyer ma preuve de paiement</button>
                        </form>
                    </article>
                @endif
            @else
                <article class="ok-card"><h2>Paiement</h2><p>{{ $order->payment_status === \App\PaymentStatus::Paid ? 'Cette commande est entièrement payée. Merci !' : 'Cette commande n’attend aucun paiement en ligne.' }}</p></article>
            @endif
        </div>

        <aside class="ok-side">
            <article class="ok-card">
                <h2>Vos envois</h2>
                @forelse ($order->payments as $payment)
                    <p style="margin:6px 0"><b>{{ $money($payment->amount) }}</b> · {{ $payment->reference }}<br><small>{{ $payment->created_at->translatedFormat('j M Y à H:i') }} — <span class="st st-{{ $payment->status->tone() }}">{{ $payment->status->label() }}</span>@if ($payment->confirmed_amount !== null) · {{ $money($payment->confirmed_amount) }} confirmé(s)@endif</small>@if ($payment->review_note)<br><small>{{ $payment->review_note }}</small>@endif</p>
                @empty
                    <p class="muted">Aucune preuve envoyée pour le moment.</p>
                @endforelse
            </article>
            <div class="ok-actions">
                <a href="{{ route('track') }}" class="btn btn-ghost block"><x-icon name="truck" :size="18" /> Suivre ma commande</a>
                <a href="{{ route('shop') }}" class="btn btn-primary block">Continuer mes achats</a>
            </div>
        </aside>
    </div>
</section>
@endsection
