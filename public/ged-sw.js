/*
 * Service worker de l'application GED (PWA).
 *
 * Rôle : rendre la GED installable et afficher une page claire quand le serveur est injoignable.
 * Sécurité : AUCUNE page de la GED ni aucun document n'est mis en cache sur l'appareil.
 * Seuls les fichiers techniques publics (styles, scripts, polices, icônes) le sont, pour accélérer l'affichage.
 *
 * Placé à la racine du site (public/ged-sw.js) pour pouvoir gérer toutes les adresses (/ged/, /login...).
 */
const VERSION = 'ged-app-v1';
const STATIC_CACHE = VERSION + '-static';
const OFFLINE_URL = '/ged-app/offline.html';
const PRECACHE = [OFFLINE_URL, '/ged-app/icon-192.png', '/ged-app/icon-512.png'];
// Fichiers techniques publics pouvant être mis en cache (jamais les pages ni les documents)
const STATIC_PATHS = ['/build/', '/assets/', '/bundles/', '/ged-app/', '/images/'];

self.addEventListener('install', (event) => {
    event.waitUntil(caches.open(STATIC_CACHE).then((cache) => cache.addAll(PRECACHE)).then(() => self.skipWaiting()));
});

self.addEventListener('activate', (event) => {
    event.waitUntil(
        caches.keys()
            .then((keys) => Promise.all(keys.filter((key) => key.startsWith('ged-app-') && !key.startsWith(VERSION)).map((key) => caches.delete(key))))
            .then(() => self.clients.claim())
    );
});

self.addEventListener('fetch', (event) => {
    const request = event.request;
    if (request.method !== 'GET') {
        return; // formulaires, validations, envois de fichiers : toujours directement au serveur
    }
    const url = new URL(request.url);
    if (url.origin !== self.location.origin) {
        return;
    }

    // Pages : toujours depuis le serveur ; page « hors connexion » s'il est injoignable
    if (request.mode === 'navigate') {
        event.respondWith(fetch(request).catch(() => caches.match(OFFLINE_URL)));
        return;
    }

    // Fichiers techniques publics : réponse rapide depuis le cache, mise à jour en arrière-plan
    if (STATIC_PATHS.some((prefix) => url.pathname.startsWith(prefix))) {
        event.respondWith(
            caches.open(STATIC_CACHE).then((cache) => cache.match(request).then((cached) => {
                const network = fetch(request).then((response) => {
                    if (response.ok && response.type === 'basic') {
                        cache.put(request, response.clone());
                    }
                    return response;
                }).catch(() => cached);
                return cached || network;
            }))
        );
    }
    // Tout le reste (documents, aperçus, téléchargements, données) : réseau uniquement, rien n'est stocké
});
