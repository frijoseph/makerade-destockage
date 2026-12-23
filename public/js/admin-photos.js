/* Makerade — fond des photos produit : traitement par lot, validation, comparaison avant / après, retouche. */
(() => {
  'use strict';
  const $ = (s, c = document) => c.querySelector(s);
  const $$ = (s, c = document) => [...c.querySelectorAll(s)];
  const UI = () => window.MKUI;
  const csrf = () => UI()?.csrf?.() || document.querySelector('meta[name="csrf-token"]')?.content || '';
  const esc = s => String(s ?? '').replace(/[&<>"']/g, c => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]));

  async function post(url, body) {
    const res = await fetch(url, { method: 'POST', headers: { Accept: 'application/json', 'Content-Type': 'application/json', 'X-CSRF-TOKEN': csrf() }, body: JSON.stringify(body || {}) });
    const data = await res.json().catch(() => ({}));
    const firstError = data.errors ? Object.values(data.errors)[0]?.[0] : null;
    return { ok: res.ok, data: { ...data, message: firstError || data.message || (res.ok ? '' : 'Erreur ' + res.status) } };
  }

  /* ---------- réglages (curseurs, pastilles de couleur) : communs aux deux pages ---------- */
  function bindOptions(root) {
    $$('[data-range]', root).forEach(input => {
      const out = $(`[data-range-out="${input.dataset.range}"]`, root);
      const sync = () => { if (out) out.textContent = input.value + (input.dataset.suffix || ''); };
      input.addEventListener('input', sync); sync();
    });
    const color = $('[data-photo-color]', root);
    $$('[data-photo-swatch]', root).forEach(btn => btn.addEventListener('click', () => { if (color) color.value = btn.dataset.photoSwatch.toLowerCase(); }));
  }
  const readOptions = form => {
    const out = {};
    new FormData(form).forEach((v, k) => { if (k !== 'tool') out[k] = v; });
    out.ignore_shadows = !!$('[name="ignore_shadows"]', form)?.checked;
    return out;
  };

  /* ---------- page liste : sélection + lots ---------- */
  function initList(root) {
    const urls = JSON.parse(root.dataset.urls);
    const url = (key, id) => urls[key].replace('__id__', id);
    const optionsForm = $('[data-photo-options]', root);
    bindOptions(optionsForm);
    const checks = () => $$('[data-photo-check]', root).filter(c => !c.disabled);
    const countEl = $('[data-photo-count]', root);
    const extra = new Set();  // ids cochés "tous les résultats filtrés" (au-delà de la page)
    const selected = () => [...new Set([...checks().filter(c => c.checked).map(c => +c.value), ...extra])];
    const refresh = () => { countEl.textContent = selected().length + ' sélectionné(s)'; };
    checks().forEach(c => c.addEventListener('change', refresh));
    $('[data-photo-all]', root)?.addEventListener('change', e => { checks().forEach(c => { c.checked = e.target.checked; }); if (!e.target.checked) extra.clear(); refresh(); });
    $('[data-photo-all-filtered]', root)?.addEventListener('click', async () => {
      const res = await fetch(urls.ids + location.search, { headers: { Accept: 'application/json' } });
      const data = await res.json().catch(() => ({ ids: [] }));
      checks().forEach(c => { c.checked = true; });
      (data.ids || []).forEach(id => extra.add(+id)); refresh();
      UI()?.toast?.((data.ids || []).length + ' produit(s) sélectionné(s)' + (data.capped ? ' (limité à 500 par lot)' : '') + '.', 'success');
    });

    const progress = $('[data-photo-progress]', root);
    const bar = $('[data-photo-progress-bar]', root);
    const label = $('[data-photo-progress-label]', root);
    const log = $('[data-photo-log]', root);
    let cancelled = false;
    $('[data-photo-cancel]', root)?.addEventListener('click', () => { cancelled = true; });

    const updateRow = (id, d) => {
      const row = $(`[data-photo-row="${id}"]`, root); if (!row) return;
      const after = $('[data-photo-after]', row);
      if (d.after && after) after.innerHTML = `<a href="${url('show', id)}" class="ph-thumb"><img src="${esc(d.after)}?t=${Date.now()}" alt="Photo traitée"></a>`;
      const state = $('[data-photo-state]', row);
      if (state && d.label) state.innerHTML = `<span class="badge tone-${{ pending: 'amber', approved: 'green', rejected: 'red', reverted: 'slate', skipped: 'orange' }[d.status] || 'slate'}">${esc(d.label)}</span>` + ((d.warnings || []).length ? ' <span class="badge tone-red">Alerte</span>' : '');
    };

    /* ---------- outil de détourage local : export des photos, import des masques ---------- */
    $('[data-photo-export]', root)?.addEventListener('click', () => {
      const ids = selected();
      if (!ids.length) { UI()?.errors?.('Cochez au moins un produit à exporter (200 au maximum).'); return; }
      location.href = urls.export + '?' + ids.slice(0, 200).map(id => 'ids[]=' + id).join('&');
    });
    const maskInput = $('[data-photo-import-input]', root);
    $('[data-photo-import]', root)?.addEventListener('click', () => maskInput?.click());
    maskInput?.addEventListener('change', async () => {
      const files = [...maskInput.files].filter(f => /^\d+\.png$/i.test(f.name));
      const ignored = maskInput.files.length - files.length;
      if (!files.length) { UI()?.errors?.('Aucun masque valide : les fichiers doivent s’appeler « numéro.png » (ceux produits par l’outil).'); maskInput.value = ''; return; }
      const options = readOptions(optionsForm);
      progress.hidden = false; log.innerHTML = ''; cancelled = false; bar.style.width = '0%';
      let ok = 0, failed = 0;
      for (let i = 0; i < files.length && !cancelled; i++) {
        const id = parseInt(files[i].name, 10);
        label.textContent = `Application des masques ${i + 1} / ${files.length}…`;
        const form = new FormData();
        form.append('mask', files[i]);
        ['background', 'margin'].forEach(k => { if (options[k] != null) form.append(k, options[k]); });
        const res = await fetch(url('mask', id), { method: 'POST', headers: { Accept: 'application/json', 'X-CSRF-TOKEN': csrf() }, body: form });
        const data = await res.json().catch(() => ({}));
        const message = data.errors ? Object.values(data.errors)[0]?.[0] : data.message;
        if (res.ok) { ok++; updateRow(id, data); } else { failed++; }
        const li = document.createElement('li'); li.className = res.ok ? 'good' : 'bad';
        li.textContent = `Produit ${id} : ` + (res.ok ? 'proposition prête' : message);
        log.prepend(li); bar.style.width = Math.round(((i + 1) / files.length) * 100) + '%';
      }
      label.textContent = `Terminé : ${ok} proposition(s) prête(s)` + (failed ? `, ${failed} échec(s)` : '') + (ignored ? `, ${ignored} fichier(s) ignoré(s)` : '') + '. Examinez-les puis validez.';
      $('[data-photo-cancel]', root).textContent = 'Fermer';
      $('[data-photo-cancel]', root).onclick = () => { progress.hidden = true; location.reload(); };
      maskInput.value = '';
    });

    async function processBatch(ids) {
      const options = readOptions(optionsForm);
      progress.hidden = false; log.innerHTML = ''; cancelled = false; bar.style.width = '0%';
      let ok = 0, failed = 0;
      for (let i = 0; i < ids.length && !cancelled; i++) {
        label.textContent = `Traitement ${i + 1} / ${ids.length}…`;
        const name = $(`[data-photo-row="${ids[i]}"] .strong`, root)?.textContent?.trim() || ('Produit ' + ids[i]);
        const { ok: good, data } = await post(url('process', ids[i]), options);
        if (good) { ok++; updateRow(ids[i], data); } else { failed++; }
        const li = document.createElement('li'); li.className = good ? (((data.warnings || []).length || data.status === 'skipped') ? 'warn' : 'good') : 'bad';
        li.textContent = `${name} : ` + (good ? (data.status === 'skipped' ? 'laissée intacte (non traitable sans risque)' : ((data.warnings || []).length ? 'à vérifier — ' + data.warnings[0] : 'proposition prête')) : data.message);
        log.prepend(li); bar.style.width = Math.round(((i + 1) / ids.length) * 100) + '%';
      }
      label.textContent = (cancelled ? 'Arrêté : ' : 'Terminé : ') + ok + ' proposition(s) prête(s)' + (failed ? ', ' + failed + ' échec(s)' : '') + '. Examinez-les puis validez.';
      $('[data-photo-cancel]', root).textContent = 'Fermer';
      $('[data-photo-cancel]', root).onclick = () => { progress.hidden = true; location.reload(); };
    }

    $$('[data-photo-do]', root).forEach(btn => btn.addEventListener('click', async () => {
      const ids = selected();
      if (!ids.length) { UI()?.errors?.('Cochez au moins un produit.'); return; }
      const action = btn.dataset.photoDo;
      if (action === 'process') {
        if (ids.length > 1 && !(await UI().confirm({ title: `Traiter ${ids.length} produits ?`, text: 'Chaque photo reçoit une proposition à valider ; rien ne change en ligne tant que vous ne validez pas. Gardez cette page ouverte pendant le traitement.', confirmText: 'Lancer' }))) return;
        return processBatch(ids);
      }
      const verbs = { approve: ['Valider', 'mettre en ligne le nouveau fond de'], reject: ['Refuser', 'refuser la proposition de'], revert: ['Rétablir', 'rétablir la photo d’origine de'] }[action];
      if (!(await UI().confirm({ title: `${verbs[0]} ${ids.length} photo(s) ?`, text: `Vous allez ${verbs[1]} ${ids.length} produit(s). Pour une validation en lot, vérifiez d’abord les aperçus avant / après.`, confirmText: verbs[0], danger: action !== 'approve' }))) return;
      const { ok, data } = await post(urls.bulk, { action, ids });
      if (!ok) { UI().errors(data.message); return; }
      UI().flashNext?.(data.message); location.reload();
    }));
  }

  /* ---------- page d'examen : comparaison + retouche ---------- */
  function initReview(root) {
    const compare = $('[data-compare]', root);
    const modeBtns = $$('[data-mode]', root);
    const setMode = mode => { if (!compare) return; compare.dataset.mode = mode; modeBtns.forEach(b => b.classList.toggle('is-on', b.dataset.mode === mode)); };
    modeBtns.forEach(b => b.addEventListener('click', () => setMode(b.dataset.mode)));
    const wipe = $('[data-wipe]', root);
    const applyWipe = () => { if (compare && wipe) compare.style.setProperty('--wipe', wipe.value + '%'); };
    wipe?.addEventListener('input', applyWipe); applyWipe();

    // Zoom sur le contour : les deux images sont agrandies autour du pointeur, au même endroit.
    $$('[data-canvas], .ph-after .ph-canvas', root).forEach(canvas => {
      const move = e => {
        if (compare.dataset.mode !== 'zoom') return;
        const r = canvas.getBoundingClientRect(); const x = ((e.clientX - r.left) / r.width) * 100; const y = ((e.clientY - r.top) / r.height) * 100;
        compare.style.setProperty('--zx', x + '%'); compare.style.setProperty('--zy', y + '%');
      };
      canvas.addEventListener('pointermove', move);
    });

    // Points de retouche (positions relatives 0..1 sur la photo d'origine).
    const form = $('[data-reprocess]', root);
    if (!form) return;
    bindOptions(form);
    const layer = $('[data-points-layer]', root);
    const bgInput = $('[data-bg-points]', form), keepInput = $('[data-keep-points]', form);
    let bg = JSON.parse(bgInput.value || '[]'), keep = JSON.parse(keepInput.value || '[]');
    const draw = () => {
      if (!layer) return;
      layer.innerHTML = bg.map(p => `<i class="bg" style="left:${p[0] * 100}%;top:${p[1] * 100}%"></i>`).join('') + keep.map(p => `<i class="keep" style="left:${p[0] * 100}%;top:${p[1] * 100}%"></i>`).join('');
      bgInput.value = JSON.stringify(bg); keepInput.value = JSON.stringify(keep);
    };
    draw();
    const canvas = $('[data-canvas]', root), img = $('[data-before-img]', root);
    canvas?.addEventListener('click', e => {
      const tool = $('[name="tool"]:checked', form)?.value; if (!tool || !img) return;
      const r = img.getBoundingClientRect();
      const x = (e.clientX - r.left) / r.width, y = (e.clientY - r.top) / r.height;
      if (x < 0 || x > 1 || y < 0 || y > 1) return;
      (tool === 'bg' ? bg : keep).push([+x.toFixed(4), +y.toFixed(4)]); draw();
    });
    $('[data-points-clear]', form)?.addEventListener('click', () => { bg = []; keep = []; draw(); });
    $$('[name="tool"]', form).forEach(r => r.addEventListener('change', () => canvas?.classList.toggle('is-picking', !!r.value && r.checked)));
    form.addEventListener('submit', () => { const b = $('[data-reprocess-submit]', form); if (b) { b.disabled = true; b.innerHTML = 'Traitement en cours…'; } });
  }

  document.addEventListener('DOMContentLoaded', () => {
    const list = $('[data-photos]'); if (list) initList(list);
    const review = $('[data-review]'); if (review) initReview(review);
  });
})();
