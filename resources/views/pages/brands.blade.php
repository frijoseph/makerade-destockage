@extends('layouts.app')
@section('title', 'Marques')

@section('content')
@php $title = $shop->text('page_brands_title'); $sub = $shop->text('page_brands_intro'); @endphp
@include('partials.page-head')
<section class="container section tight">
    <div class="brand-grid">
        @foreach ($brands as $i => $b)
            <div class="brand-card reveal" style="--d: {{ $i * 50 }}ms">
                <x-brand-logo :b="$b" />
                @php $count = collect($products)->where('brand', $b['name'])->count(); @endphp
                <span>{{ $count }} {{ $count > 1 ? 'produits' : 'produit' }}</span>
            </div>
        @endforeach
    </div>
</section>
@endsection
