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
        const form = document.querySelector('[data-campaign-form]'), select = form.querySelector('[data-audience]');
        const sync = () => form.querySelectorAll('[data-only]').forEach(el => { el.hidden = el.dataset.only !== select.value; });
        select.addEventListener('change', sync); sync();
    })();
</script>
@endsection