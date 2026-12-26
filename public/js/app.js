/* Makerade Destockage — interactions */
(() => {
  'use strict';
  const B = window.MK_BASE || '';
  const $ = (s, c = document) => c.querySelector(s);
  const $$ = (s, c = document) => [...c.querySelectorAll(s)];
  const SHOP = window.MK_SHOP || {};
  const money = window.mkMoney || (n => Number(n).toFixed(2));
  const FREE_SHIP = SHOP.shipping?.freeFrom ?? 0, SHIP_FEE = SHOP.shipping?.fee ?? 0, SHOW_FREE = SHOP.shipping?.showFree !== false;
  const safe = (fn, d) => { try { return fn(); } catch (e) { return d; } };
  const load = (k, d) => safe(() => JSON.parse(localStorage.getItem(k)) ?? d, d);
  const save = (k, v) => safe(() => localStorage.setItem(k, JSON.stringify(v)));
  let CATALOG = {};
  try { CATALOG = JSON.parse($('#catalog').textContent); } catch (e) {}

  /* ---------- store ---------- */
  const store = {
    cart: load('dn_cart', {}),      // {slug: qty}
    wish: load('dn_wish', []),
    sync() { save('dn_cart', this.cart); save('dn_wish', this.wish); render(); syncCart(); },
    count() { return Object.entries(this.cart).reduce((a, [k, q]) => a + (CATALOG[k] ? q : 0), 0); },
    sub() { return Object.entries(this.cart).reduce((a, [k, q]) => a + (CATALOG[k]?.price || 0) * q, 0); },
  };

  // le panier d'un client connecté est mémorisé côté serveur (relance panier abandonné)
  let cartSyncTimer = 0;
  function syncCart() {
    const url = (window.MK_SHOP.endpoints || {}).cartSync; if (!url) return;
    clearTimeout(cartSyncTimer);
    cartSyncTimer = setTimeout(() => { fetch(url, { method: 'POST', credentials: 'same-origin', headers: { 'Content-Type': 'application/json', Accept: 'application/json', 'X-CSRF-TOKEN': window.MK_SHOP.token }, body: JSON.stringify({ items: store.cart }) }).catch(() => {}); }, 4000);
  }

  // articles qui n'existent plus au catalogue (produit retiré, pack terminé) : on les retire du panier mémorisé
  if (Object.keys(CATALOG).length) { let dirty = false; for (const k of Object.keys(store.cart)) { if (!CATALOG[k] || !(store.cart[k] > 0)) { delete store.cart[k]; dirty = true; } } if (dirty) save('dn_cart', store.cart); }

  function render() {
    setTimeout(() => dispatchEvent(new Event('mk:cart')), 0);
    const c = store.count(), w = store.wish.length;
    $$('[data-count="cart"]').forEach(b => setBadge(b, c));
    $$('[data-count="wish"]').forEach(b => setBadge(b, w));
    $$('[data-total]').forEach(t => t.textContent = money(store.sub()));
    $$('[data-wish]').forEach(b => b.classList.toggle('on', store.wish.includes(b.dataset.wish)));
  }
  function setBadge(b, n) {
    const changed = b.textContent != n;
    b.textContent = n; b.dataset.zero = n ? '0' : '1';
    if (changed) { b.classList.remove('bump'); void b.offsetWidth; b.classList.add('bump'); }
  }

  /* ---------- toast (SweetAlert2) ---------- */
  const esc = x => window.MKUI ? MKUI.esc(x) : String(x ?? '').replace(/[&<>"']/g, c => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]));
  function toast(msg, link, type = 'success') {
    const html = esc(msg) + (link ? `<a href="${esc(link[1])}">${esc(link[0])}</a>` : '');
    if (window.MKUI) MKUI.toast(html, type, { html: true }); else console.log(msg);
  }

  /* ---------- actions ---------- */
  document.addEventListener('click', e => {
    const add = e.target.closest('[data-add]');
    if (add) {
      const id = add.dataset.add;
      if (CATALOG[id]?.pack_only) { toast(CATALOG[id].pack_only, ['Voir les packs', CATALOG[id].pack_url || B + '/shop/'], 'error'); return; }
      if (CATALOG[id]?.variants?.length) { location.href = B + '/product/' + id; return; }
      let qty = add.dataset.qtyFrom ? +$(add.dataset.qtyFrom).value || 1 : 1;
      const have = store.cart[id] || 0, stock = CATALOG[id]?.stock;
      if (stock != null && have + qty > stock) {
        toast(stock > have ? `Il ne reste que ${stock} en stock.` : (stock ? `Vous avez déjà les ${stock} disponibles dans votre panier.` : 'Ce produit est en rupture de stock.'), null, 'error');
        if (have >= stock) return;
        qty = stock - have;
      }
      store.cart[id] = have + qty; store.sync();
      add.classList.add('added');
      const quick = add.hasAttribute('data-quick');
      if (!quick) { const old = add.innerHTML; add.dataset.old = add.dataset.old || old; add.innerHTML = '✓ Ajouté'; }
      setTimeout(() => { add.classList.remove('added'); if (!quick) add.innerHTML = add.dataset.old; }, 1300);
      flyToCart(add);
      if (window.mkAdded) window.mkAdded(id); else toast(`${CATALOG[id]?.name || 'Article'} ajouté au panier.`, ['Voir le panier', B + '/cart']);
      return;
    }
    const wish = e.target.closest('[data-wish]');
    if (wish) {
      e.preventDefault();
      const id = wish.dataset.wish, i = store.wish.indexOf(id);
      i > -1 ? store.wish.splice(i, 1) : store.wish.push(id);
      store.sync();
      toast(i > -1 ? 'Retiré des favoris.' : 'Ajouté à vos favoris.');
      if (document.body.dataset.page === 'wishlist') renderWishlist();
    }
  });

  function flyToCart(from) {
    const target = $('.act-cart .ic-wrap'); if (!target || (matchMedia('(prefers-reduced-motion:reduce)').matches && !document.documentElement.classList.contains('mk-motion'))) return;
    const a = from.getBoundingClientRect(), b = target.getBoundingClientRect();
    const dot = document.createElement('div');
    Object.assign(dot.style, { position: 'fixed', zIndex: 400, left: a.left + a.width / 2 + 'px', top: a.top + a.height / 2 + 'px', width: '16px', height: '16px', borderRadius: '50%', background: '#237a32', pointerEvents: 'none', transition: 'transform .8s cubic-bezier(.5,-.2,.6,1), opacity .8s' });
    document.body.appendChild(dot);
    requestAnimationFrame(() => { dot.style.transform = `translate(${b.left - a.left - a.width / 2 + 10}px, ${b.top - a.top - a.height / 2 + 10}px) scale(.4)`; dot.style.opacity = '.2'; });
    setTimeout(() => dot.remove(), 850);
  }

  /* ---------- squelette des photos produit ---------- */
  $$('.pimg').forEach(p => { const im = p.querySelector('img'); if (!im || im.complete) return; p.classList.add('sk'); const done = () => p.classList.remove('sk'); im.addEventListener('load', done, { once: true }); im.addEventListener('error', done, { once: true }); });

  /* ---------- header / scroll ---------- */
  const header = $('#header'), prog = $('#progress'), top = $('#toTop');
  const onScroll = () => {
    const y = scrollY, h = document.documentElement.scrollHeight - innerHeight;
    /* hystérésis : sinon le rétrécissement de l'en-tête décale la page, repasse sous le seuil et fait trembler l'écran */
    if (y > 90) { header.classList.add('stuck'); } else if (y < 8) { header.classList.remove('stuck'); }
    prog.style.width = (h > 0 ? y / h * 100 : 0) + '%';
    top.classList.toggle('show', y > 600);
  };
  addEventListener('scroll', onScroll, { passive: true }); onScroll();
  top.addEventListener('click', () => scrollTo({ top: 0, behavior: 'smooth' }));
  $$('[data-scroll]').forEach(a => a.addEventListener('click', e => { e.preventDefault(); $(a.getAttribute('href'))?.scrollIntoView({ behavior: 'smooth', block: 'start' }); }));

  /* ---------- reveal ---------- */
  if ('IntersectionObserver' in window) {
    const io = new IntersectionObserver(es => es.forEach(en => { if (en.isIntersecting) { en.target.classList.add('in'); io.unobserve(en.target); } }), { threshold: .12, rootMargin: '0px 0px -40px' });
    $$('.reveal').forEach((el, i) => { if (!el.style.getPropertyValue('--d') && el.closest('.car-item,.grid-item')) el.style.setProperty('--d', (i % 6) * 70 + 'ms'); io.observe(el); });
  } else $$('.reveal').forEach(el => el.classList.add('in'));

  /* ---------- category menu + drawer ---------- */
  const cm = $('#catmenu');
  $('#catbtn')?.addEventListener('click', e => { e.stopPropagation(); const o = cm.classList.toggle('open'); e.currentTarget.setAttribute('aria-expanded', o); });
  document.addEventListener('click', e => { if (!e.target.closest('#catmenu')) cm?.classList.remove('open'); if (!e.target.closest('#searchForm')) $('#suggest').hidden = true; });
  document.addEventListener('keydown', e => { if (e.key === 'Escape') { cm?.classList.remove('open'); document.body.classList.remove('menu-open'); $('#suggest').hidden = true; } });
  $('#burger')?.addEventListener('click', () => document.body.classList.add('menu-open'));
  ['#scrim', '#drawerClose'].forEach(s => $(s)?.addEventListener('click', () => document.body.classList.remove('menu-open')));

  /* ---------- sous-menus (en-tête et tiroir mobile) ---------- */
  $$('.has-sub .sub-toggle').forEach(btn => btn.addEventListener('click', e => {
    e.stopPropagation();
    const li = btn.closest('.has-sub'), open = !li.classList.contains('open');
    $$('.has-sub.open').forEach(x => x.classList.remove('open'));
    li.classList.toggle('open', open);
    btn.setAttribute('aria-expanded', open);
  }));
  document.addEventListener('click', e => { if (!e.target.closest('.has-sub')) $$('.has-sub.open').forEach(x => x.classList.remove('open')); });
  $$('.d-sub-toggle').forEach(btn => btn.addEventListener('click', () => {
    const li = btn.closest('.d-sub'), open = li.classList.toggle('open');
    btn.setAttribute('aria-expanded', open);
  }));

  /* ---------- hero slider ---------- */
  const hero = $('#hero');
  if (hero) {
    const slides = $$('.slide', hero), dots = $$('#heroDots button'); let cur = 0, timer;
    const go = n => {
      cur = (n + slides.length) % slides.length;
      slides.forEach((s, i) => s.classList.toggle('is-active', i === cur));
      dots.forEach((d, i) => d.classList.toggle('on', i === cur));
      const bar = $('#heroBar'); if (bar) { bar.classList.remove('run'); void bar.offsetWidth; bar.classList.add('run'); }
    };
    const ms = Math.max(2, +hero.dataset.interval || 5) * 1000; hero.style.setProperty('--hero-dur', ms / 1000 + 's');
    const play = () => { clearInterval(timer); timer = setInterval(() => go(cur + 1), ms); const bar = $('#heroBar'); if (bar) { bar.classList.remove('run'); void bar.offsetWidth; bar.classList.add('run'); } };
    $('#heroNext').onclick = () => { go(cur + 1); play(); };
    $('#heroPrev').onclick = () => { go(cur - 1); play(); };
    dots.forEach((d, i) => d.onclick = () => { go(i); play(); });
    hero.addEventListener('mouseenter', () => clearInterval(timer)); hero.addEventListener('mouseleave', play);
    let sx = 0; hero.addEventListener('touchstart', e => sx = e.touches[0].clientX, { passive: true });
    hero.addEventListener('touchend', e => { const d = e.changedTouches[0].clientX - sx; if (Math.abs(d) > 50) { go(cur + (d < 0 ? 1 : -1)); play(); } });
    // parallax on pointer
    hero.addEventListener('mousemove', e => {
      const r = hero.getBoundingClientRect(), x = (e.clientX - r.left) / r.width - .5, y = (e.clientY - r.top) / r.height - .5;
      $$('.slide.is-active .scene, .slide.is-active .lineup', hero).forEach(el => el.style.transform = `translate(${x * -14}px, ${y * -10}px)`);
    });
    document.addEventListener('visibilitychange', () => document.hidden ? clearInterval(timer) : play());
    play();
  }

  /* ---------- carousels ---------- */
  $$('[data-carousel]').forEach(c => {
    const tr = $('.car-track', c), prev = $('.prev', c), next = $('.next', c);
    const step = () => tr.clientWidth * .85;
    const upd = () => { prev.disabled = tr.scrollLeft < 8; next.disabled = tr.scrollLeft + tr.clientWidth >= tr.scrollWidth - 8; };
    prev.onclick = () => tr.scrollBy({ left: -step() });
    next.onclick = () => tr.scrollBy({ left: step() });
    tr.addEventListener('scroll', upd, { passive: true }); addEventListener('resize', upd); upd();
  });

  /* ---------- live search ---------- */
  const si = $('#searchInput'), sg = $('#suggest');
  si?.addEventListener('input', () => {
    const q = si.value.trim().toLowerCase(); if (q.length < 2) { sg.hidden = true; return; }
    const fold = t => t.normalize('NFD').replace(/[\u0300-\u036f]/g, '').toLowerCase();
    const words = fold(q).split(/\s+/).filter(w => /[a-z0-9]/.test(w));
    const res = Object.values(CATALOG).filter(p => { const text = fold(p.name + ' ' + p.brand + ' ' + p.variant); return !p.virtual && words.every(w => text.includes(w)); }).slice(0, 5);
    sg.innerHTML = res.length ? res.map(p => `<a href="${B}/product/${esc(p.slug)}/">${p.image ? `<img class="art photo" src="${esc(p.image)}" alt="">` : `<svg class="art" style="width:34px;height:40px" viewBox="0 0 120 140"><rect x="30" y="20" width="60" height="100" rx="12" fill="${esc(p.c1)}"/></svg>`}<span><b>${esc(p.name)}</b><small>${esc(p.variant)} · ${money(p.price)}</small></span></a>`).join('') : '<div class="none">Aucun produit trouvé</div>';
    sg.hidden = false;
  });

  /* ---------- listing sort ---------- */
  /* tri et nombre par page : la liste est paginée côté serveur, on recharge avec le bon paramètre */
  $$('[data-nav-param]').forEach(sel => sel.addEventListener('change', () => {
    const url = new URL(location.href); url.searchParams.set(sel.dataset.navParam, sel.value); url.searchParams.delete('page'); location.href = url.toString();
  }));

  /* ---------- product detail ---------- */
  $$('[data-qty]').forEach(q => q.addEventListener('click', e => {
    const b = e.target.closest('[data-q]'); if (!b) return; const i = $('input', q);
    i.value = Math.max(1, Math.min(+i.max || 99, +i.value + +b.dataset.q));
  }));
  document.addEventListener('click', e => {
    const b = e.target.closest?.('[data-set-qty]'); const i = $('#qtyVal'); if (!b || !i) return;
    i.value = Math.max(1, Math.min(+i.max || 99, +b.dataset.setQty));
    $('#pdAdd')?.scrollIntoView({ behavior: 'smooth', block: 'nearest' });
  });
  const tilt = $('#tilt');
  tilt?.parentElement.addEventListener('mousemove', e => {
    const r = tilt.parentElement.getBoundingClientRect(), x = (e.clientX - r.left) / r.width - .5, y = (e.clientY - r.top) / r.height - .5;
    tilt.style.transform = `perspective(700px) rotateY(${x * 18}deg) rotateX(${-y * 14}deg) scale(1.04)`;
  });
  tilt?.parentElement.addEventListener('mouseleave', () => tilt.style.transform = '');

  /* ---------- envoi JSON au serveur ---------- */
  async function postJson(endpoint, payload) {
    if (!SHOP.endpoints?.[endpoint]) throw new Error('Ce service n’est pas disponible sur cette version du site.');
    let res;
    try {
      res = await fetch(SHOP.endpoints[endpoint], {
        method: 'POST',
        headers: { 'Content-Type': 'application/json', Accept: 'application/json', 'X-CSRF-TOKEN': SHOP.token },
        body: JSON.stringify(payload),
      });
    } catch (e) { throw new Error('Connexion impossible. Vérifiez votre réseau et réessayez.'); }
    const data = await res.json().catch(() => ({}));
    if (res.status === 419) throw new Error('Votre session a expiré : rechargez la page puis réessayez.');
    if (!res.ok) throw new Error(data.errors ? Object.values(data.errors)[0][0] : (data.message || 'Une erreur est survenue. Réessayez.'));
    return data;
  }
  const formData = f => Object.fromEntries(new FormData(f));
  const showError = (box, msg) => { if (box) { box.textContent = msg; box.hidden = false; } else toast(msg, null, 'error'); };
  window.MK_postJson = postJson;

  /* ---------- cart page ---------- */
  const list = $('#cartList');
  const cartItems = () => Object.fromEntries(Object.entries(store.cart).filter(([k, q]) => CATALOG[k] && q > 0));
  const zones = SHOP.zones || [];
  const cityField = () => $('#checkoutForm [name=city]');
  const zoneFor = c => zones.find(z => z.name.toLowerCase() === String(c || '').trim().toLowerCase());
  const savedCode = () => load('mk_coupon', '') || '';
  let preview = null, previewTimer = 0;

  function totals() {
    const sub = store.sub(), zone = zoneFor(cityField()?.value);
    const free = zone ? zone.free_threshold : FREE_SHIP, fee = zone ? zone.fee : SHIP_FEE;
    if (zones.length > 0 && !zone && sub > 0) {
      const discount = preview && Math.abs(preview.subtotal - sub) < .005 ? preview.discount : 0;
      return { sub, discount, ship: 0, grand: sub - discount, free, fee, coupon: preview?.coupon ?? null, offers: preview?.offers || [], promotions: preview?.promotions || [], zone, pending: true, unknown: String(cityField()?.value || '').trim() !== '' };
    }
    if (preview && Math.abs(preview.subtotal - sub) < .005) return { sub, discount: preview.discount, ship: preview.shipping, grand: preview.total, free, fee, coupon: preview.coupon, offers: preview.offers || [], promotions: preview.promotions || [], zone };
    const ship = sub === 0 || (free > 0 && sub >= free) ? 0 : fee;
    return { sub, discount: 0, ship, grand: sub + ship, free, fee, coupon: null, offers: [], promotions: [], zone };
  }

  function renderDeals() {
    const box = $('#cartDeals'); if (!box) return;
    const gifts = preview?.gifts || [], lines = preview?.promotions || [], hints = preview?.hints || [];
    box.hidden = !gifts.length && !lines.length && !hints.length;
    box.innerHTML = lines.map(p => `<p class="deal-ok">✓ ${esc(p.product)} : ${esc(p.text)}${p.saving ? ` (−${money(p.saving)})` : ''}</p>`).join('')
      + gifts.map(g => `<div class="deal-gift">${g.image ? `<img src="${esc(g.image)}" alt="">` : ''}<span>${g.qty} × ${esc(g.name)}</span><b>Offert</b></div>`).join('')
      + hints.map(h => `<p class="deal-hint">${esc(h)}</p>`).join('');
  }

  function renderTotals() {
    if (!$('[data-sub]')) return;
    const t = totals();
    renderDeals();
    $('[data-sub]').textContent = money(t.sub);
    $('[data-ship]').textContent = t.sub === 0 ? money(0) : t.pending ? (t.unknown ? 'À confirmer' : 'À choisir') : (t.ship ? money(t.ship) : 'Gratuite');
    $('[data-grand]').textContent = money(t.grand);
    const row = $('[data-discount-row]');
    if (row) {
      row.hidden = !t.coupon && !t.offers.length && !t.discount;
      if (!row.hidden) {
        const parts = [...(t.coupon ? [`${t.coupon.auto ? 'Promotion' : 'Code'} ${t.coupon.code}`] : []), ...t.offers.map(o => `Offre ${o.title}`), ...(t.promotions.length ? ['Promotion'] : [])];
        $('[data-discount-label]').textContent = parts.join(' + '); $('[data-discount]').textContent = t.discount ? '−' + money(t.discount) : (t.coupon?.benefit || '');
      }
    }
    const left = t.free - t.sub;
    $('#shipBar').parentElement.style.display = SHOW_FREE ? '' : 'none';
    $('#shipBar').style.width = (t.free ? Math.min(100, t.sub / t.free * 100) : 0) + '%';
    $('#shipNote').textContent = t.sub === 0 ? '' : t.pending && t.unknown ? 'Livraison non incluse : votre zone n’est pas dans notre liste. La boutique vous confirmera le montant de la livraison avant l’envoi ; il n’est pas compris dans le total.' : t.pending ? `Les frais dépendent de votre quartier (zone de livraison)\u00a0: par exemple ${zones.slice(0, 3).map(z => z.name).join(', ')}. Cliquez sur « Passer la commande » puis choisissez le vôtre dans la liste pour voir le tarif exact.` : !t.free || !SHOW_FREE ? '' : left <= 0 ? '🎉 Livraison gratuite débloquée !' : `Ajoutez ${money(left)} pour la livraison gratuite.`;
    const info = $('#zoneInfo');
    if (info) info.textContent = t.zone ? `Livraison à ${t.zone.name}${t.zone.delay ? ' · ' + t.zone.delay : ''}` : '';
  }

  function renderPromo() {
    const box = $('#promoBox'); if (!box) return;
    const t = totals(), applied = $('#promoApplied'), form = $('#promoForm'), toggle = $('#promoToggle');
    const manual = !!(t.coupon && !t.coupon.auto);
    applied.hidden = !t.coupon; form.hidden = manual || !form.dataset.open; toggle.hidden = manual || !!form.dataset.open;
    if (t.coupon) {
      $('[data-promo-code]', applied).textContent = t.coupon.code;
      $('[data-promo-benefit]', applied).textContent = t.coupon.auto ? 'promotion automatique · ' + t.coupon.benefit : t.coupon.benefit;
      $('#promoRemove').hidden = t.coupon.auto;
    }
  }

  async function refreshPreview() {
    const items = cartItems();
    if (!SHOP.endpoints?.coupon || !Object.keys(items).length) { preview = null; renderTotals(); renderPromo(); return; }
    const code = savedCode();
    try {
      preview = await postJson('coupon', { items, code: code || null, city: cityField()?.value || null, phone: $('#checkoutForm [name=phone]')?.value || null });
    } catch (e) {
      preview = null;
      if (code) { save('mk_coupon', ''); toast(e.message, null, 'error'); return refreshPreview(); }
    }
    renderTotals(); renderPromo();
  }
  const queuePreview = () => { clearTimeout(previewTimer); previewTimer = setTimeout(refreshPreview, 280); };

  function renderCart() {
    if (!list) return;
    const ids = Object.keys(store.cart).filter(k => CATALOG[k]);
    if (!ids.length) {
      list.innerHTML = `<div class="empty"><svg class="ic" width="46" height="46" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.3" stroke-linecap="round" stroke-linejoin="round"><path d="M3 4h2.5l2.2 10.5h10.5L20.500 7H6.200"/><circle cx="9" cy="19" r="1.500"/><circle cx="17" cy="19" r="1.500"/></svg><h3>Votre panier est vide</h3><p>Vous n'avez encore rien ajouté.</p><a class="btn btn-primary" href="${B}/shop/">Commencer mes achats</a></div>`;
    } else {
      list.innerHTML = ids.map(id => {
        const p = CATALOG[id], q = store.cart[id], art = $(`[data-art="${p.base || id}"]`)?.innerHTML || (p.image ? `<a href="${esc(p.url || '#')}"><img class="art photo" src="${esc(p.image)}" alt=""></a>` : '');
        return `<div class="citem" data-id="${esc(id)}">${art}<div><h4>${esc(p.name)}</h4><p>${esc(p.variant)}</p><b>${money(p.price)}</b></div>
          <div class="citem-r"><div class="qty"><button data-c="-1" aria-label="Moins">−</button><input value="${q}" readonly><button data-c="1" aria-label="Plus">+</button></div>
          <button class="rm" data-rm="${esc(id)}">Retirer</button></div></div>`;
      }).join('');
    }
    renderTotals(); renderPromo(); queuePreview();
  }
  list?.addEventListener('click', e => {
    const row = e.target.closest('.citem'); if (!row) return; const id = row.dataset.id;
    const c = e.target.closest('[data-c]'), rm = e.target.closest('[data-rm]');
    if (c) {
      const stock = CATALOG[id]?.stock, next = Math.max(1, store.cart[id] + +c.dataset.c);
      if (stock != null && next > stock) return toast(`Il ne reste que ${stock} en stock.`, null, 'error');
      store.cart[id] = next; store.sync(); renderCart();
    }
    if (rm) {
      const name = CATALOG[id]?.name || 'ce produit';
      const confirmed = window.Swal
        ? Swal.fire({ icon: 'question', title: 'Retirer ce produit ?', text: `« ${name} » sera retiré de votre panier.`, showCancelButton: true, confirmButtonText: 'Oui, retirer', cancelButtonText: 'Non, garder', reverseButtons: true, focusCancel: true, buttonsStyling: false, customClass: { popup: 'mk-swal', confirmButton: 'mk-btn mk-btn-primary', cancelButton: 'mk-btn mk-btn-ghost' } }).then(r => r.isConfirmed)
        : Promise.resolve(confirm('Retirer ce produit du panier ?'));
      confirmed.then(ok => {
        if (!ok) return;
        row.classList.add('out');
        setTimeout(() => { delete store.cart[id]; store.sync(); renderCart(); }, 330);
      });
    }
  });

  /* code promo */
  $('#promoToggle')?.addEventListener('click', () => { $('#promoForm').dataset.open = '1'; renderPromo(); $('#promoInput').focus(); });
  $('#promoForm')?.addEventListener('submit', async e => {
    e.preventDefault();
    const code = $('#promoInput').value.trim().toUpperCase(); if (!code) return;
    save('mk_coupon', code);
    await refreshPreview();
    if (savedCode() && preview?.coupon) { toast(`Code ${preview.coupon.code} appliqué : ${preview.coupon.benefit}`); if (SHOP.confetti) MKUI.confetti({ count: 70, duration: 2000 }); $('#promoInput').value = ''; }
  });
  $('#promoRemove')?.addEventListener('click', () => { save('mk_coupon', ''); refreshPreview(); toast('Code promo retiré.'); });
  ['input', 'change'].forEach(ev => document.addEventListener(ev, e => { if (e.target.matches?.('#checkoutForm [name=city], #checkoutForm [name=phone]')) { renderTotals(); queuePreview(); } }));

  /* ---------- checkout : envoie le panier au serveur (prix, promotions et livraison recalculés côté serveur) ---------- */
  const coForm = $('#checkoutForm'), coBtn = $('#checkout'), coErr = $('#checkoutErr');
  if (coForm && SHOP.user) { ['name', 'phone', 'email'].forEach(k => { if (coForm[k] && !coForm[k].value && SHOP.user[k]) coForm[k].value = SHOP.user[k]; }); }
  coBtn?.addEventListener('click', () => {
    if (!store.count()) return toast('Votre panier est vide.', null, 'error');
    if (!SHOP.endpoints?.checkout || !coForm) return toast('La commande en ligne n’est pas disponible sur cette version du site.', null, 'error');
    coBtn.hidden = true; coForm.hidden = false; renderTotals(); queuePreview();
    coForm.scrollIntoView({ behavior: 'smooth', block: 'start' }); setTimeout(() => $('input', coForm).focus({ preventScroll: true }), 350);
  });
  // visiteur sans compte : son panier est mémorisé dès que son téléphone est saisi, pour pouvoir le relancer
  if (coForm && (SHOP.endpoints || {}).cartCapture) {
    let captureTimer = 0;
    const capture = () => {
      clearTimeout(captureTimer);
      captureTimer = setTimeout(() => {
        const phone = String(coForm.phone?.value || '').replace(/\D/g, ''); if (phone.length < 8 || !Object.keys(store.cart).length) return;
        fetch(SHOP.endpoints.cartCapture, { method: 'POST', headers: { 'Content-Type': 'application/json', Accept: 'application/json', 'X-CSRF-TOKEN': SHOP.token }, body: JSON.stringify({ phone: coForm.phone.value, phone_country: coForm.phone_country?.value, name: coForm.name?.value, email: coForm.email?.value, items: store.cart }) }).catch(() => {});
      }, 1500);
    };
    ['phone', 'name', 'email'].forEach(k => coForm[k]?.addEventListener('change', capture));
    coForm.addEventListener('input', e => { if (e.target.name === 'phone') capture(); });
  }

  coForm?.addEventListener('submit', async e => {
    e.preventDefault();
    coErr.hidden = true;
    if (!valid(coForm)) return toast('Merci de compléter les champs en rouge.', null, 'error');
    const items = cartItems();
    if (!Object.keys(items).length) return toast('Votre panier est vide.', null, 'error');
    // stock insuffisant : on le dit tout de suite, avec un bouton pour ajuster le panier
    const short = Object.entries(items).filter(([k, q]) => CATALOG[k] && typeof CATALOG[k].stock === 'number' && q > CATALOG[k].stock);
    if (short.length) {
      const lines = short.map(([k, q]) => CATALOG[k].stock > 0 ? `${esc(CATALOG[k].name)} : ${CATALOG[k].stock} disponible(s)` : `${esc(CATALOG[k].name)} : épuisé`).join('<br>');
      const fix = await MKUI.confirm({ title: 'Stock insuffisant', icon: 'warning', confirmText: 'Ajuster mon panier', cancelText: 'Plus tard', html: `<p>Certains articles ne sont plus disponibles en quantité suffisante :</p><p><b>${lines}</b></p>` });
      if (fix) { short.forEach(([k]) => { if (CATALOG[k].stock > 0) store.cart[k] = CATALOG[k].stock; else delete store.cart[k]; }); store.sync(); renderCart(); renderTotals(); queuePreview(); toast('Panier ajusté.'); }
      return;
    }
    const t = totals(), pay = coForm.querySelector('[name=payment_method]:checked')?.closest('label')?.textContent.trim() || '';
    const ok = await MKUI.confirm({
      title: 'Confirmer votre commande ?', icon: 'question', confirmText: 'Oui, je commande', cancelText: 'Vérifier',
      html: `<div class="co-sum"><div><span>Articles</span><b>${store.count()}</b></div><div><span>Livraison · ${esc(coForm.city.value)}</span><b>${t.pending ? 'À confirmer' : t.ship ? money(t.ship) : 'Gratuite'}</b></div>${t.coupon ? `<div class="disc"><span>${esc(t.coupon.code)}</span><b>${t.discount ? '−' + money(t.discount) : esc(t.coupon.benefit)}</b></div>` : ''}${(preview?.gifts || []).map(g => `<div class="disc"><span>${g.qty} × ${esc(g.name)}</span><b>Offert</b></div>`).join('')}<div class="tot"><span>${t.pending ? 'Total hors livraison' : 'Total à payer'}</span><b>${money(t.grand)}</b></div>${t.pending ? '<p class="co-warn"><b>Livraison non incluse.</b> Votre zone n’est pas dans notre liste : la boutique vous confirmera le montant de la livraison avant l’envoi.</p>' : ''}<p>${esc(pay)}${t.zone?.delay ? ' · ' + esc(t.zone.delay) : ''}</p></div>`,
    });
    if (!ok) return;
    const submit = $('#checkoutSubmit', coForm), label = submit.textContent;
    submit.disabled = true; submit.textContent = 'Envoi en cours…';
    try {
      const data = await postJson('checkout', { ...formData(coForm), items, coupon_code: savedCode() || null });
      store.cart = {}; save('mk_coupon', ''); store.sync();
      location.href = data.redirect;
    } catch (err) {
      showError(coErr, err.message); submit.disabled = false; submit.textContent = label;
      coErr.scrollIntoView({ behavior: 'smooth', block: 'center' });
      if (window.Swal) Swal.fire({ icon: 'error', title: 'Commande non enregistrée', text: err.message, confirmButtonText: 'Compris', buttonsStyling: false, customClass: { popup: 'mk-swal', confirmButton: 'mk-btn mk-btn-primary' } }); else toast(err.message, null, 'error');
    }
  });

  /* ---------- wishlist page ---------- */
  function renderWishlist() {
    const g = $('#wishGrid'); if (!g) return;
    $$('[data-wish-item]', g).forEach(el => el.hidden = !store.wish.includes(el.dataset.wishItem));
    $('#wishEmpty').hidden = store.wish.length > 0;
    $$('.reveal', g).forEach(r => r.classList.add('in'));
  }

  /* ---------- forms ---------- */
  const valid = f => { let ok = true; $$('[required]', f).forEach(i => { const bad = i.type === 'checkbox' ? !i.checked : (!i.value.trim() || (i.type === 'email' && !/^\S+@\S+\.\S+$/.test(i.value))); i.classList.toggle('invalid', bad); if (bad) ok = false; });
    // le premier champ à corriger est amené à l'écran et reçoit le curseur
    if (!ok) { const first = f.querySelector('.invalid'); if (first && first.offsetParent !== null) { first.scrollIntoView({ block: 'center', behavior: 'smooth' }); try { first.focus({ preventScroll: true }); } catch (e) {} } }
    return ok; };
  $$('form[data-validate]').forEach(f => f.addEventListener('submit', e => { if (!valid(f)) { e.preventDefault(); toast('Merci de compléter les champs en rouge.', null, 'error'); } }));
  $$('[data-toggle-pass]').forEach(b => b.addEventListener('click', () => { const i = b.parentElement.querySelector('input'); i.type = i.type === 'password' ? 'text' : 'password'; b.classList.toggle('on', i.type === 'text'); }));
  $$('[data-confirm-logout]').forEach(f => f.addEventListener('submit', async e => { if (f.dataset.ok) return; e.preventDefault(); if (await MKUI.confirm({ title: 'Se déconnecter ?', text: 'Vous pourrez vous reconnecter à tout moment.', confirmText: 'Me déconnecter' })) { f.dataset.ok = '1'; f.submit(); } }));
  $('#newsForm')?.addEventListener('submit', async e => {
    e.preventDefault(); const f = e.target;
    if (!valid(f)) { f.classList.remove('err'); void f.offsetWidth; f.classList.add('err'); return; }
    try { const data = await postJson('newsletter', formData(f)); f.reset(); toast(data.message); } catch (err) { toast(err.message, null, 'error'); }
  });
  $('#contactForm')?.addEventListener('submit', async e => {
    e.preventDefault(); const f = e.target, err = $('[data-form-error]', f), btn = $('button', f);
    if (err) err.hidden = true;
    if (!valid(f)) return;
    btn.disabled = true;
    try { const data = await postJson('contact', formData(f)); f.reset(); toast(data.message); } catch (x) { showError(err, x.message); }
    btn.disabled = false;
  });
  $$('.tabs button').forEach(b => b.addEventListener('click', () => {
    $$('.tabs button').forEach(x => x.classList.toggle('on', x === b));
    $$('[data-pane]').forEach(p => { p.hidden = p.dataset.pane !== b.dataset.tab; });
  }));
  $('#trackForm')?.addEventListener('submit', async e => {
    e.preventDefault(); const f = e.target, err = $('[data-form-error]', f), box = $('#trackResult');
    if (err) err.hidden = true;
    box.hidden = true;
    if (!f.elements.number.value.trim() && !(f.elements.phone?.value || '').replace(/\D/g, '')) return showError(err, 'Saisissez votre numéro de commande ou votre téléphone.');
    try {
      const res = await postJson('track', formData(f));
      const icons = ['<circle cx="12" cy="12" r="9"/><path d="M12 7v5l3 2"/>', '<path d="m5 12.5 4.5 4.5L19 7.5"/>', '<path d="m12 3 8 4v10l-8 4-8-4V7z"/><path d="m4 7 8 4 8-4M12 11v10"/>', '<path d="M3 6h11v10H3zM14 9h4l3 3v4h-7"/><circle cx="7" cy="18" r="1.5"/><circle cx="17" cy="18" r="1.5"/>', '<path d="m5 12.5 4.5 4.5L19 7.5"/>'];
      box.replaceChildren(...(res.orders || [res]).map(o => {
        const card = document.createElement('div'); card.className = 'track-card';
        const head = document.createElement('p'); head.className = 'track-head';
        head.textContent = `Commande ${o.number} du ${o.placed_at} · ${o.total} · ${o.status}`;
        const s = document.createElement('ol'); s.className = 'steps';
        const steps = o.cancelled ? [{ label: 'Commande annulée', state: 'cur' }] : o.steps;
        s.style.setProperty('--n', steps.length);
        s.replaceChildren(...steps.map((st, i) => {
          const li = document.createElement('li'), b = document.createElement('b');
          if (st.state !== 'todo') li.className = st.state;
          li.innerHTML = `<svg class="ic" width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">${o.cancelled ? '<path d="M6 6l12 12M18 6 6 18"/>' : icons[i % icons.length]}</svg>`;
          b.textContent = st.label; li.appendChild(b); li.style.animation = `up .5s ${i * .18}s var(--ease) both`;
          return li;
        }));
        const pay = document.createElement('p'); pay.className = 'track-pay';
        pay.textContent = `Paiement : ${o.payment.status} · ${o.payment.method}${o.payment.owes ? ' · reste ' + o.payment.due : ''}`;
        card.append(head, s, pay);
        if (o.payment.pay_url) { const a = document.createElement('a'); a.className = 'btn btn-primary'; a.href = o.payment.pay_url; a.textContent = 'Payer ou envoyer ma preuve'; card.appendChild(a); }
        return card;
      }));
      box.hidden = false;
    } catch (x) { showError(err, x.message); }
  });

  /* ---------- page transitions ---------- */
  document.addEventListener('click', e => {
    const a = e.target.closest('a[href]'); if (!a || e.defaultPrevented || e.metaKey || e.ctrlKey || e.shiftKey || a.target || a.hasAttribute('data-scroll')) return;
    const u = new URL(a.href, location.href);
    if (u.origin !== location.origin || (u.pathname === location.pathname && u.search === location.search) || u.hash && u.pathname === location.pathname) return;
    e.preventDefault(); $('#main').classList.add('leaving'); setTimeout(() => location.href = u.href, 220);
  });
  addEventListener('pageshow', e => { if (e.persisted) $('#main').classList.remove('leaving'); });

  window.MK = { store, toast, money, refreshPreview };
  render(); renderCart(); renderWishlist();
})();
