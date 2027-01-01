# Milagu

**Website:** [milagu.org](https://milagu.org) · **Repository:** [github.com/pphlx/Milagu](https://github.com/pphlx/Milagu)

**Milagu** is a modular, shared-hosting-first PHP web application platform — built for speed, clean ownership, and agent-first workflows with zero Node.js runtime in production.

> **PPHLX** is the compiler. **Milagu** is the application platform. **CMS, Billing, Commerce, and Media** are modular apps & swappable themes built on top of it.

## Key Principles

- **Runs anywhere modern PHP runs:** Requires **PHP 8.3+** on patched releases (`>=8.3.38`, `>=8.4.29`, `>=8.5.14`, `>=8.6.1`). Zero Node server, zero cPanel Git setup, zero `exec()` dependency. **MySQL / MariaDB** by default in production (with **PostgreSQL** & cloud/managed DBs via PDO + TLS); **SQLite** for local development.
- **Ahead-of-Time Compiled Themes:** Themes are authored in `.pphx` / `.md` / `.mdhx` (+ optional React/Vue/Svelte islands) via PPHLX and shipped precompiled against a strict **Theme Contract v1**.
- **Strict Separation:** `core/` (immutable engine) · `modules/` (vertical apps) · `themes/` (presentation only) · `site/` (user data & config — never clobbered by updates).
- **Managed vs. Ejected Updates:**
  - *Managed (default):* Signed centralized releases; patch updates auto-apply safely, minor updates are opt-in, major updates ship with an Agent migration guide.
  - *Ejected:* Editing `core/` automatically trips SHA-256 manifest verification and pauses auto-updates so custom edits are never overwritten.
- **Agent-First Control Plane:** Schema-validated semantic blocks, revisioned drafts, preview URLs, rollback, and scoped REST/OpenAPI + MCP endpoints — works with any AI agent.
- **Zero-cPanel Git Deploys:** Push to GitHub → CI compiles AOT → signed HTTPS payload hits `/_milagu/deploy` → atomic release swap with 1-click rollback.

## Deployment

Milagu runs on **shared hosting**, **VPS (Nginx/Apache/Caddy + PHP-FPM)**, **Docker**, and **Traefik v3**:

- **Shared Hosting (zero-CLI, one-extract):** Run `npm run build:release` (or `php tools/pack.php`) to produce `dist/milagu-shared-hosting-v1.0.0.zip` (maps `public/` → `public_html/` with Unix `0755`/`0644` modes). Upload it into `domains/<yourdomain>/` (DirectAdmin) or `/home/<user>/` (cPanel), extract, remove any leftover default `public_html/index.html`, open `/install`, and copy [`.github/workflows/deploy.example.yml`](.github/workflows/deploy.example.yml) for signed atomic deploys.
- **VPS / Standard Release Archive:** `dist/milagu-v1.0.0.zip` keeps `public/` for Nginx/Apache/Caddy and custom docroot setups.
- **Docker (standalone):** Run `docker compose up -d --build` using [`Dockerfile`](Dockerfile) + [`docker-compose.yml`](docker-compose.yml) (PHP `8.5` + Apache + MySQL `8.4` + named volumes for `site/` and `releases/`), then open `http://127.0.0.1:8080/install`.
- **Docker + Traefik v3 (auto HTTPS / Let's Encrypt):** Use [`docker-compose.traefik.yml`](docker-compose.traefik.yml) + [`docs/traefik.yml.example`](docs/traefik.yml.example). Set `MILAGU_DOMAIN`, `MYSQL_PASSWORD`, `MYSQL_ROOT_PASSWORD`, and `TRUSTED_PROXIES`.
- **VPS (Nginx + PHP-FPM):** Use [`docs/nginx.conf.example`](docs/nginx.conf.example).

## Documentation

- [Core v1 Specification](docs/SPEC.md)
- [`theme.json` JSON Schema (Contract v1)](docs/theme.schema.json)
- [Example Root Manifest](milagu.manifest.example.json)
- [Nginx Production Config Example](docs/nginx.conf.example)
- [Traefik v3 Static Config Example](docs/traefik.yml.example)

## Status

**v1.0** — Core runtime, `cms` proving module, PPHLX-compiled Admin UI, PQC `ML-DSA-65` manifest signing, and Docker/Traefik/Nginx deployment configs are ready for live dogfooding on [milagu.org](https://milagu.org).
