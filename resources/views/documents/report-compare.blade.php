@php
    $company = trim((string) $shop->print_company_name) !== '' ? $shop->print_company_name : $shop->shop_name;
    $logo = $shop->print_logo_enabled ? $shop->image('logo') : null;
    $money = fn ($amount) => $shop->money($amount);
    $fmt = fn (float $value, bool $isMoney): string => $isMoney ? $shop->money($value) : number_format($value, 0, ',', ' ');
    $delta = fn (?float $change): string => $change === null ? '—' : ($change >= 0 ? '+' : '−').' '.number_format(abs($change), 1, ',', ' ').' %';
    $sections = [
        ['Catégories (chiffre d’affaires)', $categories, true],
        ['Moyens de paiement (chiffre d’affaires)', $payments, true],
        ['Villes de livraison (chiffre d’affaires)', $cities, true],
        ['Produits les plus vendus (articles)', $products, false],
    ];
@endphp
<!DOCTYPE html>
<html lang="fr">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="robots" content="noindex, nofollow">
    <title>Comparaison de périodes — {{ $company }}</title>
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
            .tag { display: inline-block; font-weight: 700; color: var(--ac); }
    </style>
</head>
<body>
<div class="bar">
    <a href="{{ $back }}">← Retour à la comparaison</a>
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
            <h1>Comparaison de périodes</h1>
            <small><span class="tag">A</span> {{ $a->label() }} · {{ $a->from->translatedFormat('j M Y') }} → {{ $a->to->translatedFormat('j M Y') }}</small>
            <small><span class="tag">B</span> {{ $b->label() }} · {{ $b->from->translatedFormat('j M Y') }} → {{ $b->to->translatedFormat('j M Y') }}</small>
            <small>Édité le {{ now()->translatedFormat('j F Y à H:i') }}</small>
        </div>
    </header>

    @unless ($sameLength)
        <p class="none">Les deux périodes n’ont pas la même durée ({{ $a->days() }} j contre {{ $b->days() }} j) : l’écart est à lire avec prudence.</p>
    @endunless

    <h2>Chiffres clés</h2>
    <table>
        <thead><tr><th>Indicateur</th><th class="n">Période A</th><th class="n">Période B</th><th class="n">Écart</th></tr></thead>
        <tbody>
        @foreach ($metrics as $metric)
            <tr><td>{{ $metric['label'] }}</td><td class="n"><b>{{ $fmt($metric['a'], $metric['money']) }}</b></td><td class="n">{{ $fmt($metric['b'], $metric['money']) }}</td><td class="n {{ $metric['change'] === null ? '' : ($metric['change'] >= 0 ? 'up' : 'down') }}"><b>{{ $delta($metric['change']) }}</b></td></tr>
        @endforeach
            <tr><td>Nouveaux clients</td><td class="n"><b>{{ $newCustomers[0] }}</b></td><td class="n">{{ $newCustomers[1] }}</td><td class="n">—</td></tr>
        </tbody>
    </table>

    @foreach ($sections as [$title, $rows, $isMoney])
        <h2>{{ $title }}</h2>
        @if ($rows->isEmpty())
            <p class="none">Aucune donnée sur ces périodes.</p>
        @else
            <table>
                <thead><tr><th>Élément</th><th class="n">Période A</th><th class="n">Période B</th><th class="n">Écart</th></tr></thead>
                <tbody>
                @foreach ($rows as $row)
                    <tr><td>{{ $row['name'] }}</td><td class="n"><b>{{ $fmt($row['a'], $isMoney) }}</b></td><td class="n">{{ $fmt($row['b'], $isMoney) }}</td><td class="n {{ $row['change'] === null ? '' : ($row['change'] >= 0 ? 'up' : 'down') }}">{{ $delta($row['change']) }}</td></tr>
                @endforeach
                </tbody>
            </table>
        @endif
    @endforeach

    <footer>{{ $company }} · Comparaison générée automatiquement depuis l’espace d’administration</footer>
</main>
@if (request()->boolean('auto'))
    <script @nonce>window.addEventListener('load', () => setTimeout(() => window.print(), 350));</script>
@endif
<script @nonce>document.addEventListener('click',function(e){var b=e.target.closest('[data-act]');if(!b)return;var a=b.dataset.act;if(a==='print')window.print();else if(a==='close')window.close();else if(a==='reload')location.reload();});</script>
</body>
</html>
