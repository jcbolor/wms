// Shows WarePro's push notifications and opens the right page when one is tapped.
// Loaded into the service worker built by vite-plugin-pwa (see workbox.importScripts in vite.config.js).
self.addEventListener('push', (event) => {
    const message = event.data ? event.data.json() : {};
    const { title = 'WarePro', ...options } = message;

    event.waitUntil(self.registration.showNotification(title, options));
});

self.addEventListener('notificationclick', (event) => {
    event.notification.close();
    const url = event.notification.data?.url ?? '/';

    event.waitUntil((async () => {
        const windows = await self.clients.matchAll({ type: 'window', includeUncontrolled: true });
        const open = windows.find((client) => new URL(client.url).origin === self.location.origin);
        if (open) {
            await open.focus();
            return open.navigate(url);
        }
        return self.clients.openWindow(url);
    })());
});
