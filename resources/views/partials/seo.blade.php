@php
    $pageTitle = $seo->documentTitle(trim($__env->yieldContent('title')));
    $robots = $seo->robots();
    $graph = $seo->graph();
@endphp
    <title>{{ $pageTitle }}</title>
    <meta name="description" content="{{ $seo->metaDescription() }}">
    <meta name="robots" content="{{ $robots }}">
    <link rel="canonical" href="{{ $seo->canonical() }}">
    <link rel="alternate" hreflang="{{ str_replace('_', '-', app()->getLocale()) }}" href="{{ $seo->canonical() }}">
@if (filled($shop->seo_google_verification))
    <meta name="google-site-verification" content="{{ $shop->seo_google_verification }}">
@endif
@if (filled($shop->seo_bing_verification))
    <meta name="msvalidate.01" content="{{ $shop->seo_bing_verification }}">
@endif
    <meta property="og:site_name" content="{{ $shop->shop_name }}">
    <meta property="og:locale" content="{{ app()->getLocale() === 'fr' ? 'fr_FR' : str_replace('-', '_', app()->getLocale()) }}">
    <meta property="og:type" content="{{ $seo->type }}">
    <meta property="og:title" content="{{ $pageTitle }}">
    <meta property="og:description" content="{{ $seo->metaDescription() }}">
    <meta property="og:url" content="{{ $seo->canonical() }}">
    <meta property="og:image" content="{{ $seo->metaImage() }}">
    <meta name="twitter:card" content="summary_large_image">
    <meta name="twitter:title" content="{{ $pageTitle }}">
    <meta name="twitter:description" content="{{ $seo->metaDescription() }}">
    <meta name="twitter:image" content="{{ $seo->metaImage() }}">
@if (filled($shop->seo_twitter))
    <meta name="twitter:site" content="{{ '@'.ltrim($shop->seo_twitter, '@') }}">
@endif
@if ($graph !== [])
    <script type="application/ld+json">{!! json_encode(['@@context' => 'https://schema.org', '@graph' => $graph], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_HEX_TAG | JSON_HEX_AMP) !!}</script>
@endif
