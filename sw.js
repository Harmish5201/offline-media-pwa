const CACHE_NAME = 'media-pwa-cache-v1';
const ASSETS_TO_CACHE = [
  '/',
  '/index-de.php',
  '/de/app/index-app-de.php',
  '/php/wiedergabeverlauf.php',
  '/de/app/php/wiedergabeverlauf.php',
  '/assets/img/favicon.png',
  '/assets/img/audio-placeholder.png',
  '/assets/img/pwa-logo-512.png',
  'https://cdn.jsdelivr.net/npm/idb@8/+esm'
];

self.addEventListener('install', (event) => {
  event.waitUntil(
    caches.open(CACHE_NAME).then((cache) => {
      return Promise.allSettled(
        ASSETS_TO_CACHE.map(asset => {
          return cache.add(asset).catch(err => {
            console.warn(`Failed to cache asset: ${asset}`, err);
          });
        })
      );
    })
  );
  self.skipWaiting();
});

self.addEventListener('activate', (event) => {
  event.waitUntil(
    caches.keys().then((cacheNames) => {
      return Promise.all(
        cacheNames.map((cache) => {
          if (cache !== CACHE_NAME) {
            return caches.delete(cache);
          }
        })
      );
    })
  );
  self.clients.claim();
});

self.addEventListener('fetch', (event) => {
  if (event.request.method !== 'GET') {
    return;
  }

  if (
    !event.request.url.startsWith('http') || 
    event.request.url.includes('.mp3') ||
    event.request.url.includes('playback-progress')
  ) {
    return;
  }

  event.respondWith(
    fetch(event.request)
      .then((networkResponse) => {
        if (networkResponse && networkResponse.status === 200) {
          const responseClone = networkResponse.clone();
          caches.open(CACHE_NAME).then((cache) => {
            cache.put(event.request, responseClone);
          });
        }
        return networkResponse;
      })
      .catch(() => {
        return caches.match(event.request).then((cachedResponse) => {
          if (cachedResponse) {
            return cachedResponse;
          }
          if (event.request.mode === 'navigate') {
            return caches.match('/de/app/php/wiedergabeverlauf.php')
              .then(res => res || caches.match('/php/wiedergabeverlauf.php'))
              .then(res => res || caches.match('/de/app/index-app-de.php'))
              .then(res => res || caches.match('/index-de.php'));
          }
          return new Response('Internet-Verbindung fehlgeschlagen und Inhalt nicht offline verfügbar.', {
            status: 503,
            statusText: 'Offline',
            headers: new Headers({ 'Content-Type': 'text/plain; charset=utf-8' })
          });
        });
      })
  );
});