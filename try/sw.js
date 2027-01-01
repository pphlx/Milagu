// Service Worker bridge v2 for try.milagu.org.
// Always routes every non-shell path (/theme-assets/*, /admin-assets/*, /blog, /shop, /courses,
// /billing, /watch, /admin, /docs, /__sandbox__/*) straight to the parent tab's php-wasm instance
// — never drops CSS/JS requests on fragile client-ID tracking or throws ERR_FAILED.
const SANDBOX_PREFIX = '/__sandbox__';
const SHELL_FILES = new Set(['/index.html', '/try.css', '/try.js', '/sw.js', '/milagu-demo.zip', '/favicon.ico', '/favicon.svg']);

self.addEventListener('install', () => self.skipWaiting());
self.addEventListener('activate', (event) => event.waitUntil(self.clients.claim()));

function isShellFile(pathname) {
  return SHELL_FILES.has(pathname) || pathname.startsWith('/vendor/');
}

function errorResponse(message, status = 502) {
  const esc = String(message || 'Sandbox error').replace(/[&<>"']/g, (c) => ({
    '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;',
  }[c]));
  return new Response(
    `<!doctype html><html lang="en"><head><meta charset="utf-8"><title>Milagu Sandbox</title></head>`
    + `<body style="margin:0;padding:40px;font-family:system-ui,sans-serif;background:#f8fafc;color:#0f172a">`
    + `<div style="max-width:520px;margin:0 auto;background:#fff;border:1px solid #e2e8f0;border-radius:14px;padding:24px">`
    + `<h1 style="margin:0 0 8px;font-size:20px">Sandbox Request Failed</h1>`
    + `<p style="margin:0 0 14px;color:#475569;font-size:14px">${esc}</p>`
    + `<p style="margin:0"><a href="/__sandbox__/" style="color:#c2410c;font-weight:600">Return to Home &rarr;</a></p>`
    + `</div></body></html>`,
    {
      status,
      headers: {
        'Content-Type': 'text/html; charset=UTF-8',
        'Cross-Origin-Embedder-Policy': 'credentialless',
        'Cross-Origin-Opener-Policy': 'same-origin',
        'Cross-Origin-Resource-Policy': 'same-origin',
      },
    }
  );
}

async function pickParentClient() {
  const all = await self.clients.matchAll({ type: 'window', includeUncontrolled: true });
  // Prefer the top-level shell tab (not the nested sandbox iframe).
  for (const c of all) {
    if (c.frameType === 'top-level') {
      return c;
    }
  }
  return all[0] || null;
}

async function forwardToPhp(request, virtualPath) {
  try {
    const parent = await pickParentClient();
    if (!parent) {
      return errorResponse('Sandbox tab is still initializing. Click Reset or reload this page.', 503);
    }

    const headers = {};
    for (const [k, v] of request.headers.entries()) {
      const lower = k.toLowerCase();
      if (lower === 'host' || lower === 'content-length') continue;
      headers[k] = v;
    }

    let body = null;
    if (request.method !== 'GET' && request.method !== 'HEAD') {
      body = await request.arrayBuffer();
    }

    const response = await new Promise((resolve, reject) => {
      const channel = new MessageChannel();
      const timer = setTimeout(() => reject(new Error('PHP request timed out after 30s.')), 30000);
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

    const skip = new Set([
      'content-length', 'content-encoding', 'transfer-encoding', 'connection',
      'keep-alive', 'x-frame-options', 'strict-transport-security',
      'cross-origin-opener-policy', 'cross-origin-embedder-policy',
    ]);
    const resHeaders = new Headers();
    for (const [k, v] of response.headers || []) {
      if (skip.has(String(k).toLowerCase())) continue;
      try {
        resHeaders.append(k, v);
      } catch {
        // Ignore forbidden headers.
      }
    }
    resHeaders.set('Cross-Origin-Embedder-Policy', 'credentialless');
    resHeaders.set('Cross-Origin-Opener-Policy', 'same-origin');
    resHeaders.set('Cross-Origin-Resource-Policy', 'same-origin');

    const status = response.status || 200;
    const isRedirect = status >= 300 && status < 400;
    const noBody = status === 204 || status === 304 || isRedirect || request.method === 'HEAD';
    return new Response(noBody ? null : response.body, { status, headers: resHeaders });
  } catch (err) {
    return errorResponse(err instanceof Error ? err.message : 'Unexpected sandbox error.');
  }
}

self.addEventListener('fetch', (event) => {
  const url = new URL(event.request.url);
  if (url.origin !== self.location.origin) {
    return;
  }

  // Always let Cloudflare serve static shell files (/try.css, /try.js, /sw.js, /vendor/*, /milagu-demo.zip).
  if (isShellFile(url.pathname)) {
    return;
  }

  // Top-level browser navigation to "/" loads the static sandbox shell.
  if (url.pathname === '/' && event.request.mode === 'navigate' && event.request.destination === 'document') {
    return;
  }

  // Strip optional /__sandbox__ prefix used by the shell iframe navigation buttons.
  let virtualPath = url.pathname;
  if (virtualPath === SANDBOX_PREFIX || virtualPath.startsWith(SANDBOX_PREFIX + '/')) {
    virtualPath = virtualPath.slice(SANDBOX_PREFIX.length) || '/';
  }

  event.respondWith(forwardToPhp(event.request, virtualPath + url.search));
});
