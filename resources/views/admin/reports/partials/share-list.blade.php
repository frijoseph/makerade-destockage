@php use App\Support\Money; @endphp
@if ($rows->isEmpty())
    <p class="empty">Aucune vente sur la période.</p>
@else
    <div class="shares">
        @foreach ($rows as $row)
            <div class="share">
                <span class="share-n">{{ $row['name'] }}<small>{{ $extra($row) }}</small></span>
                <div class="bar"><i style="width: {{ $row['share'] }}%"></i></div>
                <b>{{ Money::format($row['value']) }}<small>{{ number_format($row['share'], 1, ',', ' ') }} %</small></b>
            </div>
        @endforeach
    </div>
@endif
