/* Suivi anonyme des actions du visiteur (panier, clics WhatsApp / appel, début de commande, événement).
   Les pages vues et les recherches sont comptées côté serveur. Désactivable dans Paramètres > Statistiques visiteurs. */
(() => {
  const url = window.MK_SHOP?.endpoints?.event;
  if (!url || navigator.doNotTrack === '1') return;

  const send = (type, subject, value) => {
    const body = new FormData();
    body.append('_token', window.MK_SHOP.token);
    body.append('type', type);
    if (subject) body.append('subject', String(subject).slice(0, 160));
    if (value != null) body.append('value', Math.round(value));
    try { if (!navigator.sendBeacon(url, body)) throw 0; } catch (e) { fetch(url, { method: 'POST', body, keepalive: true, credentials: 'same-origin' }).catch(() => {}); }
  };
  window.MKTrack = send;

  document.addEventListener('click', e => {
    const add = e.target.closest('[data-add]');
    if (add) return send('add_to_cart', add.dataset.add);
    const wish = e.target.closest('[data-wish]');
    if (wish && !wish.classList.contains('on')) return send('wishlist', wish.dataset.wish);
    const a = e.target.closest('a[href]');
    if (!a) return;
    const href = a.getAttribute('href') || '';
    if (/wa\.me|whatsapp\.com/i.test(href)) send('whatsapp', location.pathname);
    else if (href.startsWith('tel:')) send('call', location.pathname);
    else if (a.closest('.evbar, .ev-cat, .ev-drawer')) send('event_click', a.textContent.trim().replace(/\s+/g, ' ').slice(0, 60));
  }, { capture: true });

  let started = false;
  document.addEventListener('focusin', e => {
    if (!started && e.target.closest?.('#checkoutForm')) { started = true; send('begin_checkout', location.pathname); }
  });
})();
