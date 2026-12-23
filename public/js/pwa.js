/* PWA : service worker, proposition d'installation et notifications push (boutique + administration). */
(() => {
  'use strict';
  const C = window.MK_PWA; if (!C || !C.enabled) return;
  const $ = (s, r = document) => r.querySelector(s);
  const ls = { get: k => { try { return localStorage.getItem(k); } catch (e) { return null; } }, set: (k, v) => { try { localStorage.setItem(k, v); } catch (e) {} } };
  const csrf = () => document.querySelector('meta[name="csrf-token"]')?.content || '';
  const toast = (m, t = 'success') => window.MKUI?.toast ? window.MKUI.toast(m, t) : null;
  const isStandalone = () => matchMedia('(display-mode: standalone)').matches || navigator.standalone === true;
  const isIOS = () => /iphone|ipad|ipod/i.test(navigator.userAgent) || (navigator.platform === 'MacIntel' && navigator.maxTouchPoints > 1);
  const isMobile = () => matchMedia('(max-width: 820px)').matches && matchMedia('(pointer: coarse)').matches;
  const reduce = matchMedia('(prefers-reduced-motion: reduce)').matches && !document.documentElement.classList.contains('mk-motion');

  /* ---------- service worker ---------- */
  let swReady = null;
  if ('serviceWorker' in navigator && (location.protocol === 'https:' || location.hostname === 'localhost' || location.hostname.endsWith('.test'))) {
    // Périmètre à part (/mk-push/) : le service worker ne contrôle aucune page (une page contrôlée perdait ses messages et sa connexion
    // dans Chrome) mais reste enregistré pour les notifications. L'ancien enregistrement sur « / » est retiré.
    swReady = navigator.serviceWorker.getRegistrations()
      .then(list => Promise.all(list.filter(r => new URL(r.scope).pathname === '/').map(r => r.unregister())))
      .then(() => navigator.serviceWorker.register('/sw.js?v=5', { scope: '/mk-push/' }))
      .then(reg => reg.active ? reg : new Promise(resolve => {
        const worker = reg.installing || reg.waiting;
        if (!worker) { resolve(reg); return; }
        worker.addEventListener('statechange', () => { if (worker.state === 'activated') resolve(reg); });
      }))
      .catch(() => null);
  }

  /* ---------- installation ---------- */
  let deferred = null;
  addEventListener('beforeinstallprompt', e => { e.preventDefault(); deferred = e; schedule(); });
  addEventListener('appinstalled', () => { ls.set('mk_pwa_done', '1'); hideSheet(); toast(C.install?.done || 'Application installée ✅'); });

  const iosShare = '<svg viewBox="0 0 24 24" width="18" height="18" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M12 16V3M8 7l4-4 4 4M5 12v7a2 2 0 002 2h10a2 2 0 002-2v-7"/></svg>';
  const esc = s => String(s ?? '').replace(/[&<>"']/g, c => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]));
  let sheet = null, timer = null;

  function canShow() {
    const I = C.install; if (!I || !I.on || !isMobile() || isStandalone()) return false;
    if (ls.get('mk_pwa_done') === '1') return false;
    const until = Number(ls.get('mk_pwa_until') || 0); if (until > Date.now()) return false;
    return !!deferred || isIOS();
  }
  const busy = () => (typeof Swal !== 'undefined' && Swal.isVisible()) || document.querySelector('.ai-root.is-open') || document.body.classList.contains('mini-open') || /^(checkout|cart)/.test(document.body.dataset.page || '');

  function schedule() {
    if (sheet || timer || !canShow()) return;
    const wait = Math.max(3, Number(C.install.delay) || 25) * 1000;
    let interacted = false; ['scroll', 'touchstart', 'click'].forEach(ev => addEventListener(ev, () => { interacted = true; }, { once: true, passive: true }));
    const tick = () => { timer = null; if (!canShow()) return; if (!interacted || busy()) { timer = setTimeout(tick, 4000); return; } showSheet(); };
    timer = setTimeout(tick, wait);
  }

  function showSheet() {
    if (sheet) return; const I = C.install, ios = !deferred;
    sheet = document.createElement('aside'); sheet.className = 'pwa-sheet'; sheet.setAttribute('role', 'dialog'); sheet.setAttribute('aria-label', I.title);
    sheet.innerHTML = `
      <button type="button" class="pwa-x" data-pwa-later aria-label="${esc(I.later)}">×</button>
      <div class="pwa-row"><img class="pwa-ic" src="${esc(C.icon)}" alt="" width="56" height="56"><div><b>${esc(I.title)}</b><p>${esc(I.text)}</p></div></div>
      <ul class="pwa-perks"><li>⚡ ${esc(I.perks[0])}</li><li>🔔 ${esc(I.perks[1])}</li><li>📴 ${esc(I.perks[2])}</li></ul>
      ${ios ? `<p class="pwa-ios">${iosShare}<span>${esc(I.ios)}</span></p>` : ''}
      <div class="pwa-actions">${ios ? '' : `<button type="button" class="pwa-go" data-pwa-go>${esc(I.button)}</button>`}<button type="button" class="pwa-later" data-pwa-later>${esc(I.later)}</button></div>`;
    document.body.appendChild(sheet); requestAnimationFrame(() => sheet.classList.add('is-in'));
    const guard = setInterval(() => { if (!sheet) { clearInterval(guard); return; } sheet.style.visibility = (typeof Swal !== 'undefined' && Swal.isVisible()) ? 'hidden' : ''; }, 400);
    sheet.addEventListener('click', e => { if (e.target.closest('[data-pwa-later]')) dismiss(); else if (e.target.closest('[data-pwa-go]')) install(); });
    let y0 = null; sheet.addEventListener('touchstart', e => { y0 = e.touches[0].clientY; }, { passive: true });
    sheet.addEventListener('touchmove', e => { if (y0 === null) return; const dy = e.touches[0].clientY - y0; if (dy > 0) sheet.style.transform = `translateY(${dy}px)`; }, { passive: true });
    sheet.addEventListener('touchend', e => { if (y0 === null) return; const dy = e.changedTouches[0].clientY - y0; y0 = null; if (dy > 70) dismiss(); else sheet.style.transform = ''; });
  }
  function hideSheet() { if (!sheet) return; const s = sheet; sheet = null; s.classList.remove('is-in'); s.classList.add('is-out'); setTimeout(() => s.remove(), reduce ? 0 : 320); }
  function dismiss() { ls.set('mk_pwa_until', String(Date.now() + (Number(C.install.cooldown) || 7) * 864e5)); hideSheet(); }
  async function install() {
    if (!deferred) return; const e = deferred; deferred = null; hideSheet();
    e.prompt(); const r = await e.userChoice.catch(() => null);
    if (r && r.outcome === 'accepted') ls.set('mk_pwa_done', '1'); else ls.set('mk_pwa_until', String(Date.now() + (Number(C.install.cooldown) || 7) * 864e5));
  }
  window.MKPWA = { install: () => { if (deferred) return install(); if (isIOS() && !isStandalone()) { ls.set('mk_pwa_until', '0'); showSheet(); } }, canInstall: () => !!deferred || (isIOS() && !isStandalone()) };
  if (C.install?.on) { if (isIOS()) schedule(); }

  /* ---------- notifications push ---------- */
  const pushOk = () => C.push && 'serviceWorker' in navigator && 'PushManager' in window && 'Notification' in window;
  const b64 = s => { const p = '='.repeat((4 - s.length % 4) % 4), r = atob((s + p).replace(/-/g, '+').replace(/_/g, '/')); return Uint8Array.from([...r].map(c => c.charCodeAt(0))); };

  async function subscription(create) {
    const reg = await swReady; if (!reg) throw new Error('Service worker indisponible.');
    let sub = await reg.pushManager.getSubscription();
    if (!sub && create) {
      const { key } = await fetch(C.push.keyUrl, { headers: { Accept: 'application/json' } }).then(r => r.json());
      sub = await reg.pushManager.subscribe({ userVisibleOnly: true, applicationServerKey: b64(key) });
    }
    return sub;
  }
  async function send(url, sub) {
    const j = sub.toJSON();
    const r = await fetch(url, { method: 'POST', headers: { 'Content-Type': 'application/json', Accept: 'application/json', 'X-CSRF-TOKEN': csrf() }, body: JSON.stringify({ endpoint: j.endpoint, keys: j.keys, contentEncoding: (PushManager.supportedContentEncodings || [])[0] || 'aes128gcm' }) });
    if (!r.ok) throw new Error('Enregistrement impossible.');
  }
  async function enable(url) {
    if (Notification.permission === 'denied') throw new Error(C.push.denied);
    const perm = Notification.permission === 'granted' ? 'granted' : await Notification.requestPermission();
    if (perm !== 'granted') throw new Error(C.push.denied);
    await send(url, await subscription(true));
  }

  /* confirmation de commande : carte « suivre ma commande » */
  const orderCard = $('[data-push-order]');
  if (orderCard && pushOk()) {
    const url = orderCard.dataset.url, btn = $('button', orderCard), state = $('[data-state]', orderCard);
    const done = () => { orderCard.classList.add('is-on'); btn.disabled = true; btn.textContent = C.push.on; state && (state.hidden = true); };
    orderCard.hidden = false;
    (async () => { try { if (Notification.permission === 'granted' && await subscription(false)) { await enable(url); done(); } } catch (e) {} })();
    btn.addEventListener('click', async () => {
      btn.disabled = true; btn.classList.add('is-busy');
      try { await enable(url); done(); toast(C.push.ok); window.MKUI?.confetti?.({ count: 60, duration: 1400 }); }
      catch (e) { btn.disabled = false; toast(e.message || C.push.denied, 'error'); }
      btn.classList.remove('is-busy');
    });
  } else if (orderCard && isIOS() && !isStandalone() && C.push) {
    orderCard.hidden = false; $('button', orderCard).hidden = true; const s = $('[data-state]', orderCard); if (s) { s.hidden = false; s.textContent = C.push.ios; }
  }

  /* administration : cloche des alertes de commande */
  const adm = $('[data-push-admin]');
  if (adm && pushOk()) {
    const label = $('[data-push-label]', adm), test = $('[data-push-test]');
    adm.hidden = false;
    const paint = on => { adm.classList.toggle('is-on', on); label.textContent = on ? C.push.adminOn : C.push.adminOff; if (test) test.hidden = !on; };
    (async () => { try { paint(Notification.permission === 'granted' && !!(await subscription(false))); } catch (e) { paint(false); } })();
    adm.addEventListener('click', async () => {
      try {
        const sub = await subscription(false);
        if (sub && adm.classList.contains('is-on')) { await fetch(C.push.unsubscribeUrl, { method: 'POST', headers: { 'Content-Type': 'application/json', 'X-CSRF-TOKEN': csrf(), Accept: 'application/json' }, body: JSON.stringify({ endpoint: sub.endpoint }) }); await sub.unsubscribe(); paint(false); toast(C.push.adminOffDone, 'info'); return; }
        await enable(C.push.subscribeUrl); paint(true); toast(C.push.ok);
      } catch (e) { toast(e.message || C.push.denied, 'error'); }
    });
    test?.addEventListener('click', async () => { await fetch(C.push.testUrl, { method: 'POST', headers: { 'X-CSRF-TOKEN': csrf(), Accept: 'application/json' } }); toast(C.push.testSent, 'info'); });
  } else if (adm && isIOS() && !isStandalone()) { adm.hidden = false; $('[data-push-label]', adm).textContent = C.push?.ios || ''; adm.disabled = true; }
})();
