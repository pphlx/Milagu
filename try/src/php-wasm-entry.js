// In-browser Milagu PHP 8.4 + SQLite bootstrapper (bundled by Vite in CI).
// Only bundles @php-wasm/web-8-4 so zero unused PHP versions or .wasm binaries enter Git or CDN.
import { PHP, PHPRequestHandler, loadPHPRuntime } from '@php-wasm/universal';
import { getPHPLoaderModule } from '@php-wasm/web-8-4';
import { unzipSync } from 'fflate';

function ensureParentDirs(php, fullPath) {
  const idx = fullPath.lastIndexOf('/');
  if (idx <= 0) return;
  const dir = fullPath.slice(0, idx);
  if (!php.fileExists(dir)) {
    php.mkdir(dir);
  }
}

export async function startMilaguSandbox(zipArrayBuffer, onStatus = () => {}) {
  onStatus('Loading PHP 8.4 WebAssembly runtime...');
  const loaderModule = await getPHPLoaderModule();
  const runtime = await loadPHPRuntime(loaderModule);
  const php = new PHP(runtime);

  onStatus('Extracting Milagu demo archive...');
  const files = unzipSync(new Uint8Array(zipArrayBuffer));
  php.mkdir('/www');
  for (const [relPath, bytes] of Object.entries(files)) {
    if (!relPath || relPath.endsWith('/') || relPath.includes('..')) {
      continue;
    }
    const target = `/www/${relPath.replace(/^\/+/, '')}`;
    ensureParentDirs(php, target);
    php.writeFile(target, bytes);
  }

  // Ensure writable runtime directories exist inside the virtual filesystem.
  for (const d of ['/www/site/storage', '/www/site/storage/cache', '/www/site/storage/backups', '/www/site/uploads', '/www/releases', '/tmp']) {
    if (!php.fileExists(d)) {
      php.mkdir(d);
    }
  }

  // Keep a lightweight per-tab cookie jar so PHP sessions & shopping carts persist until reload.
  const cookies = new Map();
  const cookieHeader = () => {
    const pairs = [];
    for (const [k, v] of cookies.entries()) {
      pairs.push(`${k}=${v}`);
    }
    return pairs.join('; ');
  };
  const storeSetCookies = (setCookieValues) => {
    for (const raw of setCookieValues) {
      const first = String(raw).split(';')[0] || '';
      const eq = first.indexOf('=');
      if (eq <= 0) continue;
      const name = first.slice(0, eq).trim();
      const val = first.slice(eq + 1).trim();
      if (val === '' || /max-age=0/i.test(raw)) {
        cookies.delete(name);
      } else {
        cookies.set(name, val);
      }
    }
  };

  const handler = new PHPRequestHandler({
    phpFactory: async () => php,
    documentRoot: '/www/public',
    absoluteUrl: window.location.origin,
  });

  // Serialize PHP executions (single-threaded WASM instance).
  let queue = Promise.resolve();
  const handleRequest = (req) => {
    const task = queue.then(async () => {
      const headers = { ...(req.headers || {}) };
      const jar = cookieHeader();
      if (jar) {
        headers.cookie = jar;
      }
      const reqUrl = req.url || '/';
      const bodyBytes = req.body && req.body.byteLength > 0 ? new Uint8Array(req.body) : undefined;
      const response = await handler.request({
        method: req.method || 'GET',
        url: reqUrl,
        headers,
        body: bodyBytes,
      });

      const outHeaders = [];
      const setCookies = [];
      const skip = new Set([
        'x-frame-options', 'strict-transport-security', 'cross-origin-opener-policy',
        'cross-origin-embedder-policy', 'content-length', 'content-encoding',
        'transfer-encoding', 'connection', 'keep-alive',
      ]);
      if (response.headers) {
        for (const [k, v] of Object.entries(response.headers)) {
          const lower = k.toLowerCase();
          const vals = Array.isArray(v) ? v : [v];
          if (lower === 'set-cookie') {
            setCookies.push(...vals);
            continue;
          }
          if (skip.has(lower)) {
            continue;
          }
          for (const item of vals) {
            outHeaders.push([k, String(item)]);
          }
        }
      }
      if (setCookies.length > 0) {
        storeSetCookies(setCookies);
      }
      outHeaders.push(['Cross-Origin-Resource-Policy', 'same-origin']);
      outHeaders.push(['Cache-Control', 'no-store']);

      if (response.errors && String(response.errors).trim() !== '') {
        console.warn('[Milagu Sandbox PHP]', response.errors);
      }

      const status = response.httpStatusCode || 200;
      const isEmpty = status === 204 || status === 304 || (status >= 300 && status < 400);
      const raw = !isEmpty && response.bytes instanceof Uint8Array ? response.bytes : new Uint8Array();
      const copy = raw.buffer.slice(raw.byteOffset, raw.byteOffset + raw.byteLength);
      return {
        status,
        headers: outHeaders,
        body: copy,
      };
    });
    queue = task.catch(() => {});
    return task;
  };

  onStatus('Connecting browser sandbox worker...');
  return { handleRequest };
}
