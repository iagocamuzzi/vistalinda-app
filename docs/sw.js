// Service worker do app Vista Linda.
// Guarda os ícones e uma página "sem internet"; os dados do pedido sempre vêm da internet.
// Também recebe e mostra as notificações do pedido.
const VERSAO = 'vl-app-v3';   // mude a versão quando trocar os ícones
const ARQUIVOS = ['offline.html', 'icones/icone-192.png', 'icones/icone-512.png'];

self.addEventListener('install', (e) => {
  e.waitUntil(caches.open(VERSAO).then((c) => c.addAll(ARQUIVOS)).then(() => self.skipWaiting()));
});

self.addEventListener('activate', (e) => {
  e.waitUntil(
    caches.keys()
      .then((chaves) => Promise.all(chaves.filter((k) => k !== VERSAO).map((k) => caches.delete(k))))
      .then(() => self.clients.claim())
  );
});

self.addEventListener('fetch', (e) => {
  const req = e.request;
  if (req.method !== 'GET') return;                       // consultas (POST) vão direto para a internet
  if (req.mode === 'navigate') {                          // páginas: internet; sem internet, aviso
    e.respondWith(fetch(req).catch(() => caches.match('offline.html')));
    return;
  }
  if (req.url.includes('/icones/')) {                     // ícones: do celular, se já guardados
    e.respondWith(caches.match(req).then((r) => r || fetch(req)));
  }
});

// ---------- notificações
self.addEventListener('push', (e) => {
  let d = {};
  try { d = e.data ? e.data.json() : {}; } catch (_) { d = { body: e.data ? e.data.text() : '' }; }
  e.waitUntil(self.registration.showNotification(d.title || 'Vista Linda', {
    body: d.body || '',
    icon: 'icones/icone-192.png',
    badge: 'icones/icone-192.png',
    tag: d.tag,
    renotify: !!d.tag,
    data: { url: d.url || './' },
  }));
});

self.addEventListener('notificationclick', (e) => {
  e.notification.close();
  const url = new URL((e.notification.data && e.notification.data.url) || './', self.registration.scope).href;
  e.waitUntil(
    self.clients.matchAll({ type: 'window', includeUncontrolled: true }).then((janelas) => {
      for (const j of janelas) {
        if ('focus' in j) return j.navigate(url).then((w) => (w || j).focus());
      }
      return self.clients.openWindow(url);
    })
  );
});
