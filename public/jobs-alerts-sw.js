self.addEventListener('install', (event) => {
    self.skipWaiting();
});

self.addEventListener('activate', (event) => {
    event.waitUntil(self.clients.claim());
});

self.addEventListener('push', (event) => {
    const payload = (() => {
        try {
            return event.data ? event.data.json() : {};
        } catch (error) {
            return {
                title: 'VertexExam Jobs Update',
                body: event.data ? event.data.text() : 'A new jobs update is available.',
            };
        }
    })();

    const title = payload.title || 'VertexExam Jobs Update';
    const options = {
        body: payload.body || 'A new recruitment update is available.',
        icon: payload.icon || '/favicon.ico',
        badge: payload.badge || '/favicon.ico',
        image: payload.image || undefined,
        data: {
            url: payload.url || '/jobs',
            campaignId: payload.campaign_id || null,
            eventType: payload.event_type || null,
        },
        renotify: false,
        requireInteraction: false,
        tag: payload.campaign_id || payload.url || 'vertex-jobs-alert',
    };

    event.waitUntil(self.registration.showNotification(title, options));
});

self.addEventListener('notificationclick', (event) => {
    event.notification.close();

    const targetUrl = event.notification.data?.url || '/jobs';

    event.waitUntil(
        self.clients.matchAll({ type: 'window', includeUncontrolled: true }).then((clients) => {
            for (const client of clients) {
                if ('focus' in client) {
                    client.postMessage({
                        type: 'vertex-jobs-alert-click',
                        url: targetUrl,
                    });

                    if (client.url === targetUrl || client.url === new URL(targetUrl, self.location.origin).href) {
                        return client.focus();
                    }
                }
            }

            if (self.clients.openWindow) {
                return self.clients.openWindow(targetUrl);
            }

            return undefined;
        })
    );
});
