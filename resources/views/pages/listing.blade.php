@extends('layouts.app')
@section('title', $title)

@section('content')
@include('partials.page-head')
<section class="container section tight">
    <div class="toolbar reveal">
        <div class="chips">
            <a href="{{ route(Route::currentRouteName()) }}" class="chip {{ !$cat || $cat === 'all' ? 'on' : '' }}">Tous</a>
            @foreach ($categories as $c)
                <a href="{{ route(Route::currentRouteName(), ['cat' => $c['slug']]) }}" class="chip {{ ($cat ?? '') === $c['slug'] ? 'on' : '' }}">{{ $c['slug'] === 'all' ? 'Tous' : $c['name'] }}</a>
            @endforeach
        </div>
        <label class="sort"><span>Trier par</span>
            <select id="sortSel" data-nav-param="sort">
                @foreach (['default' => 'En vedette', 'low' => 'Prix croissant', 'high' => 'Prix décroissant', 'off' => 'Plus grosse remise'] as $value => $label)
                    <option value="{{ $value }}" @selected($sort === $value)>{{ $label }}</option>
                @endforeach
            </select>
        </label>
    </div>
    <p class="count"><b>{{ $total }}</b> {{ $total > 1 ? 'produits trouvés' : 'produit trouvé' }}
        <label class="perpage">· Par page
            <select data-nav-param="per">@foreach ([12, 24, 48, 96] as $n)<option value="{{ $n }}" @selected($perPage === $n)>{{ $n }}</option>@endforeach</select>
        </label></p>

    @if (count($products))
    <div class="pgrid" id="pgrid">
        @foreach ($products as $p)
            <div class="grid-item" data-price="{{ $p['price'] }}" data-off="{{ $p['off'] }}" data-idx="{{ $loop->index }}"><x-product-card :p="$p" /></div>
        @endforeach
    </div>
    {{ $paginator->links('partials.pager') }}
    @else
    <div class="empty"><x-icon name="search" :size="44" :stroke="1.3" /><h3>Aucun produit trouvé</h3><p>Essayez une autre catégorie ou un autre mot-clé.</p><a class="btn btn-primary" href="{{ route('shop') }}">Voir tous les produits</a></div>
    @endif
</section>
@endsection
