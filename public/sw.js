/* Service worker : accès rapide, page hors connexion et notifications push (commandes). */
const VERSION = 'mk-v5';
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

/* Pas de gestionnaire « fetch » : avec lui, la connexion (admin et compte) revenait sur une page vide dans Chrome.
   Le navigateur traite donc toutes les requêtes lui-même ; ce service worker ne sert plus qu'aux notifications. */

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
