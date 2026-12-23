@extends('admin.layouts.app')

@section('title', 'Promotions')
@section('heading', 'Promotions')
@section('subheading', 'Prix de lot, produits offerts, remises et livraison offerte selon la quantité. Appliquées automatiquement sur la boutique.')
@section('actions')
    @if ($canManage)
        <a href="{{ route('admin.promotions.create') }}" class="btn btn-primary"><x-admin.icon name="plus" :size="18" :stroke="2.4" /> Nouvelle promotion</a>
    @endif
@endsection

@section('content')
<section class="stat-grid">
    <x-admin.stat tone="green" icon="bolt" label="En cours" :value="$promotions->filter(fn ($p) => $p->state() === 'live')->count()" />
    <x-admin.stat tone="violet" icon="eye" label="Programmées" :value="$promotions->filter(fn ($p) => $p->state() === 'scheduled')->count()" />
    <x-admin.stat tone="orange" icon="percent" label="Terminées" :value="$promotions->filter(fn ($p) => $p->state() === 'expired')->count()" />
</section>

<section class="card">
    <div class="table-wrap">
        <table class="table" data-smart>
            <thead><tr><th data-sort>Promotion</th><th>Produits et avantages</th><th>Durée</th><th data-filter>État</th><th class="actions"><span class="sr-only">Actions</span></th></tr></thead>
            <tbody>
            @forelse ($promotions as $promotion)
                <tr>
                    <td>
                        @if ($canManage)<a href="{{ route('admin.promotions.edit', $promotion) }}" class="strong">{{ $promotion->name }}</a>@else<b class="strong">{{ $promotion->name }}</b>@endif
                        @if ($promotion->combinable_with_coupon)<small>Cumulable avec un code promo</small>@endif
                    </td>
                    <td>
                        @foreach ($promotion->rules->groupBy('product_id')->take(4) as $rules)
                            <small style="display:block;color:inherit"><b>{{ $rules->first()->product?->name ?? '—' }}</b> : {{ $rules->map(fn ($rule) => $describe($rule))->implode(' · ') }}</small>
                        @endforeach
                        @if ($promotion->rules->groupBy('product_id')->count() > 4)<small class="muted">+ {{ $promotion->rules->groupBy('product_id')->count() - 4 }} autres produits</small>@endif
                    </td>
                    <td class="nowrap">
                        @if ($promotion->starts_at || $promotion->ends_at)
                            <small style="display:block;color:inherit">{{ $promotion->starts_at ? 'Du '.$promotion->starts_at->translatedFormat('j M Y H:i') : 'Dès maintenant' }}</small>
                            <small>{{ $promotion->ends_at ? 'au '.$promotion->ends_at->translatedFormat('j M Y H:i') : 'sans fin' }}</small>
                        @else<span class="muted">Permanente</span>@endif
                    </td>
                    <td>
                        @switch($promotion->state())
                            @case('live')<x-admin.badge tone="green">En cours</x-admin.badge>@break
                            @case('scheduled')<x-admin.badge tone="amber">Programmée</x-admin.badge>@break
                            @case('expired')<x-admin.badge tone="red">Terminée</x-admin.badge>@break
                            @default<x-admin.badge tone="slate">Désactivée</x-admin.badge>
                        @endswitch
                    </td>
                    <td class="actions">
                        @if ($canManage)
                            <a href="{{ route('admin.promotions.edit', $promotion) }}" class="icon-btn" aria-label="Modifier {{ $promotion->name }}"><x-admin.icon name="edit" :size="17" /></a>
                            <form method="POST" action="{{ route('admin.promotions.duplicate', $promotion) }}">@csrf<button class="icon-btn" aria-label="Dupliquer {{ $promotion->name }}" title="Dupliquer"><x-admin.icon name="copy" :size="17" /></button></form>
                            <form method="POST" action="{{ route('admin.promotions.toggle', $promotion) }}">@csrf @method('PATCH')<button class="btn btn-sm {{ $promotion->is_active ? 'btn-light' : 'btn-primary' }}">{{ $promotion->is_active ? 'Désactiver' : 'Activer' }}</button></form>
                            <form method="POST" action="{{ route('admin.promotions.destroy', $promotion) }}" data-confirm="« {{ $promotion->name }} » sera supprimée. Les commandes passées gardent leurs avantages.">@csrf @method('DELETE')<button class="icon-btn" aria-label="Supprimer {{ $promotion->name }}"><x-admin.icon name="trash" :size="17" /></button></form>
                        @endif
                    </td>
                </tr>
            @empty
                <tr><td colspan="5"><div class="empty-state"><span><x-admin.icon name="percent" :size="26" :stroke="1.6" /></span><b>Aucune promotion</b><p>Créez un prix de lot (4 pour 15 000), un « 2 achetés = 1 offert » ou une remise par quantité.</p></div></td></tr>
            @endforelse
            </tbody>
        </table>
    </div>
    <p class="muted" style="font-size: 12.5px; margin-top: 14px">Si un produit figure dans plusieurs promotions en cours, le client reçoit la plus avantageuse (à égalité, la priorité la plus haute).</p>
</section>
@endsection
