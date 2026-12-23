@extends('admin.layouts.app')
@php
    use App\Models\Brand;
    $isNew = ! $brand->exists;
    $styles = ['plain' => 'Simple', 'pill' => 'Pastille', 'script' => 'Manuscrit', 'swash' => 'Italique', 'serif' => 'Serif', 'circle' => 'Cercle'];
@endphp

@section('title', $isNew ? 'Nouvelle marque' : $brand->name)
@section('heading', $isNew ? 'Nouvelle marque' : 'Modifier « '.$brand->name.' »')
@section('actions')
    <a href="{{ route('admin.brands.index') }}" class="btn"><x-admin.icon name="chev-left" :size="18" /> Marques</a>
@endsection

@section('content')
<section class="card" style="max-width: 760px">
    <form method="POST" enctype="multipart/form-data" action="{{ $isNew ? route('admin.brands.store') : route('admin.brands.update', $brand) }}" class="form">
        @csrf
        @unless ($isNew) @method('PUT') @endunless
        <div class="form-grid">
            <label class="field span-2"><span>Nom</span><input type="text" name="name" value="{{ old('name', $brand->name) }}" required maxlength="255" @error('name') aria-invalid="true" @enderror></label>
            <div class="field"><span>Couleur</span>
                <div class="color-field" data-color><input type="color" value="{{ old('color', $brand->color) }}" aria-label="Couleur"><input type="text" name="color" value="{{ old('color', $brand->color) }}" required pattern="#[0-9a-fA-F]{6}"></div>
            </div>
            <label class="field"><span>Style du logo</span>
                <select name="style">
                    @foreach ($styles as $value => $label)
                        <option value="{{ $value }}" @selected(old('style', $brand->style) === $value)>{{ $label }}</option>
                    @endforeach
                </select>
                <small>Utilisé quand aucun logo n’est envoyé.</small>
            </label>
            <label class="field"><span>Ordre d’affichage</span><input type="number" name="position" min="0" value="{{ old('position', $brand->position) }}"><small>Les plus petits nombres apparaissent en premier.</small></label>
            <label class="field"><span>Lien au clic <em>(facultatif)</em></span><input type="text" name="url" value="{{ old('url', $brand->url) }}" maxlength="255" placeholder="/shop?brand=… ou https://…" @error('url') aria-invalid="true" @enderror><small>Par défaut : recherche des produits de la marque.</small></label>
            <div class="field span-2"><span>Logo <em>(image, facultatif)</em></span>
                <div class="image-field">
                    <span class="image-thumb" id="brandLogo">@if ($url = \App\Models\Setting::imageUrl($brand->logo))<img src="{{ $url }}" alt="" width="64" height="64">@else<x-admin.icon name="image" :size="22" />@endif</span>
                    <input type="file" name="logo_file" accept="image/*" data-image-input="#brandLogo" aria-label="Logo de la marque">
                    @if ($brand->logo)<label class="check"><input type="checkbox" name="remove_logo" value="1"> Retirer</label>@endif
                </div>
            </div>
        </div>
        <input type="hidden" name="is_active" value="0">
        <input type="hidden" name="is_featured" value="0">
        <label class="check"><input type="checkbox" name="is_active" value="1" @checked(old('is_active', $brand->is_active))> Visible sur la boutique</label>
        <label class="check"><input type="checkbox" name="is_featured" value="1" @checked(old('is_featured', $brand->is_featured))> Mise en avant dans le bandeau « Nos marques de confiance » de l’accueil</label>
        <div class="form-actions">
            <a href="{{ route('admin.brands.index') }}" class="btn">Annuler</a>
            <button class="btn btn-primary">{{ $isNew ? 'Créer la marque' : 'Enregistrer' }}</button>
        </div>
    </form>
</section>
@endsection
