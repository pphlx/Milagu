// Service Worker bridge for try.milagu.org.
// Forwards requests from the sandbox iframe to the parent tab's in-memory php-wasm instance
// so root-relative Milagu URLs (/blog, /shop, /courses, /billing, /watch, /admin) work natively.
const SANDBOX_PREFIX = '/__sandbox__';
const SHELL_PATHS = new Set(['/', '/index.html', '/try.css', '/try.js', '/sw.js', '/milagu-demo.zip', '/favicon.ico']);
const sandboxClients = new Set();

self.addEventListener('install', () => self.skipWaiting());
self.addEventListener('activate', (event) => event.waitUntil(self.clients.claim()));

function isShellAsset(pathname) {
  return SHELL_PATHS.has(pathname) || pathname.startsWith('/vendor/');
}

async function pickParentClient() {
  const all = await self.clients.matchAll({ type: 'window', includeUncontrolled: true });
  for (const c of all) {
    if (!sandboxClients.has(c.id)) {
      return c;
    }
  }
  return null;
}

async function forwardToPhp(request, virtualPath, resultingClientId) {
  const parent = await pickParentClient();
  if (!parent) {
    return new Response('Sandbox parent tab disconnected. Please reload the page.', {
      status: 503,
      headers: { 'Content-Type': 'text/plain; charset=UTF-8' },
    });
  }

  const headers = {};
  for (const [k, v] of request.headers.entries()) {
    if (k.toLowerCase() === 'host') continue;
    headers[k] = v;
  }

  let body = null;
  if (request.method !== 'GET' && request.method !== 'HEAD') {
    body = await request.arrayBuffer();
  }

  const response = await new Promise((resolve, reject) => {
    const channel = new MessageChannel();
    const timer = setTimeout(() => reject(new Error('PHP sandbox request timed out.')), 25000);
    channel.port1.onmessage = (evt) => {
      clearTimeout(timer);
      if (evt.data && evt.data.error) {
        reject(new Error(evt.data.error));
      } else {
        resolve(evt.data);
      }
    };
    parent.postMessage(
      {
        type: 'MILAGU_SANDBOX_REQUEST',
        request: { method: request.method, url: virtualPath, headers, body },
      },
      body ? [channel.port2, body] : [channel.port2]
    );
  });

  if (resultingClientId) {
    sandboxClients.add(resultingClientId);
  }

  const resHeaders = new Headers();
  for (const [k, v] of response.headers || []) {
    try {
      resHeaders.append(k, v);
    } catch {
      // Ignore forbidden header names.
    }
  }
  const status = response.status || 200;
  const noBody = status === 204 || status === 304 || request.method === 'HEAD';
  return new Response(noBody ? null : response.body, { status, headers: resHeaders });
}

self.addEventListener('fetch', (event) => {
  const url = new URL(event.request.url);
  if (url.origin !== self.location.origin) {
    return;
  }

  // Initial iframe entry point: registers the iframe client as a sandbox window.
  if (url.pathname === SANDBOX_PREFIX || url.pathname.startsWith(SANDBOX_PREFIX + '/')) {
    const stripped = url.pathname.slice(SANDBOX_PREFIX.length) || '/';
    event.respondWith(forwardToPhp(event.request, stripped + url.search, event.resultingClientId));
    return;
  }

  // Leave parent shell files untouched.
  if (!sandboxClients.has(event.clientId) && isShellAsset(url.pathname)) {
    return;
  }

  // Route iframe navigations (resultingClientId) and subresource fetches (clientId) to php-wasm.
  if (sandboxClients.has(event.clientId)) {
    if (event.request.mode === 'navigate' && event.resultingClientId) {
      sandboxClients.add(event.resultingClientId);
    }
    event.respondWith(forwardToPhp(event.request, url.pathname + url.search, event.resultingClientId));
  }
});
