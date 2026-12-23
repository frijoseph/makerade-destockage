@extends('admin.layouts.app')

@section('title', 'Automatisations')
@section('heading', 'Messages automatiques')
@section('subheading', 'Relances et messages envoyés tout seuls aux clients concernés. Rien n’est envoyé la nuit (21 h – 8 h) et un client reçoit au plus un message automatique par jour.')
@section('actions')
    <a href="{{ route('admin.carts.index') }}" class="btn"><x-admin.icon name="cart" :size="18" /> Paniers abandonnés</a>
    <a href="{{ route('admin.campaigns.index') }}" class="btn"><x-admin.icon name="chev-left" :size="18" /> Envois aux clients</a>
@endsection

@section('content')
<p class="muted" style="max-width: 820px; margin-bottom: 16px">Dans les textes : <code>{prenom}</code> prénom du client, <code>{boutique}</code> nom de la boutique, <code>{commande}</code> numéro de commande, <code>{panier}</code> liste des articles du panier, <code>{code}</code> « Votre code promo : … » si un code est renseigné.</p>
<div class="stack" style="display:grid;gap:16px;max-width: 860px">
@foreach ($automations as $automation)
    @php $definition = $definitions[$automation->key] ?? null; @endphp
    @continue(! $definition)
    <form method="POST" action="{{ route('admin.automations.update', $automation) }}" class="card">
        @csrf @method('PUT')
        <header class="card-head" style="display:flex;justify-content:space-between;gap:12px;align-items:center">
            <div><h2>{{ $definition['label'] }}</h2><small class="muted">{{ $definition['description'] }}</small></div>
            <label style="display:flex;gap:8px;align-items:center;font-weight:700"><input type="checkbox" name="is_enabled" value="1" @checked($automation->is_enabled)> Activée</label>
        </header>
        <p class="muted" style="margin:4px 0 12px">{{ $sentCounts[$automation->key] ?? 0 }} message(s) envoyé(s) ces 30 derniers jours.</p>
        <div class="form-grid">
            <label class="field"><span>Délai ({{ $definition['unit'] }})</span><input type="number" name="delay" value="{{ old('delay', $automation->delay) }}" min="0" max="1000" required></label>
            <label class="field"><span>Code promo à joindre <em>(facultatif)</em></span><input type="text" name="coupon_code" value="{{ $automation->coupon_code }}" maxlength="40" placeholder="BIENVENUE10"></label>
            <fieldset class="field" style="grid-column: 1 / -1"><span>Canaux</span>
                @foreach (\App\Models\Campaign::CHANNELS as $value => $label)
                    <label style="display:flex;gap:8px;align-items:center;font-weight:500"><input type="checkbox" name="channels[]" value="{{ $value }}" @checked(in_array($value, (array) $automation->channels, true))> {{ $label }}</label>
                @endforeach
            </fieldset>
            <label class="field" style="grid-column: 1 / -1"><span>Objet</span><input type="text" name="subject" value="{{ $automation->subject }}" maxlength="150" required></label>
            <label class="field" style="grid-column: 1 / -1"><span>Message</span><textarea name="body" rows="6" maxlength="3000" required>{{ $automation->body }}</textarea></label>
            <label class="field"><span>Texte du bouton</span><input type="text" name="button_label" value="{{ $automation->button_label }}" maxlength="40"></label>
            <label class="field"><span>Lien du bouton</span><input type="text" name="url" value="{{ $automation->url }}" maxlength="255"></label>
        </div>
        <div style="margin-top: 14px"><button class="btn btn-primary">Enregistrer</button></div>
    </form>
@endforeach
</div>
@endsection