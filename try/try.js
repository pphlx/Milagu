// Ephemeral in-browser Milagu sandbox launcher (php-wasm + SQLite + Service Worker bridge v2).
const titleEl = document.getElementById('tr-title');
const statusEl = document.getElementById('tr-status');
const spinnerEl = document.getElementById('tr-spinner');
const fallbackEl = document.getElementById('tr-fallback');
const frameEl = document.getElementById('tr-frame');
const cardEl = document.getElementById('tr-status-card');
const mainEl = document.getElementById('tr-main');
const navEl = document.getElementById('tr-nav');
const badgeEl = document.getElementById('tr-badge');
const resetBtn = document.getElementById('tr-reset');

async function ensureServiceWorker() {
  if (!('serviceWorker' in navigator)) {
    throw new Error('This browser does not support Service Workers required by the sandbox.');
  }
  const reg = await navigator.serviceWorker.register('./sw.js?v=4', { scope: '/' });
  await reg.update().catch(() => {});
  await navigator.serviceWorker.ready;
  if (!navigator.serviceWorker.controller) {
    await new Promise((resolve) => {
      const done = () => resolve();
      navigator.serviceWorker.addEventListener('controllerchange', done, { once: true });
      setTimeout(done, 2500);
    });
  }
}

function setActiveButton(target) {
  if (!navEl) return;
  for (const btn of navEl.querySelectorAll('button[data-go]')) {
    btn.classList.toggle('active', btn.getAttribute('data-go') === target);
  }
}

async function bootSandbox() {
  try {
    statusEl.textContent = 'Checking WebAssembly runtime...';
    const check = await fetch('./vendor/php-wasm.js', { method: 'HEAD' });
    if (!check.ok) {
      throw new Error('Self-hosted php-wasm bundle not built yet.');
    }

    statusEl.textContent = 'Loading Milagu demo archive...';
    const archiveRes = await fetch('./milagu-demo.zip');
    if (!archiveRes.ok) {
      throw new Error('milagu-demo.zip not found.');
    }
    const zipBytes = await archiveRes.arrayBuffer();

    const { startMilaguSandbox } = await import('./vendor/php-wasm.js');
    const sandbox = await startMilaguSandbox(zipBytes, (msg) => {
      statusEl.textContent = msg;
    });

    await ensureServiceWorker();

    navigator.serviceWorker.addEventListener('message', async (event) => {
      const data = event.data;
      if (!data || data.type !== 'MILAGU_SANDBOX_REQUEST' || !event.ports || !event.ports[0]) {
        return;
      }
      const port = event.ports[0];
      try {
        const res = await sandbox.handleRequest(data.request);
        port.postMessage(res, res.body && res.body.byteLength > 0 ? [res.body] : []);
      } catch (err) {
        port.postMessage({ error: err instanceof Error ? err.message : 'PHP execution error.' });
      }
    });

    frameEl.addEventListener('load', () => {
      frameEl.style.opacity = '1';
    });

    if (navEl) {
      navEl.hidden = false;
      for (const btn of navEl.querySelectorAll('button[data-go]')) {
        btn.addEventListener('click', () => {
          const target = btn.getAttribute('data-go') || '/';
          setActiveButton(target);
          frameEl.style.opacity = '0.55';
          frameEl.src = `/__sandbox__${target}`;
        });
      }
      setActiveButton('/');
    }
    if (resetBtn) {
      resetBtn.addEventListener('click', () => window.location.reload());
    }
    if (badgeEl) {
      badgeEl.textContent = sandbox.autoLoggedIn
        ? 'Auto-signed in as demo@milagu.local'
        : 'Demo login: demo@milagu.local / milagu-demo';
      badgeEl.hidden = false;
    }
    if (mainEl) {
      mainEl.classList.add('tr-main-live');
    }

    frameEl.style.transition = 'opacity 0.14s ease';
    frameEl.src = '/__sandbox__/';
    frameEl.hidden = false;
    cardEl.hidden = true;
  } catch (err) {
    if (spinnerEl) spinnerEl.style.display = 'none';
    if (titleEl) titleEl.textContent = 'Try Milagu locally or retry in a modern browser';
    if (statusEl) statusEl.textContent = err instanceof Error ? err.message : 'Browser sandbox unavailable.';
    if (fallbackEl) fallbackEl.hidden = false;
  }
}

bootSandbox();
