/* Mouvement fluide : apparition au défilement, vague au toucher, rebond du panier, hauteur de la barre mobile. */
(() => {
  'use strict';
  const root = document.documentElement;
  const force = root.classList.contains('mk-motion');
  const reduce = matchMedia('(prefers-reduced-motion: reduce)').matches && !force;
  const $$ = (s, c = document) => [...c.querySelectorAll(s)];

  /* hauteur réelle de la barre mobile (inclut la zone de sécurité et le zoom de texte du téléphone) */
  const nav = document.querySelector('.mnav');
  if (nav) {
    const setH = () => root.style.setProperty('--mnav-h', Math.ceil(nav.getBoundingClientRect().height) + 'px');
    setH(); addEventListener('resize', setH); addEventListener('orientationchange', setH);
    if ('ResizeObserver' in window) new ResizeObserver(setH).observe(nav);
  }

  /* apparition au défilement : titres, cartes, blocs, colonnes du pied de page… (les .reveal existants gardent leur animation) */
  const TARGETS = [
    '.fsec-h', '.why-i', '.stat', '.fcat:not(.reveal)', '.pcard:not(.reveal)', '.fb:not(.reveal)', '.newsband-in', '.cleantest',
    '.ff-cols > *', '.ff-bottom', '.acc-order', '.ok-card', '.cart-line', '.cart-item', '.sum-card', '.order-card', '.cform > *', '.track-card',
    '.info-page h2', '.info-page p', '.article-card', '.blog-card', '.brand-card', '.contact-card', '.listing-head', '.filters',
  ].join(',');

  if (!reduce && 'IntersectionObserver' in window) {
    const io = new IntersectionObserver(entries => entries.forEach(en => {
      if (!en.isIntersecting) return; en.target.classList.add('mk-in'); io.unobserve(en.target);
    }), { threshold: .08, rootMargin: '0px 0px -30px 0px' });

    const seen = new WeakSet();
    const scan = (scope = document) => {
      const els = $$(TARGETS, scope).filter(el => !seen.has(el) && !el.classList.contains('reveal') && !el.closest('.reveal'));
      els.forEach((el, i) => {
        seen.add(el);
        const r = el.getBoundingClientRect();
        if (r.top < innerHeight * .92 && r.bottom > 0) { el.classList.add('mk-rv', 'mk-in'); return; } // déjà visible : pas de saut
        el.classList.add('mk-rv');
        if (el.matches('.ff-cols > *, .why-i, .fcat, .pcard, .stat')) el.style.setProperty('--d', (i % 4) * 70 + 'ms');
        io.observe(el);
      });
    };
    scan();
    // contenus ajoutés plus tard (filtres, chargement de produits, panier)
    if ('MutationObserver' in window) {
      let t = 0; new MutationObserver(() => { clearTimeout(t); t = setTimeout(scan, 120); }).observe(document.getElementById('main') || document.body, { childList: true, subtree: true });
    }
    // sécurité : rien ne doit rester invisible
    setTimeout(() => $$('.mk-rv:not(.mk-in)').forEach(el => { const r = el.getBoundingClientRect(); if (r.top < innerHeight && r.bottom > 0) el.classList.add('mk-in'); }), 2500);
  }

  /* vague au toucher sur les boutons */
  if (!reduce) {
    addEventListener('pointerdown', e => {
      const el = e.target.closest('.btn, .mk-btn, .btn-add, .fh-btn, .nb-btn, .ai-chip, .mnav a');
      if (!el || el.disabled) return;
      if (getComputedStyle(el).position === 'static') el.style.position = 'relative';
      el.classList.add('mk-ripple');
      const r = el.getBoundingClientRect(), size = Math.max(r.width, r.height) * 2;
      const w = document.createElement('i'); w.className = 'mk-wave';
      w.style.cssText = `width:${size}px;height:${size}px;left:${e.clientX - r.left - size / 2}px;top:${e.clientY - r.top - size / 2}px`;
      el.appendChild(w); setTimeout(() => w.remove(), 650);
    }, { passive: true });
  }

  /* rebond du bouton panier de la barre mobile quand on ajoute un produit */
  document.addEventListener('click', e => {
    if (reduce || !e.target.closest('[data-add]')) return;
    const fab = document.querySelector('.mnav-fab'); if (!fab) return;
    fab.classList.remove('mk-bump'); void fab.offsetWidth; setTimeout(() => fab.classList.add('mk-bump'), 350);
  }, true);

  /* ---------- panier : barre de paiement fixe (mobile) : « Passer la commande », puis « Confirmer la commande » ---------- */
  (function cartBar() {
    const bar = document.getElementById('cartBar'), main = document.getElementById('checkout');
    if (!bar || !main) return;
    const list = document.getElementById('cartList'), form = document.getElementById('checkoutForm');
    const submit = document.getElementById('checkoutSubmit'), go = document.getElementById('cartBarGo');
    const total = document.querySelector('[data-grand]'), out = document.getElementById('cartBarTotal');
    const label = go.firstChild && go.firstChild.nodeType === 3 ? go.firstChild : null;
    const askLabel = label ? label.textContent : '';
    let mainVisible = false, submitVisible = false;
    const paint = () => {
      const filled = !!(list && list.querySelector('.citem')), formOpen = !!form && !form.hidden;
      if (out && total) out.textContent = total.textContent;
      if (label) label.textContent = formOpen ? 'Confirmer la commande ' : askLabel;
      const on = filled && (formOpen ? !submitVisible : !mainVisible);
      bar.hidden = !filled;
      bar.classList.toggle('show', on);
      document.documentElement.classList.toggle('mk-cartbar', on);
    };
    if ('IntersectionObserver' in window) {
      new IntersectionObserver(([en]) => { mainVisible = en.isIntersecting; paint(); }, { rootMargin: '0px 0px -80px 0px' }).observe(main);
      if (submit) new IntersectionObserver(([en]) => { submitVisible = en.isIntersecting; paint(); }, { rootMargin: '0px 0px -80px 0px' }).observe(submit);
    }
    const mo = new MutationObserver(paint);
    [list, total, form].forEach(el => el && mo.observe(el, { childList: true, subtree: true, characterData: true, attributes: true, attributeFilter: ['hidden'] }));
    go.addEventListener('click', () => {
      if (form && !form.hidden) { if (form.requestSubmit) form.requestSubmit(); else if (submit) submit.click(); } else { main.click(); }
    });
    main.addEventListener('click', () => setTimeout(() => { if (form && !form.hidden) form.scrollIntoView({ behavior: 'smooth', block: 'start' }); }, 60));
    paint();
  })();
/* ---------- paiement : infos du moyen choisi (numéro marchand) + bouton Copier ---------- */
  (function payInfo() {
    const radios = document.querySelectorAll('input[name=payment_method]');
    const show = () => {
      const cur = document.querySelector('input[name=payment_method]:checked');
      document.querySelectorAll('[data-pay-info]').forEach(p => { p.hidden = !cur || p.dataset.payInfo !== cur.value; });
    };
    radios.forEach(r => r.addEventListener('change', show));
    show();
    document.addEventListener('click', async e => {
      const b = e.target.closest('.pay-copy'); if (!b) return;
      const ok = window.MKUI ? await MKUI.copy(b.dataset.copy) : false;
      const old = b.textContent; b.textContent = ok ? 'Copié ✓' : 'Copiez-le à la main';
      setTimeout(() => { b.textContent = old; }, 1800);
    });
  })();
  /* ---------- boutique : la catégorie active est ramenée dans la bande de filtres ---------- */
  (function activeChip() {
    const strip = document.querySelector('.chips'), on = strip && strip.querySelector('.chip.on');
    if (strip && on && strip.scrollWidth > strip.clientWidth) strip.scrollLeft = on.offsetLeft - (strip.clientWidth - on.offsetWidth) / 2;
  })();
})();
