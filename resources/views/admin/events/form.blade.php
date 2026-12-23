@extends('admin.layouts.app')
@php
    use App\Models\EventPage;
    use App\Support\EventOffers;
    $isNew = ! $event->exists;
    $offersField = ['type' => 'list', 'label' => 'Vos paniers et offres', 'help' => 'Cliquez sur « Ajouter » pour créer un panier : donnez-lui un nom, choisissez ses produits dans la liste, puis indiquez son prix. C’est tout.', 'fields' => [
        'title' => ['type' => 'text', 'label' => '1. Nom du panier', 'help' => 'Ex. : Panier ménage complet.'],
        'items' => ['type' => 'products', 'label' => '2. Produits du panier', 'help' => 'Tapez quelques lettres du nom, cliquez sur le produit, puis réglez la quantité avec + et −.'],
        'offer_price' => ['type' => 'number', 'label' => '3. Prix du panier (total)', 'help' => 'Ce que le client paie pour tout le panier.'],
        'mode' => ['type' => 'select', 'label' => '4. Comment le client l’achète ?', 'options' => ['pack' => 'En panier complet (il ne peut pas retirer un produit)', 'discount' => 'Produit par produit (prix réduit s’il prend tout)'], 'default' => 'pack'],
        'is_active' => ['type' => 'boolean', 'label' => 'Panier visible', 'default' => true],
        'old_price' => ['type' => 'number', 'label' => 'Prix barré', 'help' => 'Facultatif. Vide = calculé avec les prix actuels des produits.', 'advanced' => true],
        'badge' => ['type' => 'text', 'label' => 'Pastille (ex. Meilleure vente)', 'advanced' => true],
        'image' => ['type' => 'image', 'label' => 'Photo du panier', 'help' => 'Facultatif. Sans photo, elle est composée avec les photos des produits.', 'advanced' => true],
        'text' => ['type' => 'text', 'label' => 'Texte court', 'advanced' => true],
        'button' => ['type' => 'text', 'label' => 'Texte du bouton', 'help' => 'Facultatif (ex. : Je prends).', 'advanced' => true],
    ]];
    $offers = old('offers', EventOffers::forForm((array) $event->offers));
@endphp

@section('title', $isNew ? 'Nouvelle page offre' : $event->name)
@section('heading', $isNew ? 'Nouvelle page offre' : 'Modifier « '.$event->name.' »')
@section('subheading', 'Le nom devient le lien du menu ; vous pourrez le renommer à tout moment.')
@section('actions')
    <a href="{{ route('admin.events.index') }}" class="btn"><x-admin.icon name="chev-left" :size="18" /> Pages offres</a>
@endsection

@section('content')
<form method="POST" enctype="multipart/form-data" class="stack" action="{{ $isNew ? route('admin.events.store') : route('admin.events.update', $event) }}">
    @csrf
    @unless ($isNew) @method('PUT') @endunless

    <section class="card">
        <header class="card-head"><h2>Page et menu</h2></header>
        <div class="form-grid">
            <label class="field"><span>Nom dans le menu</span><input type="text" name="name" value="{{ old('name', $event->name) }}" required maxlength="40" placeholder="Spécial Black Friday"></label>
            <label class="field"><span>Adresse <em>(facultatif)</em></span><input type="text" name="slug" value="{{ old('slug', $event->slug) }}" maxlength="80" placeholder="black-friday"><small>/offres/{adresse}. Générée depuis le nom si vide.</small></label>
            <label class="field"><span>Titre de la page</span><input type="text" name="title" value="{{ old('title', $event->title) }}" required maxlength="120" placeholder="Black Friday : jusqu’à -40 %"></label>
            <label class="field"><span>Sous-titre</span><input type="text" name="subtitle" value="{{ old('subtitle', $event->subtitle) }}" maxlength="200"></label>
            <label class="field span-2"><span>Texte d’introduction</span><textarea name="intro" rows="3" maxlength="2000">{{ old('intro', $event->intro) }}</textarea></label>
            <label class="field"><span>Pastille (menu et page)</span><input type="text" name="badge" value="{{ old('badge', $event->badge) }}" maxlength="40" placeholder="Offre limitée"></label>
            <label class="field"><span>Texte du compte à rebours</span><input type="text" name="countdown_label" value="{{ old('countdown_label', $event->countdown_label) }}" maxlength="60" placeholder="L’offre se termine dans"></label>
            <label class="field"><span>Ordre dans le menu</span><input type="number" name="position" value="{{ old('position', $event->position) }}" min="0" max="999"></label>
        </div>
    </section>

    <section class="card">
        <header class="card-head"><h2>Design</h2></header>
        <div class="form-grid">
            @foreach (['bg_color' => 'Couleur de fond', 'text_color' => 'Couleur du texte', 'accent_color' => 'Couleur d’accent (compte à rebours, pastilles)', 'ribbon_color' => 'Couleur du ruban (carreaux, prix)'] as $key => $label)
                <label class="field"><span>{{ $label }}</span>
                    <span class="color-field" data-color><input type="color" value="{{ old($key, $event->$key) }}" aria-label="{{ $label }}"><input type="text" name="{{ $key }}" value="{{ old($key, $event->$key) }}" required pattern="#[0-9a-fA-F]{6}"></span>
                </label>
            @endforeach
            <label class="field"><span>Motif décoratif</span>
                <select name="pattern">
                    @foreach (EventPage::PATTERNS as $value => $label)
                        <option value="{{ $value }}" @selected(old('pattern', $event->pattern) === $value)>{{ $label }}</option>
                    @endforeach
                </select>
            </label>
            <label class="field"><span>Effet du lien et de la pastille</span>
                <select name="effect">
                    @foreach (EventPage::EFFECTS as $value => $label)
                        <option value="{{ $value }}" @selected(old('effect', $event->effect) === $value)>{{ $label }}</option>
                    @endforeach
                </select>
            </label>
        </div>
    </section>

    <section class="card">
        <header class="card-head"><h2>Durée</h2></header>
        <div class="form-grid">
            <label class="field"><span>Début <em>(facultatif)</em></span><input type="datetime-local" name="starts_at" value="{{ old('starts_at', $event->starts_at?->format('Y-m-d\TH:i')) }}"></label>
            <label class="field"><span>Fin <em>(facultatif)</em></span><input type="datetime-local" name="ends_at" value="{{ old('ends_at', $event->ends_at?->format('Y-m-d\TH:i')) }}"><small>La page disparaît du menu à cette date. Elle sert aussi de compte à rebours.</small></label>
            <label class="check"><input type="checkbox" name="is_active" value="1" @checked(old('is_active', $event->is_active))> Page activée</label>
            <label class="check"><input type="checkbox" name="show_in_menu" value="1" @checked(old('show_in_menu', $event->show_in_menu))> Afficher dans le menu</label>
        </div>
    </section>

    <section class="card">
        <header class="card-head"><h2>Paniers et offres</h2></header>
        <script type="application/json" id="product-catalog">@json($catalog)</script>
        @include('admin.settings.field', ['name' => 'offers', 'fileName' => 'files[offers]', 'errorKey' => 'offers', 'field' => $offersField, 'value' => $offers, 'wide' => true])
        @error('offers')<p class="field-error">{{ $message }}</p>@enderror
        @foreach ($errors->get('offers.*') as $messages)<p class="field-error">{{ $messages[0] }}</p>@endforeach
    </section>

    <div class="form-actions"><button class="btn btn-primary btn-lg">{{ $isNew ? 'Créer la page' : 'Enregistrer' }}</button></div>
</form>
@endsection
