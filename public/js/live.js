/* Makerade Destockage — interactions « e-commerce vivant » */
(() => {
  'use strict';
  const $ = (s, c = document) => c.querySelector(s);
  const $$ = (s, c = document) => [...c.querySelectorAll(s)];
  const rnd = (a, b) => a + Math.random() * (b - a);
  const SHOP = window.MK_SHOP || {};
  const money = window.mkMoney || (n => Number(n).toFixed(2));
  document.documentElement.classList.add('js');
  let CAT = {}; try { CAT = JSON.parse($('#catalog').textContent); } catch (e) {}
  const page = document.body.dataset.page;
  const B = window.MK_BASE || '';

  /* ---------- compte à rebours des ventes flash (date de fin réglée dans l'admin) ---------- */
  $$('[data-countdown]').forEach(box => {
    const end = Date.parse(box.dataset.countdown);
    if (!end) return;
    const dd = $('[data-d]', box), dl = $('[data-dl]', box), h = $('[data-h]', box), m = $('[data-m]', box), s = $('[data-s]', box);
    const set = (el, v) => { const t = String(v).padStart(2, '0'); if (el.textContent !== t) { el.textContent = t; el.classList.remove('flip'); void el.offsetWidth; el.classList.add('flip'); } };
    const tick = () => {
      const d = Math.max(0, Math.floor((end - Date.now()) / 1000));
      const days = Math.floor(d / 86400);
      if (dd) { set(dd, days); if (dl) dl.textContent = days > 1 ? 'jours' : 'jour'; }
      set(h, dd ? Math.floor(d % 86400 / 3600) : Math.floor(d / 3600)); set(m, Math.floor(d % 3600 / 60)); set(s, d % 60);
      if (!d) { clearInterval(timer); (box.closest('.fl-time, .ev-time') || box).remove(); }
    };
    const timer = setInterval(tick, 1000); tick();
  });

  /* ---------- images : fondu après chargement ---------- */
  $$('.pimg img.art.photo:not(.pimg-alt), .fcat-c img').forEach(img => {
    const box = img.parentElement, done = () => { img.classList.add('loaded'); box.classList.remove('skel'); };
    if (img.complete && img.naturalWidth) done(); else { box.classList.add('skel'); img.addEventListener('load', done, { once: true }); img.addEventListener('error', done, { once: true }); }
  });

  /* ---------- quantité directement sur la carte ---------- */
  const MK = () => window.MK;
  const syncCards = () => {
    if (!MK()) return;
    $$('.pcard').forEach(card => {
      const q = MK().store.cart[card.dataset.id] || 0, b = $('.stepper b', card);
      card.classList.toggle('has-qty', q > 0); if (b) b.textContent = q;
    });
  };
  document.addEventListener('click', e => {
    const sb = e.target.closest('.stepper [data-s]'); if (!sb || !MK()) return;
    const id = sb.closest('.pcard').dataset.id, st = MK().store;
    st.cart[id] = (st.cart[id] || 0) + +sb.dataset.s; if (st.cart[id] <= 0) delete st.cart[id]; st.sync();
  });

  /* ---------- panier latéral ---------- */
  const el = document.createElement('aside'); el.className = 'mini'; el.setAttribute('aria-label', 'Panier');
  el.innerHTML = `<div class="mini-h"><h3>Mon panier <span id="miniCount"></span></h3><button class="icon-btn" data-mclose aria-label="Fermer">✕</button></div>
    <div class="mini-body" id="miniBody"></div>
    <div class="mini-f"><div class="ship-bar"><i id="miniBar"></i></div><p class="ship-note" id="miniNote"></p>
    <div class="srow total"><span>Sous-total</span><b id="miniTotal">${money(0)}</b></div>
    <a href="${B}/cart/" class="btn btn-ghost block">Voir le panier</a><a href="${B}/cart/" class="btn btn-primary block">Commander</a></div>`;
  const scrim = document.createElement('div'); scrim.className = 'mini-scrim';
  document.body.append(scrim, el);
  const open = () => document.body.classList.add('mini-open'), close = () => document.body.classList.remove('mini-open');
  scrim.addEventListener('click', close);
  addEventListener('keydown', e => { if (e.key === 'Escape') close(); });
  const renderMini = () => {
    if (!MK()) return;
    const st = MK().store, ids = Object.keys(st.cart).filter(k => CAT[k]);
    $('#miniCount').textContent = ids.length ? `(${st.count()})` : '';
    $('#miniBody').innerHTML = ids.length ? ids.map(id => {
      const p = CAT[id], q = st.cart[id];
      return `<div class="mi" data-id="${MKUI.esc(id)}">${p.image ? `<img src="${MKUI.esc(p.image)}" alt="">` : '<div class="ph"></div>'}
        <div><b>${MKUI.esc(p.name)}</b><small>${MKUI.esc(p.variant)}</small><span class="mp">${money(p.price * q)}</span></div>
        <div class="mi-r"><div class="mi-q"><button data-ms="-1" aria-label="Moins">−</button><span>${q}</span><button data-ms="1" aria-label="Plus">+</button></div><button class="mi-x" data-mrm>Retirer</button></div></div>`;
    }).join('') : '<div class="mini-empty"><span class="big">🧴</span>Votre panier est vide.<br>Ajoutez des produits pour commencer.</div>';
    const sub = st.sub(); $('#miniTotal').textContent = money(sub);
    const FREE = SHOP.shipping?.freeFrom ?? 0;
    $('#miniBar').style.width = (FREE ? Math.min(100, sub / FREE * 100) : 0) + '%';
    $('#miniNote').textContent = !sub || !FREE ? '' : sub >= FREE ? '🎉 Livraison gratuite débloquée !' : `Ajoutez ${money(FREE - sub)} pour la livraison gratuite.`;
  };
  el.addEventListener('click', e => {
    if (e.target.closest('[data-mclose]')) return close();
    const row = e.target.closest('.mi'); if (!row || !MK()) return; const id = row.dataset.id, st = MK().store;
    const b = e.target.closest('[data-ms]'), rm = e.target.closest('[data-mrm]');
    if (b) { st.cart[id] = Math.max(0, (st.cart[id] || 0) + +b.dataset.ms); if (!st.cart[id]) delete st.cart[id]; st.sync(); }
    if (rm) { delete st.cart[id]; st.sync(); }
  });
  addEventListener('mk:cart', () => { syncCards(); renderMini(); });
  // Le panier ne s'ouvre jamais tout seul : une confirmation discrète propose de l'ouvrir (lien « Voir le panier »).
  window.mkAdded = id => { const name = CAT[id] ? CAT[id].name : 'Article'; MK().toast(`${name} ajouté au panier.`, page === 'cart' || document.querySelector('.ai-root.is-open') ? null : ['Voir le panier', B + '/cart']); };
  document.addEventListener('click', e => {
    const link = e.target.closest('.mk-toast a[href$="/cart"]'); if (!link || page === 'cart') return;
    e.preventDefault(); renderMini(); open();
  });
  // un clic sur l'icône du panier ouvre le panier latéral
  document.addEventListener('click', e => {
    const c = e.target.closest('.act-cart'); if (!c || page === 'cart') return;
    e.preventDefault(); renderMini(); open();
  }, true);
  setTimeout(() => { syncCards(); renderMini(); }, 60);

  /* ---------- notifications : achats récents RÉELS (ville + produit, jamais le nom du client) en alternance avec les messages de confiance ---------- */
  const sales = (SHOP.recentSales || []).filter(s => CAT[s.slug]);
  const proof = (SHOP.socialProof && SHOP.socialProof.messages) || [];
  const queue = [];
  for (let i = 0; i < Math.max(sales.length, proof.length); i++) { if (sales[i]) queue.push({ sale: sales[i] }); if (proof[i % (proof.length || 1)] && (sales.length === 0 || i < sales.length)) queue.push({ msg: proof[i % proof.length] }); }
  if (!queue.length) proof.forEach(m => queue.push({ msg: m }));
  if (queue.length && ['home', 'shop', 'deals', 'arrivals', 'product', 'event', 'cart'].includes(page)) {
    const ago = min => min < 60 ? `il y a ${Math.max(1, min)} min` : min < 1440 ? `il y a ${Math.round(min / 60)} h` : `il y a ${Math.round(min / 1440)} j`;
    const gap = Math.max(6, (SHOP.socialProof && SHOP.socialProof.interval) || 18) * 1000;
    let next = 0;
    const show = () => {
      if (document.hidden) return schedule();
      const entry = queue[next++ % queue.length], old = $('.sale'); if (old) old.remove();
      const box = document.createElement('div'); box.className = 'sale';
      const txt = document.createElement('div'), meta = document.createElement('small');
      if (entry.sale) {
        const p = CAT[entry.sale.slug], link = document.createElement('a');
        if (p.image) { const img = document.createElement('img'); img.src = p.image; img.alt = ''; box.appendChild(img); }
        link.href = `${B}/product/${p.slug}/`; link.textContent = p.name; meta.textContent = ago(entry.sale.minutes);
        txt.append(`Commandé à ${entry.sale.city}`, document.createElement('br'), link, meta);
      } else {
        const m = entry.msg, strong = document.createElement('b'); strong.textContent = m.title || '';
        const ic = document.createElement('span'); ic.className = 'sale-ic'; ic.textContent = '✓'; box.appendChild(ic);
        if (m.title) txt.append(strong, document.createElement('br'));
        if (m.url) { const a = document.createElement('a'); a.href = m.url; a.textContent = m.text; txt.append(a); } else txt.append(m.text);
      }
      const close = document.createElement('button'); close.setAttribute('aria-label', 'Fermer'); close.textContent = '✕';
      box.append(txt, close);
      document.body.appendChild(box);
      requestAnimationFrame(() => requestAnimationFrame(() => box.classList.add('show')));
      const hide = () => { box.classList.remove('show'); setTimeout(() => box.remove(), 700); };
      close.addEventListener('click', hide); setTimeout(hide, 6000); schedule();
    };
    const schedule = () => setTimeout(show, gap + rnd(0, 4000));
    setTimeout(show, 7000);
  }

  /* ---------- placeholder de recherche « machine à écrire » (produits réels du catalogue) ---------- */
  const inp = $('#searchInput');
  const words = Object.values(CAT).filter(p => !p.virtual).sort(() => Math.random() - .5).slice(0, 6).map(p => `${p.name}…`);
  if (inp && words.length) {
    let w = 0, i = 0, dir = 1;
    const tick = () => {
      if (document.activeElement === inp || inp.value) return setTimeout(tick, 700);
      const full = words[w]; i += dir; inp.placeholder = 'Rechercher ' + full.slice(0, i);
      if (dir > 0 && i >= full.length) { dir = -1; return setTimeout(tick, 1500); }
      if (dir < 0 && i <= 0) { dir = 1; w = (w + 1) % words.length; }
      setTimeout(tick, dir > 0 ? 70 : 32);
    };
    setTimeout(tick, 1200);
  }
})();

/* recherche (?q=) côté navigateur : utile pour la version statique */
(() => {
  const q = new URLSearchParams(location.search).get('q'), grid = document.querySelector('#pgrid');
  if (!q || !grid) return;
  const t = q.toLowerCase(); let n = 0;
  grid.querySelectorAll('.grid-item').forEach(g => { const ok = g.textContent.toLowerCase().includes(t); g.hidden = !ok; if (ok) n++; });
  const c = document.querySelector('.count b'); if (c) c.textContent = n;
})();

/* Page événement : le slider des offres défile tout seul (pause au toucher / survol) */
(function () {
  var s = document.querySelector('[data-ev-slider]');
  if (!s || window.matchMedia('(prefers-reduced-motion: reduce)').matches) { return; }
  var paused = false, i = 0;
  ['pointerdown', 'mouseenter', 'focusin'].forEach(function (e) { s.addEventListener(e, function () { paused = true; }); });
  ['mouseleave', 'focusout'].forEach(function (e) { s.addEventListener(e, function () { paused = false; }); });
  s.addEventListener('pointerup', function () { setTimeout(function () { paused = false; }, 4000); });
  setInterval(function () {
    var slides = s.children;
    if (paused || slides.length < 2 || s.scrollWidth <= s.clientWidth + 4) { return; }
    i = (i + 1) % slides.length;
    var atEnd = s.scrollLeft + s.clientWidth >= s.scrollWidth - 4;
    s.scrollTo({ left: atEnd ? 0 : slides[i].offsetLeft - slides[0].offsetLeft, behavior: 'smooth' });
    if (atEnd) { i = 0; }
  }, 3200);
})();
