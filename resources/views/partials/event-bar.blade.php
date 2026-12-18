@foreach ($shop->eventLinks() as $ev)
    <a href="{{ $ev['url'] }}" class="evbar ev-fx-{{ $ev['effect'] }}" style="--ev-bg: {{ $ev['ribbon'] }}; --ev-ac: {{ $ev['accent'] }}">
        <span class="evbar-in container">
            <svg class="evbar-bolt" viewBox="0 0 24 24" width="20" height="20" aria-hidden="true"><path d="M13 2 4 14h6l-1 8 9-12h-6z" fill="currentColor"/></svg>
            <b class="evbar-name">{{ $ev['label'] }}</b>
            @if ($ev['badge'])<i class="evbar-badge">{{ $ev['badge'] }}</i>@endif
            @if ($ev['ends'])<span class="evbar-time" data-evend="{{ $ev['ends'] }}">Fin dans <b data-ev-t></b></span>@endif
            <span class="evbar-cta">Voir<x-icon name="chev-right" :size="14" /></span>
        </span>
    </a>
@endforeach
