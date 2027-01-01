# Try Milagu — In-Browser Sandbox (`php-wasm` + SQLite)

Runs **real Milagu PHP + SQLite** inside the visitor's browser tab — zero server cost, zero abuse risk, resets on reload or tab close.

## Build the demo archive
```bash
npm run pack:demo
# Outputs dist/milagu-demo.zip (uses SQLite, LogMailDriver, LocalAudienceAdapter)
```

## Host on `try.milagu.org` (Cloudflare Pages / Netlify / Static host)
1. Copy `dist/milagu-demo.zip` into `try/milagu-demo.zip`.
2. Add your self-hosted `@php-wasm/web` wrapper at `try/vendor/php-wasm.js` exporting `startMilaguSandbox(zipArrayBuffer): Promise<string>`.
3. Serve with strict CSP (`script-src 'self' 'wasm-unsafe-eval'`) and `Cross-Origin-Opener-Policy: same-origin` / `Cross-Origin-Embedder-Policy: require-corp`.

Keeping `try/` separate from `public/` preserves `milagu.org`'s strict `script-src 'self'` CSP and keeps the Git repository free of multi-megabyte `.wasm` binaries.
