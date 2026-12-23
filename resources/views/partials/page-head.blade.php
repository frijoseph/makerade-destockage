<section class="phead">
    <div class="container">
        <nav class="crumbs" aria-label="Fil d'Ariane"><a href="{{ route('home') }}">Accueil</a><x-icon name="chev-right" :size="14" />@foreach ($crumbs ?? [] as $crumb)<a href="{{ $crumb[1] }}">{{ $crumb[0] }}</a><x-icon name="chev-right" :size="14" />@endforeach<span>{{ $title }}</span></nav>
        <h1 class="reveal">{{ $title }}</h1>
        @isset($sub)<p class="reveal">{{ $sub }}</p>@endisset
    </div>
</section>
