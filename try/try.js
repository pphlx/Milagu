// Ephemeral in-browser Milagu sandbox launcher (php-wasm + SQLite).
// Uses self-hosted ./vendor/php-wasm.js + ./milagu-demo.zip so global CSP (script-src 'self') stays strict.
const titleEl = document.getElementById('tr-title');
const statusEl = document.getElementById('tr-status');
const spinnerEl = document.getElementById('tr-spinner');
const fallbackEl = document.getElementById('tr-fallback');
const frameEl = document.getElementById('tr-frame');
const cardEl = document.getElementById('tr-status-card');

async function bootSandbox() {
  try {
    statusEl.textContent = 'Checking self-hosted php-wasm runtime...';
    const check = await fetch('./vendor/php-wasm.js', { method: 'HEAD' });
    if (!check.ok) {
      throw new Error('Self-hosted php-wasm bundle not installed.');
    }

    statusEl.textContent = 'Loading Milagu demo archive...';
    const archiveRes = await fetch('./milagu-demo.zip');
    if (!archiveRes.ok) {
      throw new Error('milagu-demo.zip not found.');
    }

    statusEl.textContent = 'Preparing in-memory SQLite database...';
    const { startMilaguSandbox } = await import('./vendor/php-wasm.js');
    const url = await startMilaguSandbox(await archiveRes.arrayBuffer());
    frameEl.src = url;
    frameEl.hidden = false;
    cardEl.hidden = true;
  } catch (err) {
    if (spinnerEl) spinnerEl.style.display = 'none';
    if (titleEl) titleEl.textContent = 'Try Milagu locally or deploy the WASM bundle';
    if (statusEl) statusEl.textContent = err instanceof Error ? err.message : 'Browser sandbox unavailable.';
    if (fallbackEl) fallbackEl.hidden = false;
  }
}

bootSandbox();
