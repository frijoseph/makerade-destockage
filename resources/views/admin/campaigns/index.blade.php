@extends('admin.layouts.app')

@section('title', 'Envois aux clients')
@section('heading', 'Envois aux clients')
@section('subheading', 'Messages envoyés en groupe ou à un client, par e-mail, dans l’espace client ou en notification push.')
@section('actions')
    <a href="{{ route('admin.campaigns.create') }}" class="btn btn-primary"><x-admin.icon name="plus" :size="18" :stroke="2.4" /> Nouveau message</a>
@endsection

@section('content')
<section class="card">
    <div class="table-wrap">
        <table class="table">
            <thead><tr><th>Objet</th><th>Destinataires</th><th>Canaux</th><th>État</th></tr></thead>
            <tbody>
            @forelse ($campaigns as $campaign)
                <tr data-href="{{ route('admin.campaigns.show', $campaign) }}">
                    <td><a href="{{ route('admin.campaigns.show', $campaign) }}" class="strong">{{ $campaign->subject }}</a><small>{{ $campaign->created_at->translatedFormat('j M Y H:i') }}</small></td>
                    <td>{{ \App\Models\Campaign::AUDIENCES[$campaign->audience] ?? $campaign->audience }}@if ($campaign->status === 'sent')<small>{{ $campaign->recipients_count }} client(s)</small>@endif</td>
                    <td>{{ collect($campaign->channels)->map(fn ($channel) => \App\Models\Campaign::CHANNELS[$channel] ?? $channel)->implode(', ') }}</td>
                    <td>
                        @if ($campaign->status === 'sent')<x-admin.badge tone="green">Envoyé le {{ $campaign->sent_at->translatedFormat('j M H:i') }}</x-admin.badge>
                        @elseif ($campaign->status === 'scheduled')<x-admin.badge tone="violet">Programmé le {{ $campaign->scheduled_at->translatedFormat('j M H:i') }}</x-admin.badge>
                        @else<x-admin.badge tone="slate">{{ $campaign->status === 'sending' ? 'Envoi en cours' : 'Brouillon' }}</x-admin.badge>@endif
                    </td>
                </tr>
            @empty
                <tr><td colspan="4" class="empty">Aucun message envoyé pour le moment.</td></tr>
            @endforelse
            </tbody>
        </table>
    </div>
    {{ $campaigns->links() }}
</section>
@endsection