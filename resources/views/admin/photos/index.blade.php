@extends('admin.layouts.app')
@php
    use App\Models\ProductPhotoEdit;
    use App\Support\Media\ProductPhotoStudio;

    $states = [
        '' => 'Tous les états',
        'none' => 'Non traités',
        'any' => 'Déjà traités',
        'pending' => 'À valider',
        'warnings' => 'À valider avec alerte',
        'risky' => 'À valider : détourage peu fiable',
        'busy' => 'Fond non uni (photo de mur, rayon…)',
        'approved' => 'Validés (en ligne)',
        'rejected' => 'Refusés',
        'reverted' => 'Originaux rétablis',
        'skipped' => 'Non traitables (laissées intactes)',
    ];
    $tones = ['pending' => 'amber', 'approved' => 'green', 'rejected' => 'red', 'reverted' => 'slate', 'skipped' => 'orange'];
@endphp

@section('title', 'Fond des photos')
@section('heading', 'Fond des photos')
@section('subheading', 'Remplacez le fond des photos produit par un fond neutre : vous comparez avant / après et vous validez avant toute mise en ligne.')
@section('actions')
    <a href="{{ route('admin.settings.edit', 'media') }}" class="btn act-secondary"><x-admin.icon name="settings" :size="17" /> Réglages par défaut</a>
@endsection

@section('content')
<div data-photos
     data-urls="{{ json_encode(['process' => route('admin.photos.process', ['product' => '__id__']), 'bulk' => route('admin.photos.bulk'), 'ids' => route('admin.photos.ids'), 'export' => route('admin.photos.export'), 'mask' => route('admin.photos.mask', ['product' => '__id__']), 'show' => route('admin.photos.show', ['product' => '__id__'])]) }}">

    <section class="stat-grid">
        <x-admin.stat tone="slate" icon="image" label="Non traités" :value="$counts['none']" :href="route('admin.photos.index', ['state' => 'none'])" />
        <x-admin.stat tone="orange" icon="eye" label="À valider" :value="$counts['pending']" :href="route('admin.photos.index', ['state' => 'pending'])" />
        <x-admin.stat tone="red" icon="alert" label="À valider avec alerte" :value="$counts['warnings']" :href="route('admin.photos.index', ['state' => 'warnings'])" />
        <x-admin.stat tone="green" icon="check" label="Validés (en ligne)" :value="$counts['approved']" :href="route('admin.photos.index', ['state' => 'approved'])" />
    </section>

    <section class="card" style="margin-top: 18px">
        <h2 class="ph-title">Réglages du traitement</h2>
        <p class="muted ph-lead">Ces réglages s’appliquent au traitement lancé depuis cette page (un produit ou un lot). Vous pourrez les affiner produit par produit.</p>
        <form class="ph-options" data-photo-options onsubmit="return false">
            @include('admin.photos._options', ['options' => $options, 'compact' => true])
        </form>
    </section>

    <section class="card" style="margin-top: 18px">
        <form method="GET" class="toolbar fold-toolbar" data-filters style="margin-bottom: 14px">
            <label class="search grow">
                <x-admin.icon name="search" :size="18" />
                <span class="sr-only">Rechercher</span>
                <input type="search" name="q" value="{{ request('q') }}" data-label="Recherche" placeholder="Nom, format ou référence" autocomplete="off">
            </label>
            <button type="button" class="btn filters-toggle" aria-expanded="false" data-filters-toggle><x-admin.icon name="filter" :size="16" /> Filtres</button>
            <select name="state" aria-label="État" data-label="État">
                @foreach ($states as $value => $label)
                    <option value="{{ $value }}" @selected((string) request('state') === (string) $value)>{{ $label }}</option>
                @endforeach
            </select>
            <select name="category" aria-label="Catégorie" data-label="Catégorie">
                <option value="">Toutes les catégories</option>
                @foreach ($categories as $category)
                    <option value="{{ $category->id }}" @selected((string) request('category') === (string) $category->id)>{{ $category->name }}</option>
                @endforeach
            </select>
            <select name="brand" aria-label="Marque" data-label="Marque">
                <option value="">Toutes les marques</option>
                <option value="none" @selected(request('brand') === 'none')>Sans marque</option>
                @foreach ($brands as $brand)
                    <option value="{{ $brand->id }}" @selected((string) request('brand') === (string) $brand->id)>{{ $brand->name }}</option>
                @endforeach
            </select>
            <select name="photo" aria-label="Photo" data-label="Photo">
                <option value="">Avec ou sans photo</option>
                <option value="with" @selected(request('photo') === 'with')>Photo ajoutée par vous</option>
                <option value="without" @selected(request('photo') === 'without')>Sans photo ajoutée</option>
            </select>
            <select name="status" aria-label="Visibilité" data-label="Visibilité">
                <option value="">Actifs et masqués</option>
                <option value="active" @selected(request('status') === 'active')>Actifs</option>
                <option value="inactive" @selected(request('status') === 'inactive')>Masqués</option>
            </select>
            <select name="sort" aria-label="Tri" data-label="Tri">
                <option value="">Nom (A-Z)</option>
                @foreach (['category' => 'Catégorie', 'processed' => 'Dernier traitement', 'recent' => 'Plus récents'] as $value => $label)
                    <option value="{{ $value }}" @selected(request('sort') === $value)>{{ $label }}</option>
                @endforeach
            </select>
            <button class="btn">Filtrer</button>
        </form>

        <div class="ph-bar" data-photo-bar>
            <label class="ph-all"><input type="checkbox" data-photo-all> <span>Tout cocher (page)</span></label>
            <button type="button" class="btn btn-sm" data-photo-all-filtered>Cocher les {{ $total }} résultats filtrés</button>
            <span class="muted" data-photo-count>0 sélectionné(s)</span>
            <span class="ph-bar-actions">
                <button type="button" class="btn btn-sm" data-photo-export title="Zip des photos cochées, à passer dans l’outil de détourage local"><x-admin.icon name="download" :size="15" /> Exporter pour le modèle</button>
                <button type="button" class="btn btn-sm" data-photo-import title="Choisissez tous les masques PNG produits par l’outil"><x-admin.icon name="upload" :size="15" /> Importer les masques</button>
                <input type="file" accept="image/png" multiple hidden data-photo-import-input>
                <button type="button" class="btn btn-sm btn-primary" data-photo-do="process"><x-admin.icon name="sparkles" :size="15" /> Traiter la sélection</button>
                <button type="button" class="btn btn-sm" data-photo-do="approve"><x-admin.icon name="check" :size="15" /> Valider</button>
                <button type="button" class="btn btn-sm" data-photo-do="reject"><x-admin.icon name="x" :size="15" /> Refuser</button>
                <button type="button" class="btn btn-sm" data-photo-do="revert">Rétablir l’original</button>
            </span>
        </div>
        <div class="ph-progress" data-photo-progress hidden>
            <div class="ph-progress-head"><strong data-photo-progress-label>Traitement…</strong><button type="button" class="btn btn-sm" data-photo-cancel>Arrêter</button></div>
            <div class="ph-progress-track"><span data-photo-progress-bar></span></div>
            <ul class="ph-progress-log" data-photo-log></ul>
        </div>

        <div class="table-wrap">
            <table class="table ph-table">
                <thead><tr><th class="ph-check"><span class="sr-only">Sélection</span></th><th>Produit</th><th>Avant</th><th>Après</th><th>État</th><th class="actions"><span class="sr-only">Actions</span></th></tr></thead>
                <tbody>
                @forelse ($products as $product)
                    @php
                        $edit = $product->photoEdit;
                        $hasPhoto = ProductPhotoStudio::hasPhoto($product);
                        $before = $edit?->source_url ?? $product->image_url;
                        $after = $edit?->preview_url ?? $edit?->applied_url;
                    @endphp
                    <tr data-photo-row="{{ $product->id }}">
                        <td class="ph-check"><input type="checkbox" value="{{ $product->id }}" data-photo-check aria-label="Sélectionner {{ $product->name }}" @disabled(! $hasPhoto)></td>
                        <td>
                            <a href="{{ route('admin.photos.show', $product) }}" class="strong">{{ $product->name }}</a>
                            <small class="ph-sub">{{ $product->variant }} · {{ $product->category?->name }}@if ($product->brand) · {{ $product->brand->name }}@endif</small>
                        </td>
                        <td>@if ($before)<a href="{{ route('admin.photos.show', $product) }}" class="ph-thumb"><img src="{{ $before }}" alt="Photo d’origine de {{ $product->name }}" loading="lazy"></a>@else<span class="ph-thumb ph-none">Pas de photo</span>@endif</td>
                        <td data-photo-after>@if ($after)<a href="{{ route('admin.photos.show', $product) }}" class="ph-thumb"><img src="{{ $after }}" alt="Photo traitée de {{ $product->name }}" loading="lazy"></a>@else<span class="ph-thumb ph-none">—</span>@endif</td>
                        <td data-photo-state>
                            @if ($edit)
                                <x-admin.badge :tone="$tones[$edit->status] ?? 'slate'">{{ $edit->statusLabel() }}</x-admin.badge>
                                @if ($edit->status === ProductPhotoEdit::PENDING && $edit->warnings)<x-admin.badge tone="red">Alerte</x-admin.badge>@endif
                                @if ($edit->cropped_only)<small class="ph-sub">Recadrage seul</small>@endif
                                @if ($edit->risky && $edit->status === ProductPhotoEdit::PENDING)<x-admin.badge tone="red">Peu fiable</x-admin.badge>@endif
                                @if ($edit->busy_background)<x-admin.badge tone="orange">Fond non uni</x-admin.badge>@endif
                            @else
                                <x-admin.badge tone="slate">Non traité</x-admin.badge>
                            @endif
                        </td>
                        <td class="actions">
                            <a href="{{ route('admin.photos.show', $product) }}" class="btn btn-sm">{{ $edit?->status === ProductPhotoEdit::PENDING ? 'Examiner' : 'Ouvrir' }}</a>
                        </td>
                    </tr>
                @empty
                    <tr><td colspan="6" class="empty">Aucun produit ne correspond à ces filtres.</td></tr>
                @endforelse
                </tbody>
            </table>
        </div>
        {{ $products->links() }}
    </section>
</div>
@endsection

@push('scripts')
<script src="{{ asset('js/admin-photos.js') }}?v={{ filemtime(public_path('js/admin-photos.js')) }}" defer></script>
@endpush
