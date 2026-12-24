@php
    $compact = $compact ?? false;
    $swatches = ['#FFFFFF' => 'Blanc', '#F7F7F5' => 'Blanc cassé', '#F2F2F2' => 'Gris très clair', '#EDEDED' => 'Gris clair'];
@endphp
<div class="ph-grid">
    <div class="field">
        <span>Couleur du fond</span>
        <div class="ph-color">
            <input type="color" name="background" value="{{ $options['background'] }}" aria-label="Couleur du fond" data-photo-color>
            @foreach ($swatches as $hex => $label)
                <button type="button" class="ph-swatch" style="background: {{ $hex }}" title="{{ $label }}" aria-label="{{ $label }}" data-photo-swatch="{{ $hex }}"></button>
            @endforeach
        </div>
        <small>Blanc ou gris très clair.</small>
    </div>
    <div class="field">
        <span>Tolérance du fond <em data-range-out="tolerance">{{ $options['tolerance'] }}</em></span>
        <input type="range" name="tolerance" min="1" max="100" value="{{ $options['tolerance'] }}" data-range="tolerance">
        <small>Plus haut : retire plus de nuances proches du fond. Baissez pour un produit clair.</small>
    </div>
    <div class="field">
        <span>Marge autour du produit <em data-range-out="margin">{{ $options['margin'] }} %</em></span>
        <input type="range" name="margin" min="0" max="30" value="{{ $options['margin'] }}" data-range="margin" data-suffix=" %">
        <small>Identique de chaque côté, produit centré.</small>
    </div>
    <div class="field">
        <span>Méthode</span>
        <select name="mode">
            <option value="auto" @selected($options['mode'] === 'auto')>Automatique (recommandé)</option>
            <option value="cut" @selected($options['mode'] === 'cut')>Toujours détourer</option>
            <option value="crop" @selected($options['mode'] === 'crop')>Recadrer seulement (sans détourage)</option>
        </select>
        <small>Automatique : si le fond est déjà blanc uniforme, la photo est seulement recadrée et centrée.</small>
    </div>
    @unless ($compact)
        <div class="field ph-check-field">
            <input type="hidden" name="force" value="0"><label class="ph-inline"><input type="checkbox" name="force" value="1" @checked($options['force'])> <span>Détourer même si c’est risqué</span></label>
            <small>À n’utiliser que pour examiner le résultat : la photo est signalée « peu fiable ».</small>
        </div>
        <div class="field">
            <span>Finesse du contour <em data-range-out="feather">{{ $options['feather'] }}</em></span>
            <input type="range" name="feather" min="0" max="3" value="{{ $options['feather'] }}" data-range="feather">
            <small>0 : bord très net · 3 : bord plus doux.</small>
        </div>
        <div class="field">
            <span>Décalage du contour <em data-range-out="edge">{{ $options['edge'] }}</em></span>
            <input type="range" name="edge" min="-3" max="3" value="{{ $options['edge'] }}" data-range="edge">
            <small>Positif : grignote le liseré clair restant. Négatif : rend du contour.</small>
        </div>
    @endunless
    <div class="field ph-check-field">
        <input type="hidden" name="intact" value="0"><label class="ph-inline"><input type="checkbox" name="intact" value="1" @checked($options['intact'])> <span>Mode intact (recommandé)</span></label>
        <small>Les pixels du produit sont copiés tels quels : pas de réduction, pas de recompression (sortie sans perte), contour franc. Seul le fond change. Si le détourage risque d’abîmer le produit, la photo est laissée intacte.</small>
    </div>
    <div class="field ph-check-field">
        <label class="ph-inline"><input type="checkbox" name="ignore_shadows" value="1" @checked($options['ignore_shadows'])> <span>Ignorer les ombres portées</span></label>
        <small>Retire l’ombre grise sous le produit (le produit sombre sur fond clair reste protégé).</small>
    </div>
</div>
