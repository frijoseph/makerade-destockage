@extends('layouts.app')
@section('title', $shop->text('sites_title'))

@section('content')
@php $title = $shop->text('sites_title'); $sub = $shop->text('sites_intro'); @endphp
@include('partials.page-head')
<section class="container section tight">
    <div class="sites-grid">
        @foreach ($shop->sites() as $site)
            <article class="site-card reveal" style="--d:{{ $loop->index * 70 }}ms">
                <div class="site-img">
                    @if ($site['image'])
                        <img src="{{ $site['image'] }}" alt="{{ $site['name'] }}" loading="lazy">
                    @else
                        <x-icon name="globe" :size="44" :stroke="1.4" />
                    @endif
                </div>
                <h3>{{ $site['name'] }}</h3>
                @if ($site['address'])<small class="site-address"><x-icon name="pin" :size="14" /> {{ $site['address'] }}</small>@elseif ($site['host'])<small>{{ $site['host'] }}</small>@endif
                @if ($site['description'])<p style="white-space:pre-line">{{ $site['description'] }}</p>@endif
                @if ($site['url'])<a class="btn" href="{{ $site['url'] }}" target="_blank" rel="noopener">{{ $shop->text('sites_button') }} <x-icon name="arrow-right" :size="16" /></a>@endif
            </article>
        @endforeach
    </div>
</section>
@endsection
