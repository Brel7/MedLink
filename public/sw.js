// Rend l'application installable sur un téléphone, sans jamais conserver de donnée médicale sur l'appareil :
// seule la page hors ligne est mise en cache, et aucune réponse de l'application n'est interceptée en lecture.
const CACHE = 'medlink-coque-v1';
const HORS_LIGNE = '/hors-ligne.html';

self.addEventListener('install', (evenement) => {
    evenement.waitUntil(
        caches
            .open(CACHE)
            .then((cache) => cache.add(HORS_LIGNE))
            .then(() => self.skipWaiting()),
    );
});

self.addEventListener('activate', (evenement) => {
    evenement.waitUntil(
        caches
            .keys()
            .then((noms) =>
                Promise.all(
                    noms
                        .filter((nom) => nom !== CACHE)
                        .map((nom) => caches.delete(nom)),
                ),
            )
            .then(() => self.clients.claim()),
    );
});

self.addEventListener('fetch', (evenement) => {
    // Seules les navigations sont concernées : tout le reste part sur le réseau sans passer par le cache.
    if (evenement.request.mode !== 'navigate') {
        return;
    }

    evenement.respondWith(
        fetch(evenement.request).catch(async () => {
            const page = await caches.match(HORS_LIGNE);

            return (
                page ??
                new Response('', { status: 504, statusText: 'Hors ligne' })
            );
        }),
    );
});
