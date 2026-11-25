/*
 * Service worker for INSTALL ONLY (spec section 3: "manifest + service worker for install only").
 * It lets Android and iPhone add the app to the home screen. It caches nothing and does not
 * intercept requests: offline mode is out of scope for version 1, and every page must always
 * come fresh from the server (stock numbers, approvals).
 */
self.addEventListener('install', () => self.skipWaiting());
self.addEventListener('activate', (event) => event.waitUntil(self.clients.claim()));
