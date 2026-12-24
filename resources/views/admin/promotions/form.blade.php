@extends('admin.layouts.app')
@php $isNew = ! $promotion->exists; @endphp

@section('title', $isNew ? 'Nouvelle promotion' : $promotion->name)
@section('heading', $isNew ? 'Nouvelle promotion' : 'Modifier « '.$promotion->name.' »')
@section('subheading', 'Choisissez les produits, puis réglez les avantages de chacun.')
@section('actions')
    <a href="{{ route('admin.promotions.index') }}" class="btn"><x-admin.icon name="chev-left" :size="18" /> Promotions</a>
@endsection

@section('content')
<form method="POST" class="stack" action="{{ $isNew ? route('admin.promotions.store') : route('admin.promotions.update', $promotion) }}">
    @csrf
    @unless ($isNew) @method('PUT') @endunless

    @if ($errors->any())
        <section class="card" role="alert" style="border-color: var(--red, #c8202f)">
            <b>À corriger</b>
            <ul>@foreach (array_unique($errors->all()) as $error)<li>{{ $error }}</li>@endforeach</ul>
        </section>
    @endif

    <section class="card">
        <header class="card-head"><h2>Promotion</h2></header>
        <div class="form-grid">
            <label class="field"><span>Nom</span><input type="text" name="name" value="{{ old('name', $promotion->name) }}" required maxlength="120" placeholder="Offre lessive de Noël"></label>
            <label class="field"><span>Pastille sur les produits <em>(facultatif)</em></span><input type="text" name="label" value="{{ old('label', $promotion->label) }}" maxlength="60" placeholder="Vide = texte de l’avantage"></label>
            <label class="field"><span>Début <em>(vide = tout de suite)</em></span><input type="datetime-local" name="starts_at" value="{{ old('starts_at', $promotion->starts_at?->format('Y-m-d\TH:i')) }}"></label>
            <label class="field"><span>Fin <em>(vide = permanente)</em></span><input type="datetime-local" name="ends_at" value="{{ old('ends_at', $promotion->ends_at?->format('Y-m-d\TH:i')) }}"></label>
            <label class="field"><span>Priorité</span><input type="number" name="priority" min="0" max="999" value="{{ old('priority', $promotion->priority ?? 0) }}"><small>Départage deux promotions aussi avantageuses.</small></label>
            <div class="field">
                <input type="hidden" name="is_active" value="0">
                <label><input type="checkbox" name="is_active" value="1" @checked(old('is_active', $promotion->is_active))> Promotion active</label>
                <input type="hidden" name="combinable_with_coupon" value="0">
                <label><input type="checkbox" name="combinable_with_coupon" value="1" @checked(old('combinable_with_coupon', $promotion->combinable_with_coupon))> Cumulable avec un code promo</label>
            </div>
        </div>
    </section>

    <section class="card">
        <header class="card-head"><h2>Produits et avantages</h2></header>
        <p class="muted">Exemples : « prix de lot » 4 unités pour 15 000 ; « produit offert » 2 achetés, 1 offert (le même ou un autre). Le client doit avoir la quantité dans son panier : l’avantage s’ajoute tout seul.</p>
        <datalist id="promo-products"></datalist>
        <div id="promo-rows" class="stack"></div>
        <button type="button" class="btn btn-light" id="promo-add"><x-admin.icon name="plus" :size="16" :stroke="2.4" /> Ajouter un produit</button>
    </section>

    <button class="btn btn-primary btn-lg">Enregistrer la promotion</button>
</form>
<script type="application/json" id="promo-data">{!! json_encode($data, JSON_HEX_TAG | JSON_UNESCAPED_UNICODE) !!}</script>
@endsection

@push('scripts')
    <script src="{{ asset('js/admin-promotions.js') }}?v={{ filemtime(public_path('js/admin-promotions.js')) }}" defer></script>
@endpush
