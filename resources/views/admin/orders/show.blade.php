@extends('admin.layouts.app')
@php use App\Support\Money; use App\OrderStatus; use App\PaymentStatus; use App\PaymentMethod; @endphp

@php $paymentIcon = fn ($method) => \Illuminate\Support\Facades\Blade::render('<x-payment-icon :method="$m" :size="24" />', ['m' => $method]); @endphp
@section('title', 'Commande '.$order->number)
@section('heading', 'Commande '.$order->number)
@section('subheading')Passée le {{ $order->placed_at->translatedFormat('l j F Y à H:i') }} · {{ $order->channel->label() }}@endsection
@section('actions')
    <a href="{{ route('admin.orders.index') }}" class="btn"><x-admin.icon name="chev-left" :size="18" /> Commandes</a>
    <a href="{{ route('admin.orders.print', [$order, 'delivery', 'auto' => 1]) }}" target="_blank" rel="noopener" class="btn"><x-admin.icon name="printer" :size="17" /> Bon de livraison</a>
    <a href="{{ route('admin.orders.print', [$order, 'receipt', 'auto' => 1]) }}" target="_blank" rel="noopener" class="btn"><x-admin.icon name="printer" :size="17" /> Reçu</a>
    <a href="{{ route('admin.orders.print', [$order, 'ticket', 'auto' => 1]) }}" target="_blank" rel="noopener" class="btn"><x-admin.icon name="printer" :size="17" /> Ticket</a>
@endsection

@section('content')
<div class="grid-side">
    <div class="stack">
        <section class="card">
            <header class="card-head">
                <h2>Articles</h2>
                <x-admin.badge :tone="$order->status->tone()">{{ $order->status->label() }}</x-admin.badge>
            </header>
            <div class="table-wrap">
                <table class="table">
                    <thead><tr><th>Produit</th><th>Réf.</th><th class="num">Prix unitaire</th><th class="num">Qté</th><th class="num">Total</th></tr></thead>
                    <tbody>
                    @foreach ($order->items as $item)
                        <tr>
                            <td>
                                <div class="thumb">
                                    @if ($item->product?->image_url)<img src="{{ $item->product->image_url }}" alt="" width="44" height="44">@else<span class="ph"><x-admin.icon name="box" :size="18" /></span>@endif
                                    <span>
                                        @if ($item->product)<a href="{{ route('admin.products.edit', $item->product) }}" class="strong">{{ $item->product_name }}</a>@else<b>{{ $item->product_name }}</b><small>Produit supprimé</small>@endif
                                    </span>
                                </div>
                            </td>
                            <td>{{ $item->sku }}</td>
                            <td class="num">{{ Money::format($item->unit_price) }}</td>
                            <td class="num">× {{ $item->quantity }}</td>
                            <td class="num strong">{{ Money::format($item->line_total) }}</td>
                        </tr>
                    @endforeach
                    </tbody>
                </table>
            </div>
            <div class="totals" style="margin-top: 22px">
                <div><span>Sous-total</span><b>{{ Money::format($order->subtotal) }}</b></div>
                <div><span>Livraison</span><b>{{ $order->shippingLabel() }}</b></div>
                @if ((float) $order->discount)<div><span>Remise @if ($order->coupon_code)(code <b class="code-chip" style="padding:2px 8px">{{ $order->coupon_code }}</b>)@endif</span><b>− {{ Money::format($order->discount) }}</b></div>@endif
                <div class="grand"><span>Total</span><b>{{ Money::format($order->total) }}</b></div>
            </div>
        </section>

        @if ($order->notes)
            <section class="card">
                <header class="card-head"><h2>Note</h2></header>
                <p>{{ $order->notes }}</p>
            </section>
        @endif

        <section class="card">
            <header class="card-head"><h2>Historique du stock</h2></header>
            <ul class="timeline">
                @forelse ($order->stockMovements->sortBy('id') as $movement)
                    <li><span><b>{{ $movement->type->label() }}</b> · {{ $movement->product?->name ?? 'Produit supprimé' }} ({{ $movement->quantity > 0 ? '+' : '' }}{{ $movement->quantity }}) — {{ $movement->created_at->translatedFormat('j M H:i') }}</span></li>
                @empty
                    <li>Aucun mouvement de stock.</li>
                @endforelse
            </ul>
        </section>
    </div>

    <div class="stack">
        <section class="card">
            <header class="card-head"><h2>Traitement</h2></header>
            <form method="POST" action="{{ route('admin.orders.status', $order) }}" class="form">
                @csrf @method('PATCH')
                <label class="field">
                    <span>Statut de la commande</span>
                    <select name="status">
                        @foreach (OrderStatus::cases() as $status)
                            <option value="{{ $status->value }}" @selected($order->status === $status)>{{ $status->label() }}</option>
                        @endforeach
                    </select>
                    <small>L’annulation remet les articles en stock automatiquement.</small>
                </label>
                <button class="btn btn-primary block">Mettre à jour le statut</button>
            </form>
        </section>

        <section class="card">
            <header class="card-head">
                <h2>Livraison</h2>
                <x-admin.badge :tone="$order->shippingFeeToConfirm() ? 'amber' : 'slate'">{{ $order->shippingLabel() }}</x-admin.badge>
            </header>
            @if ($order->status === OrderStatus::Cancelled)
                <p class="muted">Commande annulée : les frais ne se modifient plus.</p>
            @else
                <form method="POST" action="{{ route('admin.orders.shipping', $order) }}" class="form">
                    @csrf @method('PATCH')
                    <label class="field">
                        <span>Frais de livraison (FCFA)</span>
                        <input type="number" name="shipping_fee" min="0" step="any" required value="{{ old('shipping_fee', $order->shippingFeeToConfirm() ? '' : (float) $order->shipping_fee) }}">
                        <small>Le total est recalculé. Le client n’est pas prévenu automatiquement.</small>
                        @error('shipping_fee')<small style="color:#dc2626">{{ $message }}</small>@enderror
                    </label>
                    <button class="btn block">Enregistrer la livraison</button>
                </form>
            @endif
            @if ($order->shipping_fee_set_at)
                <p class="muted" style="margin:10px 0 0">Saisie le {{ $order->shipping_fee_set_at->translatedFormat('j M Y à H:i') }}@if ($order->shippingFeeSetter) par {{ $order->shippingFeeSetter->name }}@endif</p>
            @endif
        </section>

        <section class="card">
            <header class="card-head">
                <h2>Paiement</h2>
                <x-admin.badge :tone="$order->payment_status->tone()">{{ $order->payment_status->label() }}</x-admin.badge>
            </header>
            <form method="POST" action="{{ route('admin.orders.payment', $order) }}" class="form">
                @csrf @method('PATCH')
                <label class="field">
                    <span>Moyen de paiement</span>
                    <select name="payment_method">
                        @foreach (PaymentMethod::cases() as $method)
                            <option value="{{ $method->value }}" data-icon="{{ $paymentIcon($method) }}" @selected($order->payment_method === $method)>{{ $method->label() }}</option>
                        @endforeach
                    </select>
                </label>
                <label class="field">
                    <span>État du paiement</span>
                    <select name="payment_status">
                        @foreach (PaymentStatus::cases() as $payment)
                            <option value="{{ $payment->value }}" @selected($order->payment_status === $payment)>{{ $payment->label() }}</option>
                        @endforeach
                    </select>
                    @if ($order->paid_at)<small>Encaissé le {{ $order->paid_at->translatedFormat('j M Y à H:i') }}</small>@endif
                </label>
                <button class="btn block">Enregistrer le paiement</button>
            </form>
            <p class="muted" style="margin:10px 0 0">Encaissé : <b>{{ number_format((float) $order->amount_paid, 0, ',', ' ') }}</b> sur {{ number_format((float) $order->total, 0, ',', ' ') }} FCFA</p>
        </section>

        <section class="card">
            <header class="card-head"><h2>Preuves de paiement</h2><x-admin.badge :tone="$order->payments->where('status', \App\PaymentProofStatus::Pending)->isNotEmpty() ? 'amber' : 'slate'">{{ $order->payments->count() }}</x-admin.badge></header>
            @forelse ($order->payments as $payment)
                <div class="proof-item" style="border-top:1px solid var(--line,#e5e7eb);padding:12px 0">
                    <div style="display:flex;justify-content:space-between;gap:8px;flex-wrap:wrap"><b>{{ $payment->method->label() }} · {{ number_format((float) $payment->amount, 0, ',', ' ') }} FCFA</b><x-admin.badge :tone="$payment->status->tone()">{{ $payment->status->label() }}</x-admin.badge></div>
                    <p class="muted" style="margin:4px 0">Transaction <b>{{ $payment->reference }}</b>@if ($payment->sender_phone) · de {{ $payment->sender_phone }}@endif · envoyé le {{ $payment->created_at->translatedFormat('j M Y à H:i') }}</p>
                    @if ($payment->proof_path)<p style="margin:4px 0"><a class="link" href="{{ route('admin.payments.proof', $payment) }}" target="_blank" rel="noopener">Voir la capture</a></p>@endif
                    @if ($payment->status === \App\PaymentProofStatus::Pending)
                        <form method="POST" action="{{ route('admin.payments.review', $payment) }}" class="form" style="margin-top:8px">
                            @csrf @method('PATCH')
                            <label class="field"><span>Montant reçu et confirmé (FCFA)</span><input type="number" name="confirmed_amount" min="0" step="1" value="{{ (int) $payment->amount }}"><small>Moins que le montant déclaré = paiement partiel.</small></label>
                            <label class="field"><span>Note (facultatif)</span><input type="text" name="review_note" maxlength="255"></label>
                            <div style="display:flex;gap:8px"><button class="btn btn-primary" name="decision" value="confirm">Confirmer</button><button class="btn" name="decision" value="reject">Refuser</button></div>
                        </form>
                    @else
                        <p class="muted" style="margin:4px 0">@if ($payment->confirmed_amount !== null)Confirmé : {{ number_format((float) $payment->confirmed_amount, 0, ',', ' ') }} FCFA @endif @if ($payment->review_note)· {{ $payment->review_note }}@endif @if ($payment->reviewer)· par {{ $payment->reviewer->name }}@endif</p>
                    @endif
                </div>
            @empty
                <p class="muted">Aucune preuve envoyée par le client.</p>
            @endforelse
        </section>

        <section class="card">
            <header class="card-head">
                <h2>Client</h2>
                <a href="{{ route('admin.customers.show', $order->customer) }}" class="link">Fiche</a>
            </header>
            <div class="customer-head">
                <span class="avatar">{{ $order->customer->initials() }}</span>
                <div><h2>{{ $order->shipping_name ?? $order->customer->name }}</h2><small class="muted">{{ $order->customer->orders()->count() }} commande(s)</small></div>
            </div>
            <p class="contact-line"><x-admin.icon name="phone" :size="16" /> <a href="tel:{{ $order->shipping_phone }}">{{ $shop->phone($order->shipping_phone) }}</a></p>
            @php $whatsapp = preg_replace('/\D/', '', (string) $order->shipping_phone); @endphp
            @if ($whatsapp)
                <p class="contact-line"><x-admin.icon name="whatsapp" :size="16" /> <a href="https://wa.me/{{ $whatsapp }}?text={{ rawurlencode('Bonjour, au sujet de votre commande '.$order->number.' chez '.$shop->shop_name.'…') }}" target="_blank" rel="noopener">Écrire sur WhatsApp</a></p>
            @endif
            @if ($order->customer->email)
                <p class="contact-line"><x-admin.icon name="mail" :size="16" /> <a href="mailto:{{ $order->customer->email }}">{{ $order->customer->email }}</a></p>
            @endif
            <p class="contact-line"><x-admin.icon name="pin" :size="16" /> <span>{{ collect([$order->shipping_address, $order->shipping_city])->filter()->implode(', ') ?: 'Adresse non renseignée' }}</span></p>
        </section>
    </div>
</div>
@endsection
