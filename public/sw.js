/* Service worker : accès rapide, page hors connexion et notifications push (commandes). */
const VERSION = 'mk-v3';
const SHELL = 'mk-shell-' + VERSION;
const ASSETS = 'mk-assets-' + VERSION;

self.addEventListener('install', event => {
  event.waitUntil(caches.open(SHELL).then(c => c.add(new Request('/offline', { cache: 'reload' }))).catch(() => {}).then(() => self.skipWaiting()));
});

self.addEventListener('activate', event => {
  event.waitUntil(
    caches.keys().then(keys => Promise.all(keys.filter(k => ![SHELL, ASSETS].includes(k)).map(k => caches.delete(k))))
      // no navigation preload: its early request can miss the cookie set by a login redirect and show a stale page
      .then(() => self.registration.navigationPreload?.disable().catch(() => {}))
      .then(() => self.clients.claim())
  );
});

const NEVER = /^\/(admin|checkout|commande|push|assistant|wheel|popups|promo|login|logout|account|compte)/;

self.addEventListener('fetch', event => {
  const req = event.request, url = new URL(req.url);
  if (url.origin !== location.origin) return;

  // formulaires, connexion, compte, admin : la requête part telle quelle sur le réseau, sans cache ni bricolage
  if (req.method !== 'GET' || NEVER.test(url.pathname)) {
    if (req.mode === 'navigate') event.respondWith(fetch(req));
    return;
  }

  if (req.mode === 'navigate') {
    event.respondWith((async () => {
      try { return await fetch(req); }
      catch (e) { return (await caches.match('/offline')) || new Response('Hors connexion', { status: 503, headers: { 'Content-Type': 'text/plain; charset=utf-8' } }); }
    })());
    return;
  }

  if (/^\/(css|js|img|storage|pwa)\//.test(url.pathname)) {
    event.respondWith(caches.open(ASSETS).then(async cache => {
      const hit = await cache.match(req);
      const net = fetch(req).then(res => { if (res.ok) cache.put(req, res.clone()); return res; }).catch(() => hit);
      return hit || net;
    }));
  }
});

self.addEventListener('push', event => {
  let d = {};
  try { d = event.data ? event.data.json() : {}; } catch (e) { d = { title: event.data ? event.data.text() : '' }; }
  const title = d.title || 'Notification';
  event.waitUntil(self.registration.showNotification(title, {
    body: d.body || '', icon: d.icon, badge: d.icon, tag: d.tag || undefined, renotify: !!d.tag,
    vibrate: [120, 60, 120], data: { url: d.url || '/' },
  }));
});

self.addEventListener('notificationclick', event => {
  event.notification.close();
  const target = new URL((event.notification.data && event.notification.data.url) || '/', location.origin).href;
  event.waitUntil(self.clients.matchAll({ type: 'window', includeUncontrolled: true }).then(list => {
    for (const c of list) { if (c.url === target && 'focus' in c) return c.focus(); }
    for (const c of list) { if ('navigate' in c && 'focus' in c) return c.navigate(target).then(w => w && w.focus()); }
    return self.clients.openWindow(target);
  }));
});
