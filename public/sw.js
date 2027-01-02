'use strict';

// The service worker does one thing: when the phone has no connection it shows offline.html instead of the browser's
// error page. Pages and data are never kept: a power reading from yesterday must not look like one from now, and the
// next person on this phone must not see it either. Change OFFLINE when offline.html or its stylesheet changes.
const OFFLINE = 'offline-2';
const FILES = ['/offline.html', '/assets/css/offline.css'];

self.addEventListener('install', (event) => {
  event.waitUntil(caches.open(OFFLINE).then((cache) => cache.addAll(FILES.map((file) => new Request(file, { cache: 'reload' })))));
  self.skipWaiting();
});

self.addEventListener('activate', (event) => {
  event.waitUntil((async () => {
    for (const name of await caches.keys()) if (name !== OFFLINE) await caches.delete(name); // eslint-disable-line no-await-in-loop
    await self.registration.navigationPreload?.enable(); // the page is asked for while this script still wakes up
    await self.clients.claim();
  })());
});

self.addEventListener('fetch', (event) => {
  const { request } = event;
  if (request.mode === 'navigate') {
    event.respondWith((async () => {
      try {
        return await event.preloadResponse ?? await fetch(request);
      } catch {
        return await caches.match('/offline.html') ?? Response.error();
      }
    })());
  } else if (new URL(request.url).pathname === FILES[1]) {
    event.respondWith(caches.match(FILES[1]).then((kept) => kept ?? fetch(request)));
  }
});
