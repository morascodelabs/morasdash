/**
 * MorasDash app service worker. Caches only the app's own files (styles, script, icon) so the app
 * opens offline. Site data, API answers and the app page itself are never cached.
 * self.MORASDASH (version, shell, offline text) is set by the plugin when it serves this file.
 */
/* global self, caches, Response, URL */
const CACHE = 'morasdash-app-' + self.MORASDASH.version;

self.addEventListener('install', (event) => {
	event.waitUntil(caches.open(CACHE).then((c) => c.addAll(self.MORASDASH.shell)).then(() => self.skipWaiting()));
});

self.addEventListener('activate', (event) => {
	event.waitUntil(
		caches.keys()
			.then((keys) => Promise.all(keys.filter((k) => k.startsWith('morasdash-app-') && k !== CACHE).map((k) => caches.delete(k))))
			.then(() => self.clients.claim())
	);
});

function offlinePage() {
	const text = String(self.MORASDASH.offline).replace(/[&<>"]/g, (c) => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;' }[c]));
	return new Response(
		'<!DOCTYPE html><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1">' +
		'<body style="margin:0;display:grid;place-items:center;min-height:100vh;background:#07090b;color:#f4f6f8;font:16px system-ui,sans-serif;text-align:center;padding:24px">' +
		'<p>' + text + '</p></body>',
		{ headers: { 'Content-Type': 'text/html; charset=utf-8' } }
	);
}

self.addEventListener('fetch', (event) => {
	const req = event.request;
	if (req.method !== 'GET') {
		return;
	}
	const url = new URL(req.url);
	// The app page: always from the network (it carries a fresh sign-in token); a plain message offline.
	if (req.mode === 'navigate' && url.searchParams.get('morasdash-app') === '1') {
		event.respondWith(fetch(req).catch(offlinePage));
		return;
	}
	// The app's own files: from the cache, so the app opens fast and offline.
	if (self.MORASDASH.shell.includes(req.url)) {
		event.respondWith(caches.match(req).then((hit) => hit || fetch(req)));
	}
	// Everything else on the site is left alone.
});
