@extends('admin.layouts.app')

@section('title', 'Pages offres')
@section('heading', 'Pages offres et événements')
@section('subheading', 'Black Friday, Noël, offre de l’année… : une page avec son lien dans le menu, ses couleurs, son compte à rebours et ses offres.')
@section('actions')
    <a href="{{ route('admin.events.create') }}" class="btn btn-primary"><x-admin.icon name="plus" :size="18" :stroke="2.4" /> Nouvelle page</a>
@endsection

@section('content')
<section class="card">
    <div class="table-wrap">
        <table class="table" data-smart>
            <thead><tr><th data-sort>Page</th><th>Période</th><th class="num">Offres</th><th data-filter>État</th><th class="actions"></th></tr></thead>
            <tbody>
            @forelse ($events as $event)
                @php $live = $event->isLive(); @endphp
                <tr data-href="{{ route('admin.events.edit', $event) }}">
                    <td>
                        <a href="{{ route('admin.events.edit', $event) }}" class="strong">{{ $event->name }}</a>
                        <small>/offres/{{ $event->slug }}@unless ($event->show_in_menu) · hors menu @endunless</small>
                    </td>
                    <td>
                        {{ $event->starts_at ? $event->starts_at->translatedFormat('d M Y H:i') : 'Dès maintenant' }} → {{ $event->ends_at ? $event->ends_at->translatedFormat('d M Y H:i') : 'sans fin' }}
                    </td>
                    <td class="num">{{ count((array) $event->offers) }}</td>
                    <td>@if ($live)<x-admin.badge tone="green">En ligne</x-admin.badge>@elseif ($event->is_active)<x-admin.badge tone="amber">Programmée / terminée</x-admin.badge>@else<x-admin.badge tone="slate">Désactivée</x-admin.badge>@endif</td>
                    <td class="actions">
                        <a href="{{ route('event', $event) }}" class="icon-btn" target="_blank" rel="noopener" aria-label="Voir {{ $event->name }}"><x-admin.icon name="eye" :size="17" /></a>
                        <form method="POST" action="{{ route('admin.events.toggle', $event) }}">
                            @csrf @method('PATCH')
                            <button class="icon-btn" aria-label="{{ $event->is_active ? 'Désactiver' : 'Activer' }} {{ $event->name }}" title="{{ $event->is_active ? 'Désactiver' : 'Activer' }}"><x-admin.icon name="{{ $event->is_active ? 'x' : 'check' }}" :size="17" /></button>
                        </form>
                        <a href="{{ route('admin.events.edit', $event) }}" class="icon-btn" aria-label="Modifier {{ $event->name }}"><x-admin.icon name="edit" :size="17" /></a>
                        <form method="POST" action="{{ route('admin.events.destroy', $event) }}" data-confirm="La page « {{ $event->name }} » et son lien dans le menu seront supprimés.">
                            @csrf @method('DELETE')
                            <button class="icon-btn" aria-label="Supprimer {{ $event->name }}"><x-admin.icon name="trash" :size="17" /></button>
                        </form>
                    </td>
                </tr>
            @empty
                <tr><td colspan="5"><div class="empty-state"><span><x-admin.icon name="sparkles" :size="26" :stroke="1.6" /></span><b>Aucune page offre</b><p>Créez par exemple « Spécial Black Friday » avec 3 produits à prix réduit.</p></div></td></tr>
            @endforelse
            </tbody>
        </table>
    </div>
    <p class="muted" style="font-size: 12.5px; margin-top: 14px">Une page désactivée ou terminée disparaît du menu et n’accorde plus de remise dans le panier. Vous pouvez la réactiver ou la dupliquer à tout moment.</p>
</section>
@endsection
