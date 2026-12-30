/* Only public static assets are cached. Never cache authenticated HTML, redirects or financial data. */
'use strict';
const CACHE = 'home-mess-static-v6';
const ROOT = new URL('./', self.location.href);
const FILES = [
 'offline.html','assets/css/app.css','assets/js/bazar.js',
 'assets/js/meal.js','assets/js/pwa.js','assets/js/navigation.js',
 'assets/icons/icon-192.png','assets/icons/icon-512.png',
 'assets/icons/icon-maskable-512.png','assets/icons/apple-touch-icon.png'
];
const STATIC = new Set(FILES.map(path => new URL(path, ROOT).pathname));
const OFFLINE = new URL('offline.html', ROOT).href;

self.addEventListener('install', event => {
 event.waitUntil(caches.open(CACHE).then(cache =>
   cache.addAll(FILES.map(path => new URL(path, ROOT).href))
 ).then(() => self.skipWaiting()));
});

self.addEventListener('activate', event => {
 event.waitUntil(caches.keys().then(keys => Promise.all(
  keys.filter(key => key.startsWith('home-mess-static-') && key !== CACHE)
   .map(key => caches.delete(key))
 )).then(() => self.clients.claim()));
});

self.addEventListener('fetch', event => {
 const req = event.request;
 if (req.method !== 'GET') return;
 const url = new URL(req.url);
 if (url.origin !== ROOT.origin) return;

 if (req.mode === 'navigate') {
   event.respondWith(fetch(req).catch(() =>
     caches.match(OFFLINE).then(cached => cached || new Response('Offline. Reconnect to use Home Mess.', {
       status:503,headers:{'Content-Type':'text/plain; charset=utf-8'}
     }))
   ));
   return;
 }

 if (STATIC.has(url.pathname)) {
   event.respondWith(fetch(req).then(response => {
     if (response.ok && response.type === 'basic') {
       const copy = response.clone();
       event.waitUntil(caches.open(CACHE).then(cache => cache.put(req, copy)));
     }
     return response;
   }).catch(() => caches.match(req).then(cached => cached || caches.match(url.pathname))));
 }
});
