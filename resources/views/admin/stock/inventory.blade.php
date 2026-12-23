@extends('admin.layouts.app')

@section('title', 'Inventaire groupé')
@section('heading', 'Inventaire groupé')
@section('subheading', 'Comptez une catégorie ou tous les produits d’un coup, saisissez une liste produit par produit, ou donnez une quantité fictive.')

@section('content')
<nav class="tabs" aria-label="Mode de saisie" data-inv-tabs>
    <a href="#table" class="is-active" data-inv-tab="table">Catégorie ou tous les produits</a>
    <a href="#list" data-inv-tab="list">Liste produit par produit</a>
    <a href="{{ route('admin.stock.index') }}">← Retour au stock</a>
</nav>

<div data-inv-panel="table">
    <section class="card">
        <header class="card-head"><h2>Choisir les produits à compter</h2></header>
        <form method="GET" action="{{ route('admin.stock.inventory') }}" class="toolbar" style="flex-wrap: wrap; gap: 10px; padding: 0 20px 16px">
            <select name="category" aria-label="Catégorie">
                <option value="">Toutes les catégories</option>
                @foreach ($categories as $category)
                    <option value="{{ $category->id }}" @selected((string) ($filters['category'] ?? '') === (string) $category->id)>{{ $category->name }}</option>
                @endforeach
            </select>
            <input type="search" name="q" value="{{ $filters['q'] ?? '' }}" placeholder="Nom ou référence…" aria-label="Recherche">
            <label class="check"><input type="checkbox" name="inactive" value="1" @checked(! empty($filters['inactive']))> Inclure les produits inactifs</label>
            <button class="btn btn-light">Afficher</button>
            <span class="muted">{{ count($rows) }} ligne(s)</span>
        </form>

        <form method="POST" action="{{ route('admin.stock.inventory.store') }}" data-inv-form>
            @csrf
            <input type="hidden" name="category" value="{{ $filters['category'] ?? '' }}">
            <input type="hidden" name="q" value="{{ $filters['q'] ?? '' }}">
            <input type="hidden" name="inactive" value="{{ $filters['inactive'] ?? '' }}">
            <div class="table-wrap" style="max-height: 60vh; overflow: auto">
                <table class="table">
                    <thead><tr><th style="width: 36px"><input type="checkbox" data-inv-pick-all aria-label="Tout cocher"></th><th>Produit</th><th>Catégorie</th><th class="num">Stock actuel</th><th class="num" style="width: 160px">Quantité</th></tr></thead>
                    <tbody>
                    @forelse ($rows as $row)
                        <tr>
                            <td><input type="checkbox" name="pick[]" value="{{ $row['key'] }}" aria-label="Choisir {{ $row['name'] }}"></td>
                            <td><b class="strong">{{ $row['name'] }}</b><small>{{ $row['option'] }}@if ($row['sku']) · {{ $row['sku'] }}@endif @unless ($row['active']) · inactif @endunless</small></td>
                            <td>{{ $row['category'] ?: '—' }}</td>
                            <td class="num">{{ $row['stock'] }}</td>
                            <td class="num"><input type="number" name="counts[{{ $row['key'] }}]" min="0" max="1000000" step="1" placeholder="—" style="width: 120px" aria-label="Quantité pour {{ $row['name'] }}"></td>
                        </tr>
                    @empty
                        <tr><td colspan="5" class="empty">Aucun produit pour ce filtre.</td></tr>
                    @endforelse
                    </tbody>
                </table>
            </div>

            <div class="form" style="padding: 16px 20px; display: grid; gap: 12px; grid-template-columns: repeat(auto-fit, minmax(220px, 1fr)); align-items: end">
                <label class="field"><span>Que représentent les quantités saisies ?</span>
                    <select name="mode">
                        <option value="count">Stock compté (remplace le stock actuel)</option>
                        <option value="add">Quantité à ajouter au stock actuel</option>
                    </select>
                </label>
                <label class="field"><span>Motif <em>(facultatif)</em></span><input type="text" name="reason" maxlength="255" placeholder="Ex. inventaire de fin d’année"></label>
                <button class="btn btn-primary" name="action" value="count">Enregistrer les quantités saisies</button>
            </div>
            <p class="muted" style="padding: 0 20px 12px">Seules les lignes renseignées sont enregistrées ; une case vide est ignorée.</p>

            <div class="form" style="margin: 0 20px 20px; padding: 16px; border: 1px dashed #d1d5db; border-radius: 10px">
                <h3 style="margin: 0 0 6px">Quantité fictive</h3>
                <p class="muted" style="margin: 0 0 12px">Donne une même quantité à certains produits ou à tous. Chaque mouvement est noté « Quantité fictive » dans l’historique.</p>
                <div style="display: grid; gap: 12px; grid-template-columns: repeat(auto-fit, minmax(200px, 1fr)); align-items: end">
                    <label class="field"><span>Quantité</span><input type="number" name="fictive_quantity" min="0" max="1000000" step="1" placeholder="Ex. 50"></label>
                    <label class="field"><span>Action</span>
                        <select name="fictive_mode"><option value="add">Ajouter au stock actuel</option><option value="count">Remplacer le stock actuel</option></select>
                    </label>
                    <label class="field"><span>Appliquer à</span>
                        <select name="fictive_scope"><option value="picked">Les produits cochés</option><option value="all">Tous les produits affichés ({{ count($rows) }})</option></select>
                    </label>
                    <button class="btn btn-light" name="action" value="fictive" data-confirm="Appliquer cette quantité fictive ?">Appliquer la quantité fictive</button>
                </div>
            </div>
        </form>
    </section>
</div>

<div data-inv-panel="list" hidden>
    <section class="card">
        <header class="card-head"><h2>Ajouter des produits à la liste</h2></header>
        <form method="POST" action="{{ route('admin.stock.inventory.store') }}" data-inv-list-form>
            @csrf
            <input type="hidden" name="action" value="list">
            <div class="form" style="padding: 0 20px 12px; display: grid; gap: 12px; grid-template-columns: 2fr 1fr auto; align-items: end">
                <label class="field"><span>Produit</span>
                    <select data-inv-product>
                        <option value="">Choisir…</option>
                        @foreach ($choices as $choice)
                            <option value="{{ $choice['key'] }}" data-label="{{ $choice['name'] }}{{ $choice['option'] ? ' — '.$choice['option'] : '' }}" data-stock="{{ $choice['stock'] }}">{{ $choice['name'] }}{{ $choice['option'] ? ' — '.$choice['option'] : '' }} ({{ $choice['stock'] }})</option>
                        @endforeach
                    </select>
                </label>
                <label class="field"><span>Quantité</span><input type="number" min="0" max="1000000" step="1" data-inv-qty></label>
                <button type="button" class="btn btn-light" data-inv-add>Ajouter à la liste</button>
            </div>
            <div class="table-wrap">
                <table class="table">
                    <thead><tr><th>Produit</th><th class="num">Stock actuel</th><th class="num">Quantité</th><th></th></tr></thead>
                    <tbody data-inv-rows><tr data-inv-empty><td colspan="4" class="empty">La liste est vide : ajoutez un produit ci-dessus.</td></tr></tbody>
                </table>
            </div>
            <div class="form" style="padding: 16px 20px; display: grid; gap: 12px; grid-template-columns: repeat(auto-fit, minmax(220px, 1fr)); align-items: end">
                <label class="field"><span>Que représentent les quantités ?</span>
                    <select name="mode">
                        <option value="count">Stock compté (remplace le stock actuel)</option>
                        <option value="add">Quantité à ajouter au stock actuel</option>
                    </select>
                </label>
                <label class="field"><span>Motif <em>(facultatif)</em></span><input type="text" name="reason" maxlength="255"></label>
                <button class="btn btn-primary">Enregistrer la liste</button>
            </div>
        </form>
    </section>
</div>

<script @nonce>
(() => {
    const tabs = document.querySelectorAll('[data-inv-tab]');
    const show = (name) => {
        document.querySelectorAll('[data-inv-panel]').forEach((p) => { p.hidden = p.dataset.invPanel !== name; });
        tabs.forEach((t) => t.classList.toggle('is-active', t.dataset.invTab === name));
    };
    tabs.forEach((t) => t.addEventListener('click', (e) => { e.preventDefault(); show(t.dataset.invTab); }));
    if (location.hash === '#list') show('list');

    const form = document.querySelector('[data-inv-form]');
    document.querySelector('[data-inv-pick-all]')?.addEventListener('change', (e) => {
        form.querySelectorAll('input[name="pick[]"]').forEach((c) => { c.checked = e.target.checked; });
    });
    // only the filled lines are sent: keeps big catalogues under the server's input limit
    form?.addEventListener('submit', () => {
        form.querySelectorAll('input[name^="counts["]').forEach((i) => { if (i.value === '') i.disabled = true; });
    });
    form?.addEventListener('click', (e) => {
        const b = e.target.closest('[data-confirm]');
        if (b && !confirm(b.dataset.confirm)) e.preventDefault();
    });

    const rows = document.querySelector('[data-inv-rows]');
    const select = document.querySelector('[data-inv-product]');
    const qty = document.querySelector('[data-inv-qty]');
    document.querySelector('[data-inv-add]')?.addEventListener('click', () => {
        const option = select.selectedOptions[0];
        if (!option || !option.value || qty.value === '') { (qty.value === '' ? qty : select).focus(); return; }
        rows.querySelector('[data-inv-empty]')?.remove();
        const existing = rows.querySelector(`[data-key="${option.value}"]`);
        if (existing) existing.remove();
        const tr = document.createElement('tr');
        tr.dataset.key = option.value;
        const name = document.createElement('td'); name.textContent = option.dataset.label;
        const stock = document.createElement('td'); stock.className = 'num'; stock.textContent = option.dataset.stock;
        const q = document.createElement('td'); q.className = 'num'; q.textContent = qty.value;
        const hidden = document.createElement('input'); hidden.type = 'hidden'; hidden.name = `list[${option.value}]`; hidden.value = qty.value;
        q.appendChild(hidden);
        const rm = document.createElement('td');
        const btn = document.createElement('button'); btn.type = 'button'; btn.className = 'btn btn-light btn-sm'; btn.textContent = 'Retirer';
        btn.addEventListener('click', () => tr.remove());
        rm.appendChild(btn);
        tr.append(name, stock, q, rm);
        rows.appendChild(tr);
        qty.value = ''; if (select.tomselect) { select.tomselect.clear(); select.tomselect.focus(); } else { select.value = ''; select.focus(); }
    });
})();
</script>
@endsection
