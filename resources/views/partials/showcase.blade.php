@php
    $showcaseItems = array_values(array_filter((array) $shop->showcase_items, fn ($item) => in_array($item['kind'] ?? '', ['truck', 'sponge', 'machine'], true)));
@endphp
@if ($shop->showcase_enabled && count($showcaseItems))
<section class="container fsec showcase">
    @if ($shop->showcase_title)<h2 class="reveal">{{ $shop->interpolate($shop->showcase_title) }}</h2>@endif
    <div class="shw-grid">
        @foreach ($showcaseItems as $i => $item)
            @php $href = ! empty($item['url']) ? $shop->link($item['url']) : null; @endphp
            <{{ $href ? 'a' : 'div' }} class="shw-pn reveal" @if ($href) href="{{ $href }}" @endif style="--d: {{ $i * 90 }}ms">
                <svg class="shw-art" viewBox="0 0 300 150" role="img" aria-label="{{ $item['title'] ?? '' }}">
                    @if ($item['kind'] === 'truck')
                        <rect width="300" height="150" fill="#dff1ec"/>
                        <g class="shw-par"><g id="shwScene{{ $i }}"><circle cx="40" cy="78" r="22" fill="#2f9e7a"/><rect x="37" y="92" width="6" height="22" fill="#6b4a2b"/><rect x="120" y="70" width="46" height="44" fill="#fff"/><path d="M114 72l29-26 29 26z" fill="#c2455f"/><rect x="136" y="90" width="14" height="24" fill="#8fb8d8"/><circle cx="230" cy="82" r="18" fill="#3aa982"/><rect x="227" y="94" width="6" height="20" fill="#6b4a2b"/></g><use href="#shwScene{{ $i }}" x="300"/></g>
                        <rect y="112" width="300" height="38" fill="#2b3a36"/><line class="shw-road" x1="0" y1="132" x2="300" y2="132" stroke="#fff" stroke-width="3"/>
                        <g class="shw-wind"><line x1="70" y1="86" x2="92" y2="86" stroke="#fff" stroke-width="3" stroke-linecap="round"/></g><g class="shw-wind"><line x1="62" y1="98" x2="88" y2="98" stroke="#fff" stroke-width="3" stroke-linecap="round"/></g><g class="shw-wind"><line x1="74" y1="108" x2="94" y2="108" stroke="#fff" stroke-width="3" stroke-linecap="round"/></g>
                        <g class="shw-truck"><rect x="96" y="66" width="90" height="48" rx="6" fill="#f59e0b"/><rect x="108" y="78" width="40" height="8" rx="4" fill="#fff" opacity=".9"/><rect x="108" y="92" width="26" height="6" rx="3" fill="#fff" opacity=".6"/><path d="M186 80h22l14 16v18h-36z" fill="var(--g, #0b7a63)"/><path d="M192 85h14l9 11h-23z" fill="#bfe8ff"/>
                            @foreach ([120, 204] as $wx)<circle cx="{{ $wx }}" cy="116" r="11" fill="#1c2b27"/><g class="shw-wheel"><circle cx="{{ $wx }}" cy="116" r="4" fill="#9fb3ab"/><path d="M{{ $wx }} 109v14M{{ $wx - 7 }} 116h14" stroke="#9fb3ab" stroke-width="2"/></g>@endforeach
                        </g>
                    @elseif ($item['kind'] === 'sponge')
                        <rect width="300" height="150" fill="#e8f1fb"/>
                        <circle cx="150" cy="78" r="54" fill="#fff" stroke="#cfd9e3" stroke-width="4"/><circle cx="150" cy="78" r="36" fill="none" stroke="#e3eaf0" stroke-width="3"/>
                        <g class="shw-dirt" fill="#a86f3b"><ellipse cx="128" cy="66" rx="13" ry="8"/><ellipse cx="164" cy="90" rx="16" ry="9"/><ellipse cx="150" cy="58" rx="9" ry="6"/><ellipse cx="136" cy="96" rx="10" ry="6"/><ellipse cx="176" cy="68" rx="8" ry="6"/></g>
                        <g class="shw-sponge"><rect width="58" height="34" rx="9" fill="#f5c542"/><rect y="22" width="58" height="12" rx="6" fill="#1fa36b"/><circle cx="14" cy="10" r="3" fill="#d9a21b"/><circle cx="32" cy="8" r="2.5" fill="#d9a21b"/><circle cx="44" cy="14" r="3" fill="#d9a21b"/></g>
                        @foreach ([[120, 52, '#f59e0b', 0], [176, 100, '#0b7a63', .25], [150, 40, '#3b82f6', .5]] as [$sx, $sy, $sc, $sd])
                            <g transform="translate({{ $sx }} {{ $sy }})"><path class="shw-spark" style="animation-delay: {{ $sd }}s" d="M0-10L2-2 10 0 2 2 0 10-2 2-10 0-2-2z" fill="{{ $sc }}"/></g>
                        @endforeach
                    @else
                        <rect width="300" height="150" fill="#fdf1f4"/>
                        <defs><clipPath id="shwDoor{{ $i }}"><circle cx="150" cy="82" r="32"/></clipPath></defs>
                        <g class="shw-float"><rect x="40" y="48" width="38" height="58" rx="12" fill="#e0457b"/><rect x="52" y="36" width="14" height="14" rx="3" fill="#1c2b27"/><rect x="46" y="66" width="26" height="22" rx="5" fill="#fff" opacity=".92"/></g>
                        <g class="shw-float" style="animation-delay: -1.2s"><rect x="226" y="58" width="44" height="50" rx="10" fill="#3aa6d9"/><rect x="232" y="48" width="32" height="12" rx="4" fill="#1c2b27"/><rect x="233" y="72" width="30" height="22" rx="5" fill="#fff" opacity=".92"/></g>
                        <rect x="98" y="14" width="104" height="128" rx="14" fill="#fff" stroke="#c9d3d8" stroke-width="3"/><circle cx="116" cy="30" r="5" fill="var(--g, #0b7a63)"/><rect x="170" y="25" width="20" height="10" rx="5" fill="#e4eaed"/>
                        <circle cx="150" cy="82" r="38" fill="#8aa4b5"/><circle cx="150" cy="82" r="32" fill="#cfe6ff"/>
                        <g clip-path="url(#shwDoor{{ $i }})"><g class="shw-drum"><rect x="130" y="74" width="26" height="16" rx="3" fill="#e0457b"/><rect x="148" y="86" width="24" height="14" rx="3" fill="#f5c542"/><rect x="140" y="60" width="22" height="14" rx="3" fill="#3b82f6"/><rect x="156" y="68" width="14" height="14" rx="3" fill="#1fa36b"/></g>
                            @foreach ([[136, 104, 4], [152, 108, 3], [166, 102, 5], [146, 110, 2.5]] as $bi => [$bx, $by, $br])<circle class="shw-bub" style="animation-delay: -{{ $bi * .7 }}s" cx="{{ $bx }}" cy="{{ $by }}" r="{{ $br }}" fill="#fff" opacity=".9"/>@endforeach
                        </g>
                        @foreach ([[118, 10, 7], [150, 6, 5], [186, 10, 8]] as $fi => [$fx, $fy, $fr])<circle class="shw-foam" style="animation-delay: -{{ $fi * 1.1 }}s" cx="{{ $fx }}" cy="{{ $fy }}" r="{{ $fr }}" fill="#fff" stroke="#bfe3ee"/>@endforeach
                    @endif
                </svg>
                <span class="shw-txt"><b>{{ $shop->interpolate($item['title'] ?? '') }}</b>@if (! empty($item['text']))<small>{{ $shop->interpolate($item['text']) }}</small>@endif</span>
            </{{ $href ? 'a' : 'div' }}>
        @endforeach
    </div>
</section>
@endif
