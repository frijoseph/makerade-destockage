@php $networks = $shop->socialNetworks(); @endphp
@if ($networks !== [])
    @if (($variant ?? 'footer') === 'contact')
        <div class="social-btns">
            @foreach ($networks as $network)
                <a href="{{ $network['url'] }}" target="_blank" rel="noopener noreferrer me" class="sb sb-{{ $network['key'] }}"><x-icon :name="$network['key']" :size="20" /><span>{{ $network['label'] }}</span></a>
            @endforeach
        </div>
    @else
        <div class="social">
            @foreach ($networks as $network)
                <a href="{{ $network['url'] }}" target="_blank" rel="noopener noreferrer me" aria-label="{{ $network['label'] }}" title="{{ $network['label'] }}"><x-icon :name="$network['key']" :size="20" /></a>
            @endforeach
        </div>
    @endif
@endif
