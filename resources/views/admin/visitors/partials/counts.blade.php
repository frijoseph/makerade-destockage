@if ($rows->isEmpty())
    <p class="empty">{{ $empty ?? 'Aucune donnée sur la période.' }}</p>
@else
    <div class="shares">
        @foreach ($rows as $row)
            <div class="share">
                <span class="share-n">{{ $row['name'] }}</span>
                <div class="bar"><i style="width: {{ $row['share'] ?? 0 }}%"></i></div>
                <b>{{ number_format($row['count'], 0, ',', ' ') }}@isset($row['share'])<small>{{ number_format($row['share'], 1, ',', ' ') }} %</small>@endisset</b>
            </div>
        @endforeach
    </div>
@endif
