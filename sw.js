/* Service Worker · Servicios Comunales de Pilón */
'use strict';

const VERSION = 'comunales-pilon-v1.2.0';
const STATIC_CACHE = VERSION + '-static';
const TILE_CACHE = VERSION + '-tiles';
const MAX_TILES = 120;
const SCOPE = new URL('./', self.location).href;

const PRECACHE = [
    './',
    './index.php',
    './offline.html',
    './manifest.webmanifest',
    './assets/css/app.css',
    './assets/js/app.js',
    './assets/js/map-picker.js',
    './assets/js/hoja-ruta.js',
    './assets/vendor/leaflet/leaflet.css',
    './assets/vendor/leaflet/leaflet.js',
    './assets/vendor/leaflet/images/marker-icon.png',
    './assets/vendor/leaflet/images/marker-icon-2x.png',
    './assets/vendor/leaflet/images/marker-shadow.png',
    './assets/vendor/leaflet/images/layers.png',
    './assets/vendor/leaflet/images/layers-2x.png',
    './assets/icons/favicon.svg',
    './assets/icons/icon-192.png',
    './assets/icons/icon-512.png',
    './assets/icons/icon-maskable-512.png'
].map((path) => new URL(path, SCOPE).href);

self.addEventListener('install', (event) => {
    event.waitUntil((async () => {
        const cache = await caches.open(STATIC_CACHE);
        await Promise.all(PRECACHE.map(async (url) => {
            try {
                const response = await fetch(url, { cache: 'reload' });
                if (response.ok) await cache.put(url, response);
            } catch (error) {
                // Un asset opcional no debe impedir la instalación del SW.
            }
        }));
        await self.skipWaiting();
    })());
});

self.addEventListener('activate', (event) => {
    event.waitUntil((async () => {
        const keys = await caches.keys();
        await Promise.all(keys.map((key) => {
            if (key !== STATIC_CACHE && key !== TILE_CACHE) return caches.delete(key);
            return Promise.resolve();
        }));
        await self.clients.claim();
    })());
});

async function trimTileCache() {
    const cache = await caches.open(TILE_CACHE);
    const keys = await cache.keys();
    if (keys.length <= MAX_TILES) return;
    await Promise.all(keys.slice(0, keys.length - MAX_TILES).map((request) => cache.delete(request)));
}

async function networkFirstNavigation(request) {
    try {
        const response = await fetch(request);
        return response;
    } catch (error) {
        const cached = await caches.match(request);
        if (cached) return cached;
        return (await caches.match(new URL('./offline.html', SCOPE).href)) ||
            new Response('Sin conexión. Abra la aplicación cuando recupere la señal.', {
                status: 503,
                headers: { 'Content-Type': 'text/plain; charset=utf-8' }
            });
    }
}

async function cacheFirstAsset(request) {
    const cached = await caches.match(request);
    if (cached) return cached;

    const response = await fetch(request);
    if (response.ok) {
        const cache = await caches.open(STATIC_CACHE);
        cache.put(request, response.clone());
    }
    return response;
}

async function staleWhileRevalidateTile(request) {
    const cache = await caches.open(TILE_CACHE);
    const cached = await cache.match(request);

    const network = fetch(request).then((response) => {
        // Los tiles de OSM se piden en modo no-cors y llegan como respuestas
        // opacas, por lo que response.ok es false. También son cacheables.
        if (response.ok || response.type === 'opaque') {
            cache.put(request, response.clone()).then(trimTileCache);
        }
        return response;
    }).catch(() => null);

    if (cached) return cached;
    const response = await network;
    if (response) return response;
    return new Response('', { status: 503, statusText: 'Tile no disponible offline' });
}

self.addEventListener('fetch', (event) => {
    const request = event.request;
    if (request.method !== 'GET') return;

    const url = new URL(request.url);

    if (request.mode === 'navigate') {
        event.respondWith(networkFirstNavigation(request));
        return;
    }

    if (url.origin === self.location.origin) {
        if (url.pathname.includes('/assets/')) {
            event.respondWith(cacheFirstAsset(request));
        }
        return;
    }

    if (url.hostname === 'tile.openstreetmap.org' || url.hostname.endsWith('.tile.openstreetmap.org')) {
        event.respondWith(staleWhileRevalidateTile(request));
    }
});
