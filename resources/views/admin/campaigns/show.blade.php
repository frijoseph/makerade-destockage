@extends('admin.layouts.app')

@section('title', $campaign->subject)
@section('heading', $campaign->subject)
@section('subheading')Créé le {{ $campaign->created_at->translatedFormat('j F Y à H:i') }}@endsection
@section('actions')
    <a href="{{ route('admin.campaigns.index') }}" class="btn"><x-admin.icon name="chev-left" :size="18" /> Envois</a>
@endsection

@section('content')
<section class="card" style="max-width: 820px">
    <div class="stat-row" style="margin-bottom: 18px">
        <div class="stat"><small>Destinataires</small><b>{{ $campaign->status === 'sent' ? $campaign->recipients_count : $reach }}</b></div>
        @foreach (\App\Models\Campaign::CHANNELS as $channel => $label)
            @if (in_array($channel, $campaign->channels, true))<div class="stat"><small>{{ $label }}</small><b>{{ $campaign->status === 'sent' ? ($campaign->delivered[$channel] ?? 0) : '—' }}</b></div>@endif
        @endforeach
    </div>
    <p class="muted">Public : {{ \App\Models\Campaign::AUDIENCES[$campaign->audience] ?? $campaign->audience }}@if ($campaign->audience === 'inactive') ({{ $campaign->audience_days }} jours)@endif</p>
    @if ($campaign->status === 'scheduled')<p><b>Envoi programmé le {{ $campaign->scheduled_at->translatedFormat('l j F Y à H:i') }}.</b></p>@endif
    <div style="white-space: pre-line; margin: 14px 0">{{ $campaign->body }}</div>
    @if ($campaign->url)<p><a href="{{ $campaign->url }}" target="_blank" rel="noopener" class="btn btn-sm">{{ $campaign->button_label ?: 'Voir' }}</a></p>@endif
    @if ($campaign->status === 'scheduled')
        <form method="POST" action="{{ route('admin.campaigns.destroy', $campaign) }}" data-confirm="Annuler ce message programmé ?" style="margin-top: 18px">
            @csrf @method('DELETE')
            <button class="btn btn-danger btn-sm"><x-admin.icon name="trash" :size="16" /> Annuler l’envoi</button>
        </form>
    @endif
</section>
@endsection