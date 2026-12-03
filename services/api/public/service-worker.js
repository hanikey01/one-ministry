self.addEventListener('push', (event) => {
    let data = {};
    try { data = event.data ? event.data.json() : {}; } catch (_) { data = {}; }
    const title = data.title || 'Ministry update';
    event.waitUntil(self.registration.showNotification(title, {
        body: data.body || 'Open the ministry website for an update.',
        icon: '/favicon.ico', badge: '/favicon.ico', tag: data.tag || 'ministry-update',
        data: { url: data.url || '/member' }, renotify: false,
    }).then(() => data.test_id
        ? clients.matchAll({ type: 'window', includeUncontrolled: true }).then((windows) => {
            windows.forEach((client) => client.postMessage({ type: 'web-push-test-received', test_id: data.test_id }));
        })
        : undefined));
});

self.addEventListener('notificationclick', (event) => {
    event.notification.close();
    const target = new URL(event.notification.data?.url || '/member', self.location.origin).href;
    event.waitUntil(clients.matchAll({ type: 'window', includeUncontrolled: true }).then((windows) => {
        const existing = windows.find((client) => client.url === target);
        return existing ? existing.focus() : clients.openWindow(target);
    }));
});
