@extends('admin.layouts.app')
@php
    use App\Support\Money;
    $periods = \App\Support\SalesReport::PERIODS;
    $labelOf = fn ($report): string => $report->label().' · '.$report->from->translatedFormat('j M Y').' → '.$report->to->translatedFormat('j M Y');
    $fmt = fn (float $value, bool $money): string => $money ? Money::format($value) : number_format($value, 0, ',', ' ');
    $delta = function (?float $change): string {
        if ($change === null) {
            return '<span class="cmp-delta">—</span>';
        }

        return '<span class="cmp-delta '.($change >= 0 ? 'is-up' : 'is-down').'">'.($change >= 0 ? '▲ +' : '▼ −').number_format(abs($change), 1, ',', ' ').' %</span>';
    };
@endphp

@section('title', 'Comparer deux périodes')
@section('heading', 'Comparer deux périodes')
@section('subheading', 'A : '.$labelOf($a).'  —  B : '.$labelOf($b))

@section('actions')
    <a href="{{ route('admin.reports.compare.excel', request()->query()) }}" class="btn"><x-admin.icon name="download" :size="16" /> <span class="lbl-long">Exporter Excel</span><span class="lbl-short">Excel</span></a>
    <a href="{{ route('admin.reports.compare.pdf', request()->query() + ['auto' => 1]) }}" target="_blank" rel="noopener" class="btn"><x-admin.icon name="printer" :size="16" /> <span class="lbl-long">Exporter PDF</span><span class="lbl-short">PDF</span></a>
    <a href="{{ route('admin.reports.index', request()->only(['period', 'from', 'to'])) }}" class="btn"><x-admin.icon name="chev-left" :size="18" /> Rapports</a>
@endsection

@section('content')
<section class="card">
    <form method="GET" class="cmp-form" data-cmp-form>
        @foreach (['' => ['A', $a], 'b_' => ['B', $b]] as $prefix => [$name, $report])
            <fieldset class="cmp-pick" data-cmp-pick>
                <legend>Période {{ $name }}</legend>
                <select name="{{ $prefix }}period" aria-label="Période {{ $name }}" data-cmp-select>
                    @foreach ($periods as $key => $label)
                        <option value="{{ $key }}" @selected($report->period === $key)>{{ $label }}</option>
                    @endforeach
                </select>
                <span class="cmp-dates" data-cmp-dates @if ($report->period !== 'custom') hidden @endif>
                    <input type="date" name="{{ $prefix }}from" value="{{ $report->from->format('Y-m-d') }}" max="{{ now()->format('Y-m-d') }}" aria-label="Du ({{ $name }})" @disabled($report->period !== 'custom')>
                    <span aria-hidden="true">→</span>
                    <input type="date" name="{{ $prefix }}to" value="{{ $report->to->format('Y-m-d') }}" max="{{ now()->format('Y-m-d') }}" aria-label="Au ({{ $name }})" @disabled($report->period !== 'custom')>
                </span>
            </fieldset>
        @endforeach
        <button class="btn btn-primary">Comparer</button>
    </form>
    @unless ($sameLength)
        <p class="hint" style="margin: 12px 0 0">Les deux périodes n’ont pas la même durée ({{ $a->days() }} j contre {{ $b->days() }} j) : comparez de préférence des durées identiques.</p>
    @endunless
</section>

<section class="kpis">
    @foreach ($metrics as $metric)
        <article class="kpi tone-violet">
            <p class="kpi-label">{{ $metric['label'] }}</p>
            <p class="kpi-value">{{ $fmt($metric['a'], $metric['money']) }}</p>
            <p class="kpi-caption">B : {{ $fmt($metric['b'], $metric['money']) }}</p>
            <p>{!! $delta($metric['change']) !!}</p>
        </article>
    @endforeach
</section>

@foreach ([
    ['Catégories (chiffre d’affaires)', $categories, true, 'Aucune vente de catégorie sur ces périodes.'],
    ['Moyens de paiement (chiffre d’affaires)', $payments, true, 'Aucun paiement sur ces périodes.'],
    ['Villes de livraison (chiffre d’affaires)', $cities, true, 'Aucune livraison sur ces périodes.'],
    ['Produits les plus vendus (articles)', $products, false, 'Aucun produit vendu sur ces périodes.'],
] as [$title, $rows, $money, $empty])
    @php $max = max(1, (float) $rows->max(fn ($row) => max($row['a'], $row['b']))); @endphp
    <section class="card">
        <header class="card-head"><h2>{{ $title }}</h2></header>
        @if ($rows->isEmpty())
            <p class="empty">{{ $empty }}</p>
        @else
            <div class="cmp-list">
                @foreach ($rows as $row)
                    <div class="cmp-row">
                        <span class="cmp-name">{{ $row['name'] }}</span>
                        <div class="cmp-bars">
                            <div class="bar"><i style="width: {{ round($row['a'] / $max * 100, 1) }}%"></i></div>
                            <div class="bar bar-b"><i style="width: {{ round($row['b'] / $max * 100, 1) }}%"></i></div>
                        </div>
                        <span class="cmp-vals"><b>{{ $fmt($row['a'], $money) }}</b><small>B : {{ $fmt($row['b'], $money) }}</small></span>
                        {!! $delta($row['change']) !!}
                    </div>
                @endforeach
            </div>
        @endif
    </section>
@endforeach

<p class="hint">Nouveaux clients : {{ $newCustomers[0] }} sur la période A, {{ $newCustomers[1] }} sur la période B. Barres foncées : période A ; barres claires : période B.</p>

<script @nonce>
document.querySelectorAll('[data-cmp-pick]').forEach(pick => {
    const select = pick.querySelector('[data-cmp-select]');
    const dates = pick.querySelector('[data-cmp-dates]');
    select.addEventListener('change', () => {
        const custom = select.value === 'custom';
        dates.hidden = !custom;
        dates.querySelectorAll('input').forEach(input => { input.disabled = !custom; });
    });
});
</script>
@endsection
