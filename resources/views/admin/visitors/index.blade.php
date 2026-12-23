@extends('admin.layouts.app')
@php
    use App\Models\VisitEvent;
    use App\Support\Money;
    $max = fn ($rows, $key = 'count') => max(1, (int) collect($rows)->max($key));
    $maxHour = max(1, max($rhythm['hours']));
    $maxDay = max(1, max($rhythm['weekdays']));
    $weekdayLabels = [1 => 'Lun', 2 => 'Mar', 3 => 'Mer', 4 => 'Jeu', 5 => 'Ven', 6 => 'Sam', 7 => 'Dim'];
    $duration = $totals['avg_seconds'] >= 60 ? intdiv($totals['avg_seconds'], 60).' min '.str_pad((string) ($totals['avg_seconds'] % 60), 2, '0', STR_PAD_LEFT).' s' : $totals['avg_seconds'].' s';
    $sparkVisits = $daily->pluck('visits')->all();
@endphp

@section('title', 'Visiteurs')
@section('heading', 'Visiteurs et comportement')
@section('subheading', $period->label().' · '.$period->from->translatedFormat('j M Y').' → '.$period->to->translatedFormat('j M Y'))

@section('actions')
    <x-admin.period-filter :report="$period" />
@endsection

@section('content')
@unless ($enabled)
    <section class="card"><p class="empty">Le suivi des visites est désactivé. Activez-le dans <a href="{{ route('admin.settings.edit', 'analytics') }}">Paramètres › Statistiques visiteurs</a> : les visites commencent à être comptées à partir de ce moment.</p></section>
@endunless

<section class="kpis">
    <x-admin.kpi tone="violet" icon="users" label="Visiteurs uniques" :value="number_format($totals['visitors'], 0, ',', ' ')" :change="$changes['visitors']" caption="vs période précédente" :spark="$sparkVisits" />
    <x-admin.kpi tone="blue" icon="grid" label="Visites" :value="number_format($totals['visits'], 0, ',', ' ')" :change="$changes['visits']" :caption="$totals['pages_per_visit'].' pages par visite'" />
    <x-admin.kpi tone="green" icon="cart" label="Ont acheté" :value="number_format($totals['buyers'], 0, ',', ' ')" :change="$changes['buyers']" :caption="'Conversion '.number_format($totals['conversion'], 2, ',', ' ').' %'" />
    <x-admin.kpi tone="orange" icon="wallet" label="Ventes des visites suivies" :value="Money::format($totals['revenue'])" :caption="$online.' en ligne maintenant'" />
</section>

<section class="grid-2">
    <article class="card">
        <header class="card-head"><h2>Qualité de la visite</h2><span class="chip">{{ $period->label() }}</span></header>
        <div class="ops">
            <div><b>{{ number_format($totals['pages'], 0, ',', ' ') }}</b><small>pages vues</small></div>
            <div><b>{{ $duration }}</b><small>durée moyenne (visites de 2 pages et +)</small></div>
            <div><b>{{ number_format($totals['bounce_rate'], 1, ',', ' ') }} %</b><small>taux de rebond (une page, aucune action)</small></div>
            <div><b>{{ number_format($totals['returning_share'], 1, ',', ' ') }} %</b><small>visites de personnes déjà venues</small></div>
        </div>
    </article>
    <article class="card">
        <header class="card-head"><h2>Du visiteur à l’acheteur</h2><span class="chip">entonnoir</span></header>
        <div class="shares">
            @foreach ($funnel as $step)
                <div class="share">
                    <span class="share-n">{{ $step['label'] }}@if ($step['step'] !== null)<small>{{ number_format($step['step'], 1, ',', ' ') }} % de l’étape précédente</small>@endif</span>
                    <div class="bar"><i style="width: {{ $step['share'] }}%"></i></div>
                    <b>{{ number_format($step['count'], 0, ',', ' ') }}<small>{{ number_format($step['share'], 1, ',', ' ') }} %</small></b>
                </div>
            @endforeach
        </div>
    </article>
</section>

<section class="card">
    <header class="card-head"><h2>Évolution des visites</h2><span class="chip">par jour</span></header>
    <x-admin.line-chart :series="$daily->map(fn ($row) => $row['visits'])->all()" :cumulative="false" unit="visite(s)" />
    <div class="table-wrap">
        <table class="table">
            <thead><tr><th>Jour</th><th class="num">Visiteurs</th><th class="num">Visites</th><th class="num">Ont acheté</th></tr></thead>
            <tbody>
            @foreach ($daily->reverse() as $day => $row)
                <tr><td class="strong">{{ \Illuminate\Support\Carbon::parse($day)->translatedFormat('D j M') }}</td><td class="num">{{ $row['visitors'] }}</td><td class="num">{{ $row['visits'] }}</td><td class="num">{{ $row['buyers'] }}</td></tr>
            @endforeach
            </tbody>
        </table>
    </div>
</section>

<section class="grid-2">
    <article class="card">
        <header class="card-head"><h2>D’où viennent-ils ?</h2></header>
        @include('admin.visitors.partials.counts', ['rows' => $sources])
        @if ($campaigns->isNotEmpty())
            <header class="card-head"><h2>Campagnes</h2><span class="chip">utm_campaign</span></header>
            @include('admin.visitors.partials.counts', ['rows' => $campaigns->map(fn ($c) => ['name' => $c['name'].' · '.$c['orders'].' commande(s)', 'count' => $c['visits'], 'share' => round($c['visits'] / $max($campaigns, 'visits') * 100, 1)])])
        @endif
    </article>
    <article class="card">
        <header class="card-head"><h2>Appareils</h2></header>
        @include('admin.visitors.partials.counts', ['rows' => $devices])
        <header class="card-head"><h2>Navigateurs</h2></header>
        @include('admin.visitors.partials.counts', ['rows' => $browsers])
    </article>
</section>

<section class="grid-2">
    <article class="card">
        <header class="card-head"><h2>Où habitent les acheteurs</h2><span class="chip">communes de livraison</span></header>
        @include('admin.reports.partials.share-list', ['rows' => $cities, 'extra' => fn ($row) => $row['orders'].' cmd'])
    </article>
    <article class="card">
        <header class="card-head"><h2>Pays des visiteurs</h2></header>
        @include('admin.visitors.partials.counts', ['rows' => $countries, 'empty' => 'Pays inconnu : il est lu depuis l’hébergeur (Cloudflare, par exemple). Les communes des acheteurs, à gauche, viennent des commandes.'])
    </article>
</section>

<section class="grid-2">
    <article class="card">
        <header class="card-head"><h2>Villes des visiteurs</h2><span class="chip">position approximative</span></header>
        @include('admin.visitors.partials.counts', ['rows' => $visitorCities, 'empty' => 'Aucune ville pour l’instant. Elle est lue silencieusement depuis la connexion du visiteur par l’hébergeur : sur Cloudflare, activez « Ajouter les en-têtes de localisation du visiteur » (Règles → Transformer → Transformations gérées).'])
    </article>
    <article class="card">
        <header class="card-head"><h2>Régions des visiteurs</h2><span class="chip">position approximative</span></header>
        @include('admin.visitors.partials.counts', ['rows' => $visitorRegions, 'empty' => 'Aucune région pour l’instant : même réglage que pour les villes.'])
    </article>
</section>

<section class="grid-2">
    <article class="card">
        <header class="card-head"><h2>Produits les plus consultés</h2><span class="chip">vus → panier → achetés</span></header>
        @if ($products->isEmpty())
            <p class="empty">Aucune fiche produit consultée sur la période.</p>
        @else
            <div class="table-wrap"><table class="table">
                <thead><tr><th>Produit</th><th class="num">Vues</th><th class="num">Panier</th><th class="num">Achetés</th></tr></thead>
                <tbody>@foreach ($products as $row)<tr><td class="strong">{{ $row['name'] }}</td><td class="num">{{ $row['views'] }}</td><td class="num">{{ $row['carts'] }}</td><td class="num">{{ $row['bought'] }}</td></tr>@endforeach</tbody>
            </table></div>
        @endif
    </article>
    <article class="card">
        <header class="card-head"><h2>Produits les plus achetés</h2><span class="chip">{{ $period->label() }}</span></header>
        @forelse ($bestSellers as $i => $product)
            <div class="rank">
                <span class="rank-n">{{ $i + 1 }}</span>
                <span class="rank-img">@if ($product['image'])<img src="{{ $product['image'] }}" alt="" width="42" height="42" loading="lazy">@else<x-admin.icon name="box" :size="18" />@endif</span>
                <span class="rank-tx"><b>{{ $product['name'] }}</b><small>{{ $product['variant'] }}</small></span>
                <span class="rank-v"><b>{{ $product['units'] }} vendus</b><small>{{ Money::format($product['revenue']) }}</small></span>
            </div>
        @empty
            <p class="empty">Aucune vente sur la période.</p>
        @endforelse
    </article>
</section>

<section class="grid-2">
    <article class="card">
        <header class="card-head"><h2>Ce que font les visiteurs</h2><span class="chip">actions</span></header>
        @include('admin.visitors.partials.counts', ['rows' => $actions->map(fn ($a) => ['name' => $a['name'], 'count' => $a['count'], 'share' => $a['share']]), 'empty' => 'Aucune action enregistrée sur la période.'])
    </article>
    <article class="card">
        <header class="card-head"><h2>Recherches</h2><span class="chip">ce qu’ils cherchent</span></header>
        @include('admin.visitors.partials.counts', ['rows' => $searches->map(fn ($s) => ['name' => $s['name'], 'count' => $s['count'], 'share' => round($s['count'] / $max($searches) * 100, 1)]), 'empty' => 'Aucune recherche sur la période.'])
    </article>
</section>

<section class="grid-2">
    <article class="card">
        <header class="card-head"><h2>Pages les plus vues</h2></header>
        @include('admin.visitors.partials.counts', ['rows' => $topPages->map(fn ($p) => ['name' => $p['name'], 'count' => $p['count'], 'share' => round($p['count'] / $max($topPages) * 100, 1)])])
    </article>
    <article class="card">
        <header class="card-head"><h2>Pages d’arrivée</h2><span class="chip">première page vue</span></header>
        @include('admin.visitors.partials.counts', ['rows' => $landing->map(fn ($p) => ['name' => $p['name'], 'count' => $p['count'], 'share' => round($p['count'] / $max($landing) * 100, 1)])])
    </article>
</section>

<section class="grid-2">
    <article class="card">
        <header class="card-head"><h2>Jours de la semaine</h2><span class="chip">visites</span></header>
        <div class="cols cols-7">
            @foreach ($rhythm['weekdays'] as $day => $count)
                <div title="{{ $count }} visite(s)"><i style="height: {{ round($count / $maxDay * 100) }}%"></i><small>{{ $weekdayLabels[$day] }}</small><b>{{ $count }}</b></div>
            @endforeach
        </div>
    </article>
    <article class="card">
        <header class="card-head"><h2>Heures de la journée</h2><span class="chip">visites</span></header>
        <div class="cols cols-24">
            @foreach ($rhythm['hours'] as $hour => $count)
                <div title="{{ $hour }} h : {{ $count }} visite(s)"><i style="height: {{ round($count / $maxHour * 100) }}%"></i><small>{{ $hour % 3 === 0 ? $hour : '' }}</small></div>
            @endforeach
        </div>
    </article>
</section>

<section class="card">
    <header class="card-head"><h2>Derniers parcours</h2><span class="chip">{{ $online }} en ligne</span></header>
    @forelse ($journeys as $visit)
        <details class="journey">
            <summary>
                <b>{{ $visit->started_at->translatedFormat('D j M, H:i') }}</b>
                · {{ \App\Models\Visit::DEVICES[$visit->device] ?? $visit->device }} {{ $visit->browser }}
                · {{ \App\Models\Visit::SOURCES[$visit->source] ?? $visit->source }}@if ($visit->referrer_host) ({{ $visit->referrer_host }})@endif
                · {{ $visit->pages_count }} page(s)
                @if ($visit->order_id)<span class="chip">Commande {{ Money::format($visit->order_total) }}</span>@endif
            </summary>
            <ol>
                @foreach ($visit->events as $event)
                    <li><small>{{ $event->created_at->format('H:i:s') }}</small> {{ VisitEvent::TYPES[$event->type] ?? $event->type }}@if ($event->type === 'page_view') <code>{{ $event->path }}</code>@elseif ($event->subject) : {{ $event->subject }}@endif</li>
                @endforeach
            </ol>
        </details>
    @empty
        <p class="empty">Aucune visite sur la période.</p>
    @endforelse
    <p class="note">Suivi anonyme : aucune adresse IP, aucun nom ni numéro n’est enregistré. Réglages et durée de conservation : <a href="{{ route('admin.settings.edit', 'analytics') }}">Paramètres › Statistiques visiteurs</a>.</p>
</section>
@endsection
