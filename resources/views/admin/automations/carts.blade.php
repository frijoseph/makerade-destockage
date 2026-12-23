@extends('admin.layouts.app')

@section('title', 'Paniers abandonnés')
@section('heading', 'Paniers abandonnés')
@section('subheading', 'Paniers de clients connectés ou de visiteurs qui ont saisi leur téléphone au moment de commander, sans finaliser. Un panier disparaît dès que la commande est passée.')
@section('actions')
    <a href="{{ route('admin.automations.index') }}" class="btn"><x-admin.icon name="chev-left" :size="18" /> Messages automatiques</a>
@endsection

@section('content')
<section class="card">
    <div class="table-wrap">
        <table class="table">
            <thead><tr><th>Client</th><th>Articles</th><th class="num">Montant</th><th>Dernière activité</th><th></th></tr></thead>
            <tbody>
            @forelse ($carts as $cart)
                @php
                    $name = $cart->customer?->name ?: $cart->name ?: 'Visiteur';
                    $phone = $cart->customer?->phone ?: $cart->phone;
                    $lines = collect((array) $cart->items)->map(fn ($quantity, $key) => $quantity.' × '.($names[explode('~', (string) $key, 2)[0]] ?? $key))->implode(', ');
                    $text = 'Bonjour '.explode(' ', trim($name))[0].', vous avez laissé des articles dans votre panier sur '.config('app.name').'. Souhaitez-vous finaliser votre commande ?';
                @endphp
                <tr>
                    <td><b>{{ $name }}</b><small>{{ $phone ? $shop->phone($phone) : ($cart->email ?: '—') }}@if (! $cart->customer_id) · sans compte @endif</small></td>
                    <td>{{ \Illuminate\Support\Str::limit($lines, 90) }}</td>
                    <td class="num">{{ $shop->money($cart->subtotal) }}</td>
                    <td class="nowrap">{{ $cart->updated_at->diffForHumans() }}@if ($cart->reminded_at)<small>relancé {{ $cart->reminded_at->diffForHumans() }}</small>@endif</td>
                    <td class="nowrap">@if ($phone)<a class="btn btn-sm" href="https://wa.me/{{ preg_replace('/\D/', '', $phone) }}?text={{ rawurlencode($text) }}" target="_blank" rel="noopener"><x-admin.icon name="whatsapp" :size="16" /> Relancer</a>@endif</td>
                </tr>
            @empty
                <tr><td colspan="5" class="empty">Aucun panier abandonné pour le moment.</td></tr>
            @endforelse
            </tbody>
        </table>
    </div>
    {{ $carts->links() }}
</section>
@endsection