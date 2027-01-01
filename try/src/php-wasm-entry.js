// In-browser Milagu PHP 8.4 + SQLite bootstrapper (bundled by Vite in CI).
// Only bundles @php-wasm/web-8-4 so zero unused PHP versions or .wasm binaries enter Git or CDN.
import { PHP, PHPRequestHandler, loadPHPRuntime } from '@php-wasm/universal';
import { getPHPLoaderModule } from '@php-wasm/web-8-4';
import { unzipSync } from 'fflate';

function ensureParentDirs(php, fullPath) {
  const parts = fullPath.split('/').filter(Boolean);
  parts.pop();
  let cur = '';
  for (const part of parts) {
    cur += '/' + part;
    if (!php.fileExists(cur)) {
      php.mkdir(cur);
    }
  }
}

function guessMime(path) {
  const ext = (path.split('.').pop() || '').toLowerCase();
  const map = {
    css: 'text/css; charset=UTF-8',
    js: 'application/javascript; charset=UTF-8',
    mjs: 'application/javascript; charset=UTF-8',
    svg: 'image/svg+xml',
    png: 'image/png',
    jpg: 'image/jpeg',
    jpeg: 'image/jpeg',
    webp: 'image/webp',
    gif: 'image/gif',
    ico: 'image/x-icon',
    woff2: 'font/woff2',
    woff: 'font/woff',
    json: 'application/json; charset=UTF-8',
    txt: 'text/plain; charset=UTF-8',
  };
  return map[ext] || 'application/octet-stream';
}

export async function startMilaguSandbox(zipArrayBuffer, onStatus = () => {}) {
  onStatus('Loading PHP 8.4 WebAssembly runtime...');
  const loaderModule = await getPHPLoaderModule();
  const runtime = await loadPHPRuntime(loaderModule);
  const php = new PHP(runtime);

  onStatus('Extracting Milagu demo archive...');
  const files = unzipSync(new Uint8Array(zipArrayBuffer));
  // Index theme & admin static assets directly in JS so CSS/JS/SVG/fonts always return 200 instantly
  // (bypasses PHPRequestHandler's static-extension 404 behavior outside /www/public).
  const staticAssets = new Map();
  php.mkdir('/www');
  for (const [relPathRaw, bytes] of Object.entries(files)) {
    const relPath = relPathRaw.replace(/^\/+/, '');
    if (!relPath || relPath.endsWith('/') || relPath.includes('..')) {
      continue;
    }
    const target = `/www/${relPath}`;
    ensureParentDirs(php, target);
    php.writeFile(target, bytes);

    const themeMatch = relPath.match(/^themes\/([a-z0-9-]+)\/assets\/(.+)$/);
    if (themeMatch) {
      staticAssets.set(`/theme-assets/${themeMatch[1]}/${themeMatch[2]}`, bytes);
    } else if (relPath.startsWith('modules/cms/views/admin/assets/')) {
      const assetRel = relPath.slice('modules/cms/views/admin/assets/'.length);
      staticAssets.set(`/admin-assets/${assetRel}`, bytes);
    }
  }

  // Ensure writable runtime directories exist inside the virtual filesystem.
  for (const d of ['/www/site/storage', '/www/site/storage/cache', '/www/site/storage/backups', '/www/site/uploads', '/www/releases', '/tmp']) {
    if (!php.fileExists(d)) {
      php.mkdir(d);
    }
  }

  // Write an explicit front-controller router inside /www/public so PHPRequestHandler
  // NEVER returns 404 on clean URLs (/blog, /shop, /courses, /billing, /watch, /admin, /docs).
  php.writeFile(
    '/www/public/__router__.php',
    `<?php
declare(strict_types=1);
$target = (string) ($_GET['__milagu_uri'] ?? '/');
if ($target === '' || $target[0] !== '/') {
    $target = '/';
}
$q = parse_url($target, PHP_URL_QUERY);
$_SERVER['REQUEST_URI'] = $target;
$_SERVER['QUERY_STRING'] = is_string($q) ? $q : '';
$_SERVER['SCRIPT_NAME'] = '/index.php';
$_SERVER['PHP_SELF'] = '/index.php';
$_SERVER['HTTPS'] = 'on';
$_SERVER['SERVER_PORT'] = '443';
// Ensure cookie jar headers are always visible in $_COOKIE inside php-wasm.
$cookieStr = (string) ($_SERVER['HTTP_COOKIE'] ?? '');
if ($cookieStr !== '' && $_COOKIE === []) {
    foreach (explode(';', $cookieStr) as $pair) {
        $eq = strpos($pair, '=');
        if ($eq === false) {
            continue;
        }
        $ck = trim(substr($pair, 0, $eq));
        $cv = urldecode(trim(substr($pair, $eq + 1)));
        if ($ck !== '') {
            $_COOKIE[$ck] = $cv;
        }
    }
}
$_GET = [];
if (is_string($q) && $q !== '') {
    parse_str($q, $_GET);
}
require __DIR__ . '/index.php';
`
  );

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
    const reqUrl = req.url || '/';
    const pathname = reqUrl.split('?')[0].split('#')[0];

    // Fast path: serve /theme-assets/* and /admin-assets/* straight from memory.
    if ((req.method || 'GET').toUpperCase() === 'GET' && staticAssets.has(pathname)) {
      const raw = staticAssets.get(pathname);
      const copy = raw.buffer.slice(raw.byteOffset, raw.byteOffset + raw.byteLength);
      return Promise.resolve({
        status: 200,
        headers: [
          ['Content-Type', guessMime(pathname)],
          ['Cross-Origin-Embedder-Policy', 'credentialless'],
          ['Cross-Origin-Resource-Policy', 'same-origin'],
          ['Cache-Control', 'no-store'],
        ],
        body: copy,
      });
    }

    const task = queue.then(async () => {
      const headers = { ...(req.headers || {}) };
      const jar = cookieHeader();
      if (jar) {
        headers.cookie = jar;
      }
      const bodyBytes = req.body && req.body.byteLength > 0 ? new Uint8Array(req.body) : undefined;
      if (bodyBytes && !headers['content-length']) {
        headers['content-length'] = String(bodyBytes.byteLength);
      }
      const response = await handler.request({
        method: req.method || 'GET',
        url: `/__router__.php?__milagu_uri=${encodeURIComponent(reqUrl)}`,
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
      const rawHeaders = response.headers;
      const headerEntries = rawHeaders instanceof Headers
        ? Array.from(rawHeaders.entries())
        : rawHeaders ? Object.entries(rawHeaders) : [];
      for (const [k, v] of headerEntries) {
        const lower = String(k).toLowerCase();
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
      if (setCookies.length > 0) {
        storeSetCookies(setCookies);
      }
      outHeaders.push(['Cross-Origin-Embedder-Policy', 'credentialless']);
      outHeaders.push(['Cross-Origin-Opener-Policy', 'same-origin']);
      outHeaders.push(['Cross-Origin-Resource-Policy', 'same-origin']);
      outHeaders.push(['Cache-Control', 'no-store']);

      if (response.errors && String(response.errors).trim() !== '') {
        console.warn('[Milagu Sandbox PHP]', response.errors);
      }

      const status = response.httpStatusCode || 200;
      const isEmpty = status === 204 || status === 304 || (status >= 300 && status < 400);
      let raw = !isEmpty && response.bytes instanceof Uint8Array ? response.bytes : new Uint8Array();

      // Strictly inside the browser sandbox (never in production views): if a visitor signs out
      // and lands on /admin/login, prefill the ephemeral demo credentials so they can sign back in effortlessly.
      if (!isEmpty && status === 200 && (req.method || 'GET').toUpperCase() === 'GET' && pathname === '/admin/login') {
        let html = new TextDecoder().decode(raw);
        if (html.includes('name="email"') && !html.includes('value="demo@milagu.local"')) {
          html = html.replace(
            'name="email" placeholder="you@example.com"',
            'name="email" value="demo@milagu.local" placeholder="you@example.com"'
          );
          html = html.replace(
            'name="password" placeholder="Enter your password"',
            'name="password" value="milagu-demo" placeholder="Enter your password"'
          );
          html = html.replace(
            '<form method="post" action="/admin/login">',
            '<p style="margin:0 0 14px;padding:9px 12px;border-radius:8px;background:rgba(194,65,12,0.08);border:1px solid rgba(194,65,12,0.22);font-size:12px;color:var(--ink)">Sandbox demo credentials prefilled &mdash; click <strong>Sign in</strong>.</p><form method="post" action="/admin/login">'
          );
          raw = new TextEncoder().encode(html);
        }
      }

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

  // Auto-sign into the ephemeral in-browser demo admin session (just like WordPress Playground)
  // so clicking "Admin" drops visitors straight into the dashboard without touching production auth.
  onStatus('Preparing demo admin session...');
  let autoLoggedIn = false;
  const checkAdminSession = async () => {
    const check = await handleRequest({ method: 'GET', url: '/admin', headers: {} });
    return check.status === 200;
  };
  try {
    const loginPage = await handleRequest({ method: 'GET', url: '/admin/login', headers: {} });
    const loginHtml = new TextDecoder().decode(loginPage.body || new Uint8Array());
    const csrfMatch = loginHtml.match(/name="_csrf"\s+value="([^"]+)"/);
    if (csrfMatch && csrfMatch[1]) {
      const form = new URLSearchParams({
        _csrf: csrfMatch[1],
        email: 'demo@milagu.local',
        password: 'milagu-demo',
      }).toString();
      const formBytes = new TextEncoder().encode(form);
      await handleRequest({
        method: 'POST',
        url: '/admin/login',
        headers: {
          'content-type': 'application/x-www-form-urlencoded',
          'content-length': String(formBytes.byteLength),
        },
        body: formBytes.buffer,
      });
      autoLoggedIn = await checkAdminSession();
    }
  } catch (err) {
    console.warn('[Milagu Sandbox] Form auto-login failed, trying direct sandbox session:', err);
  }

  // Fallback strictly inside the ephemeral browser WASM instance if synthetic POST did not persist a session.
  if (!autoLoggedIn) {
    try {
      const res = await php.run({
        code: `<?php
$pdo = new PDO('sqlite:/www/site/storage/dev.sqlite');
$stmt = $pdo->prepare('SELECT id FROM users WHERE email = ? LIMIT 1');
$stmt->execute(['demo@milagu.local']);
$uid = $stmt->fetchColumn();
if ($uid === false) {
    echo json_encode(['ok' => false]);
    exit;
}
$sid = bin2hex(random_bytes(16));
session_id($sid);
session_start();
$_SESSION['_milagu_user_id'] = (int) $uid;
$_SESSION['_milagu_csrf'] = bin2hex(random_bytes(32));
session_write_close();
echo json_encode(['ok' => true, 'name' => session_name(), 'id' => $sid]);
`,
      });
      const parsed = JSON.parse((res.text || '').trim());
      if (parsed && parsed.ok && parsed.name && parsed.id) {
        cookies.set(parsed.name, parsed.id);
        autoLoggedIn = await checkAdminSession();
      }
    } catch (err) {
      console.warn('[Milagu Sandbox] Direct sandbox session fallback failed:', err);
    }
  }

  onStatus('Connecting browser sandbox worker...');
  return { handleRequest, autoLoggedIn };
}
