@extends('admin.layouts.app')

@section('title', 'Nouveau message')
@section('heading', 'Nouveau message')
@section('subheading', 'Écrivez un message et choisissez qui le reçoit, par quels canaux et quand.')
@section('actions')
    <a href="{{ route('admin.campaigns.index') }}" class="btn"><x-admin.icon name="chev-left" :size="18" /> Envois</a>
@endsection

@section('content')
@php $audience = old('audience', $selected ? 'selected' : 'all'); $chosen = collect(old('customer_ids', $selected ? [$selected->id] : []))->map(fn ($id) => (int) $id); @endphp
<form method="POST" action="{{ route('admin.campaigns.store') }}" class="card" style="max-width: 820px" data-campaign-form>
    @csrf
    <div class="form-grid">
        <label class="field" style="grid-column: 1 / -1"><span>Modèle prêt à l’emploi <em>(remplit l’objet, le message et le lien, modifiables ensuite)</em></span>
            <select data-template>
                <option value="">— Écrire mon propre message —</option>
                <optgroup label="Page d’offres">
                    @foreach ($events as $event)<option value="event:{{ $event->slug }}" data-title="{{ $event->title }}">Annoncer « {{ $event->title }} »</option>@endforeach
                </optgroup>
                <optgroup label="Autres modèles">
                    <option value="flash">Vente flash du week-end</option>
                    <option value="deals">Bons plans de la semaine</option>
                    <option value="restock">Retour en stock / nouveautés</option>
                    <option value="thanks">Remerciement et fidélité</option>
                </optgroup>
            </select>
        </label>
        <label class="field" style="grid-column: 1 / -1"><span>Objet</span><input type="text" name="subject" value="{{ old('subject') }}" maxlength="150" required>@error('subject')<small class="err">{{ $message }}</small>@enderror</label>
        <label class="field" style="grid-column: 1 / -1"><span>Message <em>(une ligne vide sépare les paragraphes)</em></span><textarea name="body" rows="7" maxlength="5000" required>{{ old('body') }}</textarea>@error('body')<small class="err">{{ $message }}</small>@enderror</label>
        <label class="field"><span>Texte du bouton <em>(facultatif)</em></span><input type="text" name="button_label" value="{{ old('button_label') }}" maxlength="40" placeholder="Voir l’offre"></label>
        <label class="field"><span>Lien du bouton <em>(facultatif)</em></span><input type="text" name="url" value="{{ old('url') }}" maxlength="255" placeholder="/offres/promos-fin-annee">@error('url')<small class="err">{{ $message }}</small>@enderror</label>
        <label class="field"><span>Qui reçoit le message ?</span>
            <select name="audience" data-audience>
                @foreach (\App\Models\Campaign::AUDIENCES as $value => $label)<option value="{{ $value }}" @selected($audience === $value)>{{ $label }}</option>@endforeach
            </select>
        </label>
        <label class="field" data-only="inactive"><span>Inactifs depuis (jours)</span><input type="number" name="audience_days" value="{{ old('audience_days', 60) }}" min="1" max="3650">@error('audience_days')<small class="err">{{ $message }}</small>@enderror</label>
        <label class="field" data-only="selected" style="grid-column: 1 / -1"><span>Clients</span>
            <select name="customer_ids[]" multiple size="8">
                @foreach ($customers as $customer)<option value="{{ $customer->id }}" @selected($chosen->contains($customer->id))>{{ $customer->name }} — {{ $customer->phone ?: $customer->email }}</option>@endforeach
            </select>
            <small>Ctrl (ou Cmd) + clic pour en choisir plusieurs.</small>@error('customer_ids')<small class="err">{{ $message }}</small>@enderror
        </label>
        <fieldset class="field" style="grid-column: 1 / -1"><span>Canaux d’envoi</span>
            @foreach (\App\Models\Campaign::CHANNELS as $value => $label)
                <label style="display:flex;gap:8px;align-items:center;font-weight:500"><input type="checkbox" name="channels[]" value="{{ $value }}" @checked(in_array($value, old('channels', ['inbox', 'mail']), true))> {{ $label }}</label>
            @endforeach
            <small>L’e-mail part seulement vers les clients qui ont une adresse (et si les e-mails sont activés dans les réglages). La notification push atteint ceux qui l’ont autorisée.</small>
            @error('channels')<small class="err">{{ $message }}</small>@enderror
        </fieldset>
        <label class="field"><span>Envoyer le <em>(vide = tout de suite)</em></span><input type="datetime-local" name="scheduled_at" value="{{ old('scheduled_at') }}">@error('scheduled_at')<small class="err">{{ $message }}</small>@enderror</label>
    </div>
    <div style="margin-top: 18px"><button class="btn btn-primary" data-confirm="Envoyer ce message ?">Envoyer</button></div>
</form>
<script>
    (() => {
        const templates = {
            flash: { subject: 'Vente flash : profitez-en vite !', body: "Bonjour,\n\nVente flash sur une sélection de produits d’entretien et de bien-être, jusqu’à épuisement des stocks.\n\nPaiement à la livraison.", label: 'Voir la vente flash', url: '/best-deals' },
            deals: { subject: 'Nos bons plans de la semaine', body: "Bonjour,\n\nDécouvrez les produits à prix déstockés cette semaine. Les stocks sont limités.", label: 'Voir les bons plans', url: '/best-deals' },
            restock: { subject: 'Nouveautés et retours en stock', body: "Bonjour,\n\nDe nouveaux produits viennent d’arriver et certains favoris sont de nouveau disponibles.", label: 'Découvrir', url: '/shop' },
            thanks: { subject: 'Merci pour votre fidélité', body: "Bonjour,\n\nMerci de faire confiance à notre boutique. Une question, une remarque ? Répondez-nous, nous sommes à votre écoute.", label: 'Retourner à la boutique', url: '/shop' },
        };
        const picker = document.querySelector('[data-template]'), fill = (name, value) => { document.querySelector('[name="' + name + '"]').value = value; };
        picker.addEventListener('change', () => {
            let t = templates[picker.value];
            if (picker.value.startsWith('event:')) {
                const title = picker.selectedOptions[0].dataset.title;
                t = { subject: title + ' : c’est maintenant !', body: "Bonjour,\n\n" + title + " vient de commencer sur notre boutique. Profitez des offres tant qu’il y en a, les stocks sont limités.\n\nPaiement à la livraison.", label: 'Voir les offres', url: '/offres/' + picker.value.slice(6) };
            }
            if (!t) return;
            fill('subject', t.subject); fill('body', t.body); fill('button_label', t.label); fill('url', t.url);
        });
        const form = document.querySelector('[data-campaign-form]'), select = form.querySelector('[data-audience]');
        const sync = () => form.querySelectorAll('[data-only]').forEach(el => { el.hidden = el.dataset.only !== select.value; });
        select.addEventListener('change', sync); sync();
    })();
</script>
@endsection