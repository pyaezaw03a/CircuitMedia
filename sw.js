/* Circuit Media service worker — minimal, installable */
const CACHE_VERSION = "cm-pwa-v6";
const PRECACHE = [
  "./icon-192.png?v=20261126y",
  "./icon-512.png?v=20261126y",
  "./apple-touch-icon.png?v=20261126y",
  "./assets/img/circuit-media-mark.png?v=20261126y",
];

self.addEventListener("install", (event) => {
  event.waitUntil(
    caches
      .open(CACHE_VERSION)
      .then((cache) => Promise.allSettled(PRECACHE.map((u) => cache.add(u).catch(() => undefined))))
      .then(() => self.skipWaiting())
  );
});

self.addEventListener("activate", (event) => {
  event.waitUntil(
    caches
      .keys()
      .then((keys) => Promise.all(keys.filter((k) => k !== CACHE_VERSION).map((k) => caches.delete(k))))
      .then(() => self.clients.claim())
  );
});

self.addEventListener("fetch", (event) => {
  const request = event.request;
  if (request.method !== "GET") return;

  const url = new URL(request.url);
  if (url.origin !== self.location.origin) return;

  // Do not intercept API/media or documents — avoids caching antibot HTML shells.
  if (
    url.pathname.includes("/api/") ||
    url.pathname.includes("/media/") ||
    request.mode === "navigate" ||
    (request.headers.get("accept") || "").includes("text/html")
  ) {
    return;
  }

  // Cache-first for static icons/assets only
  if (
    url.pathname.includes("/assets/") ||
    url.pathname.endsWith(".png") ||
    url.pathname.endsWith(".jpg") ||
    url.pathname.endsWith(".webp") ||
    url.pathname.endsWith(".woff2")
  ) {
    event.respondWith(
      caches.match(request).then((cached) => {
        const network = fetch(request)
          .then((response) => {
            if (response && response.ok && response.type === "basic") {
              const copy = response.clone();
              caches.open(CACHE_VERSION).then((cache) => cache.put(request, copy));
            }
            return response;
          })
          .catch(() => cached);
        return cached || network;
      })
    );
  }
});
