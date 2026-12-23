@extends('admin.layouts.app')
@php
    use App\Support\Money;
    $colors = ['#6d5dfc', '#22b07d', '#f7931e', '#3b82f6', '#f2547d', '#a3a8b8'];
    $revenueTotal = (float) $byCategory->sum('value');
    $maxHour = max(1, max($rhythm['hours']));
    $maxDay = max(1, max($rhythm['weekdays']));
    $weekdayLabels = [1 => 'Lun', 2 => 'Mar', 3 => 'Mer', 4 => 'Jeu', 5 => 'Ven', 6 => 'Sam', 7 => 'Dim'];
    $query = request()->except('page');
@endphp

@section('title', 'Rapports')
@section('heading', 'Rapports et analyses')
@section('subheading', $report->label().' · '.$report->from->translatedFormat('j M Y').' → '.$report->to->translatedFormat('j M Y'))

@section('actions')
    <x-admin.period-filter :report="$report" :group="$group" :with-group="true" />
    <a href="{{ route('admin.reports.compare', collect($query)->only(['period', 'from', 'to'])->all()) }}" class="btn"><x-admin.icon name="trend-up" :size="16" /> <span class="lbl-long">Comparer</span><span class="lbl-short">Comparer</span></a>
    <form method="POST" action="{{ route('admin.reports.mail') }}" data-confirm="Le rapport affiché sera envoyé par e-mail aux destinataires configurés (ou à vous)." data-confirm-title="Envoyer le rapport ?" data-confirm-button="Oui, envoyer">
        @csrf
        @foreach (collect($query)->only(['period', 'from', 'to', 'group']) as $name => $value)<input type="hidden" name="{{ $name }}" value="{{ $value }}">@endforeach
        <button class="btn"><x-admin.icon name="mail" :size="16" /> <span class="lbl-long">Envoyer par e-mail</span><span class="lbl-short">E-mail</span></button>
    </form>
    <a href="{{ route('admin.reports.pdf', $query + ['auto' => 1]) }}" target="_blank" rel="noopener" class="btn"><x-admin.icon name="printer" :size="16" /> <span class="lbl-long">Exporter PDF</span><span class="lbl-short">PDF</span></a>
    <a href="{{ route('admin.reports.excel', $query) }}" class="btn"><x-admin.icon name="download" :size="16" /> <span class="lbl-long">Exporter Excel</span><span class="lbl-short">Excel</span></a>
    <a href="{{ route('admin.reports.export', $query) }}" class="btn"><x-admin.icon name="download" :size="16" /> <span class="lbl-long">Exporter CSV</span><span class="lbl-short">CSV</span></a>
@endsection

@section('content')
<section class="kpis">
    <x-admin.kpi tone="violet" icon="wallet" label="Chiffre d’affaires" :value="Money::format($totals['revenue'])" :change="$totals['revenue_change']" caption="vs période précédente" :spark="$dailyRevenue->values()->all()" />
    <x-admin.kpi tone="green" icon="cart" label="Commandes confirmées" :value="number_format($totals['orders'], 0, ',', ' ')" :change="$totals['orders_change']" caption="vs période précédente" :spark="$dailyOrders->values()->all()" />
    <x-admin.kpi tone="orange" icon="pie" label="Panier moyen" :value="Money::format($totals['average_basket'])" :change="$totals['average_basket_change']" caption="vs période précédente" :spark="$dailyRevenue->values()->all()" />
    <x-admin.kpi tone="blue" icon="box" label="Articles vendus" :value="number_format($totals['units'], 0, ',', ' ')" :caption="$newCustomers.' nouveau(x) client(s)'" />
</section>

<section class="card">
    <header class="card-head"><h2>Analyse intelligente</h2><span class="chip">{{ $insights->count() }} point(s)</span></header>
    <div class="insights">
        @forelse ($insights as $insight)
            @if ($insight['url'])<a href="{{ $insight['url'] }}" class="insight tone-{{ $insight['tone'] }}">@else<div class="insight tone-{{ $insight['tone'] }}">@endif
                <span class="insight-ic"><x-admin.icon :name="$insight['icon']" :size="18" :stroke="2" /></span>
                <span class="insight-tx"><b>{{ $insight['title'] }}</b><small>{{ $insight['text'] }}</small></span>
            @if ($insight['url'])</a>@else</div>@endif
        @empty
            <p class="empty">Pas assez de données pour analyser cette période.</p>
        @endforelse
    </div>
</section>

<section class="card">
    <header class="card-head"><h2>Évolution des ventes</h2><span class="chip">{{ ['day' => 'Par jour', 'week' => 'Par semaine', 'month' => 'Par mois'][$group] }}</span></header>
    <x-admin.line-chart :series="$timeline->mapWithKeys(fn ($row) => [$row['key'] => $row['revenue']])->all()" :cumulative="false" />
    <div class="table-wrap">
        <table class="table">
            <thead><tr><th>Période</th><th class="num">Commandes</th><th class="num">Articles</th><th class="num">Panier moyen</th><th class="num">Chiffre d’affaires</th></tr></thead>
            <tbody>
            @forelse ($timeline as $row)
                <tr>
                    <td class="strong">{{ $row['label'] }}</td>
                    <td class="num">{{ $row['orders'] }}</td>
                    <td class="num">{{ $row['units'] }}</td>
                    <td class="num">{{ Money::format($row['average']) }}</td>
                    <td class="num strong">{{ Money::format($row['revenue']) }}</td>
                </tr>
            @empty
                <tr><td colspan="5" class="empty">Aucune vente sur la période.</td></tr>
            @endforelse
            </tbody>
            @if ($timeline->isNotEmpty())
                <tfoot><tr><th>Total</th><th class="num">{{ $timeline->sum('orders') }}</th><th class="num">{{ $timeline->sum('units') }}</th><th class="num">{{ Money::format($totals['average_basket']) }}</th><th class="num">{{ Money::format($timeline->sum('revenue')) }}</th></tr></tfoot>
            @endif
        </table>
    </div>
</section>

<section class="grid-2">
    <article class="card">
        <header class="card-head"><h2>Ventes par catégorie</h2></header>
        @if ($byCategory->isEmpty())
            <p class="empty">Aucune vente sur la période.</p>
        @else
            <div class="donut-wrap">
                <x-admin.donut :slices="$byCategory->all()" :center-value="Money::compact($revenueTotal)" center-label="Total" />
                <ul class="legend">
                    @foreach ($byCategory as $i => $slice)
                        <li><i style="background: {{ $colors[$i % 6] }}"></i><span>{{ $slice['name'] }}</span><b>{{ Money::format($slice['value']) }}</b><small>{{ number_format($slice['share'], 1, ',', ' ') }} %</small></li>
                    @endforeach
                </ul>
            </div>
        @endif
    </article>

    <article class="card">
        <header class="card-head"><h2>Ventes par marque</h2></header>
        @include('admin.reports.partials.share-list', ['rows' => $byBrand, 'extra' => fn ($row) => $row['units'].' vendus'])
    </article>
</section>

<section class="grid-2">
    <article class="card">
        <header class="card-head"><h2>Moyens de paiement</h2></header>
        @include('admin.reports.partials.share-list', ['rows' => $byPayment, 'extra' => fn ($row) => $row['orders'].' cmd'])
    </article>
    <article class="card">
        <header class="card-head"><h2>Canaux de vente</h2></header>
        @include('admin.reports.partials.share-list', ['rows' => $byChannel, 'extra' => fn ($row) => $row['orders'].' cmd'])
    </article>
</section>

<section class="grid-2">
    <article class="card">
        <header class="card-head"><h2>Villes de livraison</h2></header>
        @include('admin.reports.partials.share-list', ['rows' => $byCity, 'extra' => fn ($row) => $row['orders'].' cmd'])
    </article>

    <article class="card">
        <header class="card-head"><h2>Suivi des commandes</h2><span class="chip">{{ $operations['received'] }} reçue(s)</span></header>
        <div class="ops">
            <a href="{{ route('admin.orders.index', ['status' => 'pending']) }}"><b>{{ $operations['pending'] }}</b><small>en attente · {{ Money::format($operations['pending_amount']) }}</small></a>
            <a href="{{ route('admin.orders.index', ['status' => 'cancelled']) }}"><b>{{ $operations['cancelled'] }}</b><small>annulée(s) · {{ number_format($operations['cancel_rate'], 1, ',', ' ') }} %</small></a>
            <div><b>{{ Money::format($operations['collected']) }}</b><small>encaissé (commandes payées)</small></div>
            <div><b>{{ $operations['unpaid_delivered'] }}</b><small>livrée(s) mais non payée(s)</small></div>
        </div>
        @php $statusTotal = max(1, $statusCounts->sum()); @endphp
        <div class="hbars">
            @foreach (\App\OrderStatus::cases() as $status)
                <a href="{{ route('admin.orders.index', ['status' => $status->value]) }}" class="hbar tone-{{ $status->tone() }}">
                    <span>{{ $status->label() }}</span>
                    <div class="bar"><i style="width: {{ round($statusCounts[$status->value] / $statusTotal * 100) }}%"></i></div>
                    <b>{{ $statusCounts[$status->value] }}</b>
                </a>
            @endforeach
        </div>
    </article>
</section>

<section class="grid-2">
    <article class="card">
        <header class="card-head"><h2>Jours de la semaine</h2><span class="chip">commandes reçues</span></header>
        <div class="cols cols-7">
            @foreach ($rhythm['weekdays'] as $day => $count)
                <div title="{{ $count }} commande(s)"><i style="height: {{ round($count / $maxDay * 100) }}%"></i><small>{{ $weekdayLabels[$day] }}</small><b>{{ $count }}</b></div>
            @endforeach
        </div>
    </article>
    <article class="card">
        <header class="card-head"><h2>Heures de la journée</h2><span class="chip">commandes reçues</span></header>
        <div class="cols cols-24">
            @foreach ($rhythm['hours'] as $hour => $count)
                <div title="{{ $hour }} h : {{ $count }} commande(s)"><i style="height: {{ round($count / $maxHour * 100) }}%"></i><small>{{ $hour % 3 === 0 ? $hour : '' }}</small></div>
            @endforeach
        </div>
    </article>
</section>

<section class="card">
    <header class="card-head"><h2>Meilleurs produits</h2><span class="chip">{{ $report->label() }}</span></header>
    @forelse ($topProducts as $i => $product)
        <div class="rank">
            <span class="rank-n">{{ $i + 1 }}</span>
            <span class="rank-img">@if ($product['image'])<img src="{{ $product['image'] }}" alt="" width="42" height="42" loading="lazy">@else<x-admin.icon name="box" :size="18" />@endif</span>
            <span class="rank-tx"><b>{{ $product['name'] }}</b><small>{{ $product['variant'] }}</small></span>
            <span class="rank-v"><b>{{ $product['units'] }} vendus</b><small>{{ Money::format($product['revenue']) }}</small></span>
        </div>
    @empty
        <p class="empty">Aucune vente sur la période.</p>
    @endforelse
</section>
@endsection
