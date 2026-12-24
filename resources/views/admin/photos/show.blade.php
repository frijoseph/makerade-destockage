@extends('admin.layouts.app')
@php
    use App\Models\ProductPhotoEdit;

    $status = $edit?->status;
    $after = $edit?->preview_url ?? ($edit?->isLive() ? $edit->applied_url : null);
    $tones = ['pending' => 'amber', 'approved' => 'green', 'rejected' => 'red', 'reverted' => 'slate', 'skipped' => 'orange'];
    $isPending = $status === ProductPhotoEdit::PENDING && $edit->preview_path;
@endphp

@section('title', 'Fond de la photo — '.$product->name)
@section('heading', $product->name)
@section('subheading', ($product->variant ? $product->variant.' · ' : '').($product->category?->name ?? '').($product->brand ? ' · '.$product->brand->name : ''))
@section('actions')
    <a href="{{ route('admin.photos.index') }}" class="btn act-secondary">← Liste des photos</a>
    <a href="{{ route('admin.products.edit', $product) }}" class="btn act-secondary"><x-admin.icon name="edit" :size="17" /> Fiche produit</a>
@endsection

@section('content')
@if ($errors->has('photo'))
    <div class="card ph-alert"><x-admin.icon name="alert" :size="18" /> {{ $errors->first('photo') }}</div>
@endif

<div class="ph-review" data-review>
    <section class="card ph-stage">
        <header class="ph-stage-head">
            <div>
                @if ($edit)
                    <x-admin.badge :tone="$tones[$status] ?? 'slate'">{{ $edit->statusLabel() }}</x-admin.badge>
                    @if ($edit->status === ProductPhotoEdit::PENDING)<small class="muted">Rien n’est en ligne tant que vous n’avez pas validé.</small>@endif
                    @if ($edit->isLive())<small class="muted">Le nouveau fond est en ligne.</small>@endif
                @else
                    <x-admin.badge tone="slate">Non traité</x-admin.badge>
                @endif
            </div>
            @if ($after)
                <div class="ph-modes" role="group" aria-label="Mode de comparaison">
                    <button type="button" class="btn btn-sm is-on" data-mode="side">Côte à côte</button>
                    <button type="button" class="btn btn-sm" data-mode="wipe">Curseur</button>
                    <button type="button" class="btn btn-sm" data-mode="zoom">Zoom contour</button>
                </div>
            @endif
        </header>

        @if ($status === ProductPhotoEdit::SKIPPED)
            <p class="ph-alert" style="margin: 0 0 12px"><x-admin.icon name="alert" :size="18" /> <strong>Photo laissée intacte.</strong> Le détourage automatique risquait d’abîmer le produit : aucune proposition n’a été créée et la photo en ligne n’a pas changé. Vous pouvez essayer « Détourer même si c’est risqué » pour examiner le résultat, ou la garder telle quelle.</p>
        @endif
        @if ($edit?->risky && $edit->status === ProductPhotoEdit::PENDING)
            <p class="ph-alert" style="margin: 0 0 12px"><x-admin.icon name="alert" :size="18" /> <strong>Détourage peu fiable</strong> : des parties du produit ont pu être effacées ou du fond conservé. Vérifiez chaque bord ; au moindre doute, refusez et gardez l’original. La validation en lot ignore ces photos.</p>
        @endif
        @if ($edit && $edit->warnings)
            <ul class="ph-warnings">
                @foreach ($edit->warnings as $warning)<li><x-admin.icon name="alert" :size="16" /> {{ $warning }}</li>@endforeach
            </ul>
        @endif
        @if ($edit?->cropped_only)
            <p class="ph-note"><x-admin.icon name="check" :size="16" /> Le fond d’origine était déjà blanc uniforme : la photo a seulement été recadrée et centrée, sans détourage (aucun risque pour le produit). Choisissez « Toujours détourer » si le fond d’origine n’est pas tout à fait de la couleur voulue.</p>
        @endif

        @if (! $hasPhoto)
            <p class="empty">Ce produit n’a pas de photo : ajoutez-en une depuis sa fiche pour pouvoir traiter son fond.</p>
        @else
            <div class="ph-compare" data-compare data-mode="side">
                <figure class="ph-pane ph-before">
                    <figcaption>Avant <small>(original conservé)</small></figcaption>
                    <div class="ph-canvas" data-canvas>
                        <img src="{{ $beforeUrl }}" alt="Photo d’origine" data-before-img>
                        <span class="ph-points" data-points-layer></span>
                    </div>
                </figure>
                @if ($after)
                    <figure class="ph-pane ph-after">
                        <figcaption>Après <small>{{ $isPending ? '(proposition)' : '(en ligne)' }}</small></figcaption>
                        <div class="ph-canvas"><img src="{{ $after }}" alt="Photo avec fond neutre" data-after-img></div>
                    </figure>
                    <input type="range" min="0" max="100" value="50" class="ph-wipe" aria-label="Curseur avant / après" data-wipe>
                @else
                    <figure class="ph-pane ph-after ph-empty"><figcaption>Après</figcaption><div class="ph-canvas"><p class="muted">Lancez le traitement pour voir la proposition.</p></div></figure>
                @endif
            </div>
        @endif
    </section>

    <aside class="ph-side">
        <section class="card">
            <h2 class="ph-title">Valider</h2>
            @if ($isPending)
                <p class="muted ph-lead">Comparez les deux photos, puis choisissez. Le produit garde sa photo actuelle jusqu’à votre validation.</p>
                <form method="POST" action="{{ route('admin.photos.approve', $product) }}" class="ph-actions" @if ($edit->risky) data-confirm="Le détourage de cette photo est signalé peu fiable. Avez-vous bien vérifié chaque bord (parties manquantes, restes de fond) avant de la mettre en ligne ?" @endif>
                    @csrf
                    @if ($next)<input type="hidden" name="next" value="{{ $next }}">@endif
                    <button class="btn btn-primary block" name="go" value="{{ $next ? 'next' : '' }}"><x-admin.icon name="check" :size="17" :stroke="2.4" /> Valider{{ $next ? ' et passer au suivant' : '' }}</button>
                </form>
                <form method="POST" action="{{ route('admin.photos.reject', $product) }}" class="ph-actions">
                    @csrf
                    @if ($next)<input type="hidden" name="next" value="{{ $next }}">@endif
                    <button class="btn btn-danger block" name="go" value="{{ $next ? 'next' : '' }}"><x-admin.icon name="x" :size="17" /> Refuser{{ $next ? ' et passer au suivant' : '' }}</button>
                </form>
                <p class="muted ph-hint">{{ $pendingCount }} proposition(s) à valider au total.@if ($next) <a href="{{ route('admin.photos.show', $next) }}">Suivante →</a>@endif</p>
            @elseif ($edit?->isLive())
                <p class="muted ph-lead">Le nouveau fond est en ligne. L’original est conservé : vous pouvez le rétablir à tout moment.</p>
                <form method="POST" action="{{ route('admin.photos.revert', $product) }}" class="ph-actions" data-confirm="Rétablir la photo d’origine de « {{ $product->name }} » ?">
                    @csrf
                    <button class="btn block">Rétablir l’original</button>
                </form>
            @else
                <p class="muted ph-lead">Aucune proposition à valider. Lancez le traitement ci-dessous.</p>
            @endif
        </section>

        @if ($hasPhoto)
            <section class="card">
                <h2 class="ph-title">{{ $edit ? 'Retraiter' : 'Traiter' }} cette photo</h2>
                <p class="muted ph-lead">Le traitement repart toujours de la photo d’origine : aucun cumul de pertes.</p>
                <form method="POST" action="{{ route('admin.photos.process', $product) }}" data-reprocess>
                    @csrf
                    @if ($next)<input type="hidden" name="next" value="{{ $next }}">@endif
                    <input type="hidden" name="bg_points" value="{{ json_encode($options['bg_points']) }}" data-bg-points>
                    <input type="hidden" name="keep_points" value="{{ json_encode($options['keep_points']) }}" data-keep-points>
                    @include('admin.photos._options', ['options' => $options, 'compact' => false])

                    <div class="ph-retouch">
                        <strong>Retouche manuelle</strong>
                        <p class="muted">Cliquez sur la photo « Avant » pour guider le détourage.</p>
                        <div class="ph-tools" role="group" aria-label="Outil de retouche">
                            <label><input type="radio" name="tool" value="" checked> Aucun</label>
                            <label class="ph-tool-bg"><input type="radio" name="tool" value="bg"> Ceci est du fond</label>
                            <label class="ph-tool-keep"><input type="radio" name="tool" value="keep"> Ceci est le produit</label>
                            <button type="button" class="btn btn-sm" data-points-clear>Effacer les points</button>
                        </div>
                    </div>

                    <button class="btn btn-primary block" data-reprocess-submit><x-admin.icon name="sparkles" :size="17" /> {{ $edit ? 'Retraiter avec ces réglages' : 'Lancer le traitement' }}</button>
                </form>
            </section>
        @endif

        @if ($edit)
            <section class="card ph-meta">
                <h2 class="ph-title">Détails</h2>
                <dl>
                    <dt>Dernier traitement</dt><dd>{{ $edit->processed_at?->timezone(config('app.timezone'))->format('d/m/Y H:i') ?? '—' }}</dd>
                    @if ($edit->reviewed_at)<dt>Dernière décision</dt><dd>{{ $edit->reviewed_at->timezone(config('app.timezone'))->format('d/m/Y H:i') }}</dd>@endif
                    <dt>Méthode</dt><dd>{{ $edit->cropped_only ? 'Recadrage seul' : 'Détourage' }}</dd>
                </dl>
            </section>
        @endif
    </aside>
</div>
@endsection

@push('scripts')
<script src="{{ asset('js/admin-photos.js') }}?v={{ filemtime(public_path('js/admin-photos.js')) }}" defer></script>
@endpush
