@if (! empty($item['image']))
    <img class="ann-gif" src="{{ $item['image'] }}" alt="" height="22" loading="lazy">
@else
    <span class="ann-ic ann-ic-{{ $item['icon'] }}" aria-hidden="true"><x-icon :name="$item['icon']" :size="16" :stroke="2" /></span>
@endif
