@php
    $company = trim((string) $shop->print_company_name) !== '' ? $shop->print_company_name : $shop->shop_name;
    $logo = $shop->print_logo_enabled ? $shop->image('logo') : null;
    $money = fn ($amount) => $shop->money($amount);
    $chart = $timeline->values();
    $chartMax = max(1, (float) $chart->max('revenue'));
    $chartStep = pow(10, floor(log10($chartMax))) / 2;
    $chartTop = max($chartStep, $chartStep * ceil($chartMax / $chartStep));
    $chartCount = max(1, $chart->count());
    $chartSlot = 640 / $chartCount;
    $chartBar = min(46, $chartSlot * 0.68);
    $chartEvery = max(1, (int) ceil($chartCount / 12));
    $groupLabel = ['day' => 'par jour', 'week' => 'par semaine', 'month' => 'par mois'][$group];
    $shareTables = [
        'Ventes par catégorie' => $byCategory,
        'Ventes par marque' => $byBrand,
        'Moyens de paiement' => $byPayment,
        'Canaux de vente' => $byChannel,
        'Villes de livraison' => $byCity,
    ];
@endphp
<!DOCTYPE html>
<html lang="fr">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="robots" content="noindex, nofollow">
    <title>Rapport des ventes {{ $report->from->format('d-m-Y') }} au {{ $report->to->format('d-m-Y') }} — {{ $company }}</title>
    <style>
        :root { --ink: #151a17; --mut: #5f6a64; --line: #d9dfdb; --ac: {{ preg_match('/^#[0-9a-fA-F]{6}$/', (string) $shop->theme_color) ? $shop->theme_color : '#0f6a26' }}; }
        * { box-sizing: border-box; }
        body { margin: 0; background: #eef1ef; color: var(--ink); font: 13px/1.45 system-ui, -apple-system, 'Segoe UI', Roboto, Arial, sans-serif; -webkit-print-color-adjust: exact; print-color-adjust: exact; }
        .bar { position: sticky; top: 0; z-index: 5; display: flex; flex-wrap: wrap; gap: 8px; align-items: center; justify-content: center; padding: 10px 14px; background: #fff; border-bottom: 1px solid var(--line); }
        .bar a, .bar button { font: inherit; font-weight: 700; padding: 8px 16px; border-radius: 10px; border: 1.5px solid var(--line); background: #fff; color: var(--ink); text-decoration: none; cursor: pointer; }
        .bar .go { background: var(--ac); border-color: var(--ac); color: #fff; }
        .bar small { flex-basis: 100%; text-align: center; color: var(--mut); }
        .sheet { background: #fff; margin: 18px auto; padding: 14mm; max-width: 210mm; box-shadow: 0 8px 30px rgba(0, 0, 0, .12); }
        header.top { display: flex; justify-content: space-between; gap: 18px; align-items: flex-start; border-bottom: 3px solid var(--ac); padding-bottom: 12px; margin-bottom: 14px; }
        .brand img { height: 48px; max-width: 200px; object-fit: contain; display: block; margin-bottom: 6px; }
        .brand b { font-size: 17px; display: block; }
        .meta { text-align: right; }
        .meta h1 { margin: 0 0 4px; font-size: 22px; color: var(--ac); text-transform: uppercase; letter-spacing: .02em; }
        .meta small, .brand small { color: var(--mut); display: block; }
        h2 { margin: 18px 0 8px; font-size: 12px; letter-spacing: .08em; text-transform: uppercase; color: var(--mut); break-after: avoid; }
        .kpis { display: grid; grid-template-columns: repeat(4, 1fr); gap: 8px; }
        .kpi { border: 1px solid var(--line); border-radius: 10px; padding: 8px 10px; }
        .kpi small { color: var(--mut); display: block; }
        .kpi b { font-size: 16px; display: block; }
        .kpi em { font-style: normal; font-size: 11px; font-weight: 700; }
        .up { color: #14793a; } .down { color: #c0392b; }
        .insights { margin: 0; padding: 0; list-style: none; display: grid; gap: 6px; }
        .insights li { border-left: 4px solid var(--ac); padding: 4px 10px; background: #f6f8f7; border-radius: 0 8px 8px 0; break-inside: avoid; }
        .insights li.red { border-color: #c0392b; } .insights li.amber { border-color: #d98a0b; }
        .insights small { display: block; color: var(--mut); }
        table { width: 100%; border-collapse: collapse; }
        th { background: color-mix(in srgb, var(--ac) 10%, #fff); text-align: left; font-size: 11px; text-transform: uppercase; letter-spacing: .04em; }
        th, td { padding: 6px 8px; border-bottom: 1px solid var(--line); vertical-align: top; }
        .n { text-align: right; white-space: nowrap; }
        tfoot th { border-top: 2px solid var(--ink); }
        tr { break-inside: avoid; }
        .two { display: grid; grid-template-columns: 1fr 1fr; gap: 0 18px; }
        .two > div { break-inside: avoid; }
        .bar-in { height: 6px; background: #e6ebe8; border-radius: 4px; overflow: hidden; margin-top: 3px; }
        .bar-in i { display: block; height: 100%; background: var(--ac); }
        .none { color: var(--mut); font-style: italic; }
        footer { margin-top: 20px; padding-top: 8px; border-top: 1px solid var(--line); text-align: center; color: var(--mut); font-size: 11px; }
        @page { size: A4; margin: 10mm; }
        @media print { body { background: #fff; } .bar { display: none; } .sheet { margin: 0; padding: 0; max-width: none; box-shadow: none; } }
        @media (max-width: 640px) { .kpis { grid-template-columns: 1fr 1fr; } .two { grid-template-columns: 1fr; } .sheet { padding: 12px; } }
    </style>
</head>
<body>
<div class="bar">
    <a href="{{ $back }}">← Retour aux rapports</a>
    <button type="button" class="go" data-act="print">Imprimer / Enregistrer en PDF</button>
    <small>Dans la fenêtre d’impression, choisissez « Enregistrer au format PDF » comme imprimante.</small>
</div>

<main class="sheet">
    <header class="top">
        <div class="brand">
            @if ($logo)<img src="{{ $logo }}" alt="">@endif
            <b>{{ $company }}</b>
        </div>
        <div class="meta">
            <h1>Rapport des ventes</h1>
            <b>{{ $report->label() }}</b>
            <small>{{ $report->from->translatedFormat('j F Y') }} → {{ $report->to->translatedFormat('j F Y') }} · {{ $groupLabel }}</small>
            <small>Édité le {{ now()->translatedFormat('j F Y à H:i') }}</small>
        </div>
    </header>

    <div class="kpis">
        @foreach ([
            ['Chiffre d’affaires', $money($totals['revenue']), $totals['revenue_change']],
            ['Commandes confirmées', number_format($totals['orders'], 0, ',', ' '), $totals['orders_change']],
            ['Panier moyen', $money($totals['average_basket']), $totals['average_basket_change']],
            ['Articles vendus', number_format($totals['units'], 0, ',', ' '), null],
        ] as [$label, $value, $change])
            <div class="kpi">
                <small>{{ $label }}</small><b>{{ $value }}</b>
                @if ($change !== null)<em class="{{ $change >= 0 ? 'up' : 'down' }}">{{ $change >= 0 ? '+' : '−' }} {{ number_format(abs($change), 1, ',', ' ') }} % vs période précédente</em>@endif
            </div>
        @endforeach
    </div>

    <h2>Graphique des ventes ({{ $groupLabel }})</h2>
    @if ($chart->isEmpty())
        <p class="none">Aucune vente sur la période.</p>
    @else
        <svg viewBox="0 0 700 230" width="100%" role="img" aria-label="Chiffre d’affaires {{ $groupLabel }}" style="display:block">
            @for ($tick = 0; $tick <= 4; $tick++)
                @php $tickValue = $chartTop / 4 * $tick; $tickY = 190 - ($tickValue / $chartTop) * 170; @endphp
                <line x1="54" x2="696" y1="{{ round($tickY, 1) }}" y2="{{ round($tickY, 1) }}" stroke="#e3e8e5" stroke-width="1" />
                <text x="48" y="{{ round($tickY + 3, 1) }}" text-anchor="end" font-size="9" fill="#5f6a64">{{ $tickValue >= 1000000 ? number_format($tickValue / 1000000, 1, ',', '').' M' : ($tickValue >= 1000 ? number_format($tickValue / 1000, 0, ',', ' ').' k' : number_format($tickValue, 0, ',', ' ')) }}</text>
            @endfor
            @foreach ($chart as $i => $row)
                @php
                    $barHeight = $row['revenue'] / $chartTop * 170;
                    $barX = 56 + $i * $chartSlot + ($chartSlot - $chartBar) / 2;
                @endphp
                <rect x="{{ round($barX, 1) }}" y="{{ round(190 - $barHeight, 1) }}" width="{{ round($chartBar, 1) }}" height="{{ round(max($barHeight, 0.8), 1) }}" rx="2" fill="var(--ac)"><title>{{ $row['label'] }} : {{ $money($row['revenue']) }}</title></rect>
                @if ($i % $chartEvery === 0)
                    <text x="{{ round($barX + $chartBar / 2, 1) }}" y="206" text-anchor="middle" font-size="8.5" fill="#5f6a64">{{ $row['label'] }}</text>
                @endif
            @endforeach
            <line x1="54" x2="696" y1="190" y2="190" stroke="#9aa5a0" stroke-width="1" />
            <text x="54" y="224" font-size="9" fill="#5f6a64">Chiffre d’affaires ({{ $shop->currency_symbol }}) · {{ $chart->count() }} période(s)</text>
        </svg>
    @endif

    @if ($insights->isNotEmpty())
        <h2>Analyse</h2>
        <ul class="insights">
            @foreach ($insights as $insight)
                <li class="{{ $insight['tone'] }}"><b>{{ $insight['title'] }}</b><small>{{ $insight['text'] }}</small></li>
            @endforeach
        </ul>
    @endif

    <h2>Ventes {{ $groupLabel }}</h2>
    <table>
        <thead><tr><th>Période</th><th class="n">Commandes</th><th class="n">Articles</th><th class="n">Panier moyen</th><th class="n">Chiffre d’affaires</th></tr></thead>
        <tbody>
        @forelse ($timeline as $row)
            <tr><td>{{ $row['label'] }}</td><td class="n">{{ $row['orders'] }}</td><td class="n">{{ $row['units'] }}</td><td class="n">{{ $money($row['average']) }}</td><td class="n"><b>{{ $money($row['revenue']) }}</b></td></tr>
        @empty
            <tr><td colspan="5" class="none">Aucune vente sur la période.</td></tr>
        @endforelse
        </tbody>
        @if ($timeline->isNotEmpty())
            <tfoot><tr><th>Total</th><th class="n">{{ $timeline->sum('orders') }}</th><th class="n">{{ $timeline->sum('units') }}</th><th class="n">{{ $money($totals['average_basket']) }}</th><th class="n">{{ $money($timeline->sum('revenue')) }}</th></tr></tfoot>
        @endif
    </table>

    <div class="two">
        @foreach ($shareTables as $title => $rows)
            <div>
                <h2>{{ $title }}</h2>
                @forelse ($rows as $row)
                    <div style="margin-bottom: 6px">
                        <div style="display: flex; justify-content: space-between; gap: 8px"><span>{{ $row['name'] }}</span><b>{{ $money($row['value']) }} <small style="color: var(--mut); font-weight: 500">{{ number_format($row['share'], 1, ',', ' ') }} %</small></b></div>
                        <div class="bar-in"><i style="width: {{ $row['share'] }}%"></i></div>
                    </div>
                @empty
                    <p class="none">Aucune vente.</p>
                @endforelse
            </div>
        @endforeach
        <div>
            <h2>Suivi des commandes</h2>
            <table>
                <tr><td>Reçues</td><td class="n"><b>{{ $operations['received'] }}</b></td></tr>
                <tr><td>En attente</td><td class="n"><b>{{ $operations['pending'] }}</b> · {{ $money($operations['pending_amount']) }}</td></tr>
                <tr><td>Annulées</td><td class="n"><b>{{ $operations['cancelled'] }}</b> · {{ number_format($operations['cancel_rate'], 1, ',', ' ') }} %</td></tr>
                <tr><td>Encaissé (payées)</td><td class="n"><b>{{ $money($operations['collected']) }}</b></td></tr>
                <tr><td>Livrées non payées</td><td class="n"><b>{{ $operations['unpaid_delivered'] }}</b></td></tr>
                <tr><td>Nouveaux clients</td><td class="n"><b>{{ $newCustomers }}</b></td></tr>
            </table>
        </div>
    </div>

    <h2>Meilleurs produits</h2>
    <table>
        <thead><tr><th>#</th><th>Produit</th><th class="n">Vendus</th><th class="n">Chiffre d’affaires</th></tr></thead>
        <tbody>
        @forelse ($topProducts as $i => $product)
            <tr><td>{{ $i + 1 }}</td><td>{{ $product['name'] }} <span style="color: var(--mut)">{{ $product['variant'] }}</span></td><td class="n">{{ $product['units'] }}</td><td class="n">{{ $money($product['revenue']) }}</td></tr>
        @empty
            <tr><td colspan="4" class="none">Aucune vente sur la période.</td></tr>
        @endforelse
        </tbody>
    </table>

    <footer>{{ $company }} · Rapport généré automatiquement depuis l’espace d’administration</footer>
</main>

@if (request()->boolean('auto'))
    <script @nonce>window.addEventListener('load', () => setTimeout(() => window.print(), 350));</script>
@endif
<script @nonce>document.addEventListener('click',function(e){var b=e.target.closest('[data-act]');if(!b)return;var a=b.dataset.act;if(a==='print')window.print();else if(a==='close')window.close();else if(a==='reload')location.reload();});</script>
</body>
</html>
