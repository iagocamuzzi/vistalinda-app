// Service worker do app Vista Linda.
// Guarda os ícones e uma página "sem internet"; os dados do pedido sempre vêm da internet.
const VERSAO = 'vl-app-v1';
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
