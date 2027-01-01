# Milagu Core v1 Specification

**Category:** Modular PHP Web Application Platform  
**Website:** `https://milagu.org`  
**Repository:** `https://github.com/pphlx/Milagu.git`  
**Contract Version:** `1`  
**Runtime Target:** PHP 8.3+ (patched: `>=8.3.38`, `>=8.4.29`, `>=8.5.14`, or `>=8.6.1`; zero Node.js, zero `exec()` requirement, shared-hosting compatible)  
**Database Default:** **MySQL / MariaDB** in production (PostgreSQL & cloud/managed DBs supported via PDO + TLS); **SQLite** in local development

---

## 1. Architecture & Strict Boundary

Every Milagu installation separates immutable platform code from user data and presentation:

```text
site-root/
├── core/                      # Immutable Milagu Engine (signed release, SHA-256 manifest)
│   ├── core-manifest.json     # File-by-file SHA-256 hashes + release signature
│   ├── http/                  # Router, middleware, CSRF, rate limiter, deploy receiver
│   ├── db/                    # PDO abstraction (MySQL/MariaDB prod default, Postgres/cloud DBs, SQLite dev) + migrations
│   ├── auth/                  # Users, sessions, RBAC, Argon2id, scoped API/Agent keys
│   ├── content/               # Collections, semantic block validator, revisions, static cache
│   ├── media/                 # Validated uploads & storage abstraction
│   ├── api/                   # REST/OpenAPI + Agent/MCP tool endpoints
│   ├── admin/                 # Lightweight schema-driven Admin UI (no drag-drop builder)
│   └── contract/              # Contract v1 ViewContext & ThemeLoader
│
├── modules/                   # Vertical domain modules (independent SemVer)
│   └── cms/                   # First module (pages, posts, menus, SEO, static cache)
│                              # Future: billing/, commerce/, media/
│
├── themes/                    # Swappable frontend templates (independent SemVer)
│   └── <slug>/
│       ├── theme.json         # Validated against docs/theme.schema.json
│       ├── views/             # Precompiled .php views (authored in .pphx / .md / .mdhx)
│       └── assets/            # CSS / JS / SVG / fonts
│
├── releases/                  # Staged atomic release directories (r1, r2, ...)
│
└── site/                      # USER DATA (never overwritten by Core or Theme updates)
    ├── .env                   # Secrets, DB config, GitHub sync token, deploy secret
    ├── milagu.manifest.json   # Mode (managed/ejected), active theme, update channel
    ├── storage/               # cache/, backups/, audit.log (and dev.sqlite in local dev)
    ├── uploads/               # User media library
    ├── content/               # Optional portable .md / .mdhx source files
    └── overrides/             # Token overrides & optional custom hooks/child views
```

### Golden Isolation Rules
1. **Themes never access** PDO/SQL, `site/.env`, filesystem secrets, or internal `core/` classes.
2. **Core updates only replace `core/`** (and official `modules/` when opted in), running forward-only per-module DB migrations after an automatic backup snapshot. Custom `themes/<slug>/`, custom `modules/<slug>/`, and `site/` are preserved and **never** block `core/` security patches.
3. **Code vs. Data separation:** Git tracks code, themes, and schema migrations. Live production data (`site/storage/`, `site/uploads/`, orders, users) is never overwritten by staging promotes.
4. **Always `Managed` by default:** Every production site (including `milagu.org`) stays in `Managed` mode on an immutable, PQC-signed `core/`. Full design and domain customization happen in `themes/` and `modules/`, not by forking `core/`.

---

## 1.5 Module Contract v1 & 3-Layer Database Isolation

Every vertical application module (`cms`, `commerce`, `lms`, `billing`, `streaming`, or custom) must ship a `module.json` validated against [`module.schema.json`](module.schema.json).

### 3-Layer Database Isolation
1. **Prefixed Namespaces in 1 DB (Default — Shared-Hosting Safe):** Every module exclusively owns its table prefix (`cms_`, `commerce_`, `lms_`, `billing_`, `streaming_`) — and its own PostgreSQL schema on Postgres — with an independent `(module, version)` migration track. Installing or upgrading one module never touches another module's tables.
2. **Optional Separate DB per Module (Scale / Compliance Mode):** Any module can optionally declare its own DSN override in `site/.env` (e.g., `DB_BILLING_DSN`, `DB_STREAMING_DSN`). Core's `DatabaseRegistry` returns `$db->for($module)` — the shared default PDO handle if unset, or a dedicated PDO connection if configured.
3. **Zero Cross-Module SQL — Idempotent Domain Events:** Modules never `JOIN` another module's tables directly. Cross-module workflows (e.g., `billing.invoice.paid` → `lms` enrollment, `commerce` fulfillment, `streaming` entitlement) run through Core's idempotent event bus/outbox so the exact same module code works on both 1-DB shared hosting and multi-DB enterprise deployments.

### Theme Switching Rule
- **Switching a theme triggers zero DB migrations — ever.** Core only runs a dry-run compatibility check (verifying required layouts/slots against installed modules) before flipping `activeTheme`. Migrations run only when `core` or a `module` is installed or upgraded.

---

## 2. Theme Contract v1 (v1.1 Additive Extensions — `theme.json` + View Context)

All themes must pass validation against [`theme.schema.json`](theme.schema.json) before activation.

### v1.1 Additive Capabilities (Non-Breaking)
- Categories cover the full platform surface: `cms`, `docs`, `billing`, `commerce`, `lms`, `streaming`, `media`, `app`.
- `origin` (`"official"` | `"custom"`) distinguishes bundled themes from site-owned themes preserved across Core patches.
- `supportedModules` declares which modules a theme explicitly supports for dry-run compatibility checks.
- `pageLayouts` and `sectionPresets` allow rich multi-section landing pages and category views (shop catalog, course/lesson, billing portal, video player) with zero SQL in themes.
- Theme updates support **in-place updates** and **preview-before-activate** against real live site data.

### Activation Checks
1. `contractVersion === 1`
2. `requiresMilagu` satisfies installed `milaguVersion`
3. Every declared file in `layouts`, `blocks.*.view`, and `assets` exists inside `themes/<slug>/`
4. No path traversal (`..`) or PHP execution outside declared `views/`

### View Context (Read-Only Data Passed to Every View)
Core renders templates with an explicit, typed read-only context object (`$ctx`):

| Property | Contents |
| :--- | :--- |
| `$ctx->site` | Site name, base URL, locale, SEO defaults |
| `$ctx->tokens` | Resolved theme tokens (`theme.json` defaults merged with `site/overrides/`) |
| `$ctx->menus` | Named menu trees keyed by `theme.json` `menus` slots |
| `$ctx->page` | Active page/post metadata, rendered Markdown/HTML, validated `blocks[]` |
| `$ctx->items` | Collection listing / archive payload + pagination |
| `$ctx->user` | Minimal authenticated user summary (or `null`) |
| `$ctx->csrf` | CSRF token for forms targeting Core endpoints |
| `$ctx->routes` | Named Core action URLs (form submit, search, login, logout) |

Switching themes flips `activeTheme` only after a successful dry-run preview against real site data — zero broken shortcodes or content loss.

---

## 3. Managed vs. Ejected Update Policy

Milagu uses **strict SemVer** with three distinct release lanes:

| Lane | Example | Compatibility | Default Update Behavior |
| :--- | :--- | :--- | :--- |
| **Patch / Security** | `1.2.1 → 1.2.2` | Strictly non-breaking | Auto-update ON (`patch-auto`) |
| **Minor / Feature** | `1.2.x → 1.3.0` | Additive only | Manual opt-in |
| **Major / Clean Break** | `1.x → 2.0.0` | Breaking allowed (no legacy baggage) | Manual + machine-readable Agent Migration Guide |

### Integrity Check (`core/core-manifest.json`)
- Every official `core/` release ships a signed `core-manifest.json` containing SHA-256 hashes for all Core files.
- **Managed Mode (default):** Core verifies hashes before applying updates. All custom code lives in `themes/`, `site/overrides/`, or `custom_modules/`.
- **Ejected Mode (auto-detected or explicit):** If any file hash inside `core/` differs from the signed manifest, Milagu immediately flags `mode: "ejected"`, warns the admin, and **pauses auto-updates** so custom edits are never silently wiped. Ejected users manage upstream merges via Git (or with an AI agent).

---

## 4. Signed Deploy Protocol (`/_milagu/deploy`)

Designed so **any** shared host receives AOT-compiled deploys with **zero cPanel Git configuration, zero SSH keys, and zero `exec()` calls**.

### Flow
```text
Local git push / Web Portal commit (GitHub API) / Agent PR
  → GitHub Actions CI compiles .pphx/.md/.mdhx ahead-of-time
  → Packages release.zip + release.json (releaseId, commit, sha256, target)
  → HTTPS POST /_milagu/deploy with X-Milagu-Signature-256 (HMAC-SHA256)
  → Core verifies HMAC (timing-safe), timestamp window (<= 5 min), nonce (replay-safe)
  → Verifies SHA-256 of release.zip & extracts to releases/<releaseId>/
  → Runs pre-flight checks (PHP version, contractVersion, theme.json schema, optional migrations)
  → Atomic pointer swap (symlink or atomic active.php pointer file)
  → Keeps last N releases (default: 5) for instant 1-click rollback
```

### Failure Handling
- Any checksum, signature, schema, or migration error aborts before the pointer swap — the live site remains untouched.
- Rollback flips the pointer back to the previous release directory in milliseconds.

---

## 5. Agent-First Control Plane

Milagu intentionally omits a bloated drag-and-drop visual builder. Instead, it pairs a **lightweight form/block Admin UI** with an **agent-agnostic Control Plane** (works with Claude, GPT, Gemini, Cursor, local LLMs, or CLI scripts).

### Authentication & Scopes
- Dedicated `MILAGU_AGENT_KEY` tokens (hashed at rest, revocable, expiring).
- Granular scopes: `schema:read`, `content:read`, `draft:write`, `tokens:write`, `theme:preview`, `publish:approve`, `rollback:run`.
- Every Agent mutation writes to `site/storage/audit.log` and creates a reversible content revision.

### Standard Tool Surface (REST/OpenAPI + MCP Descriptor)

| Tool | Scope | Behavior |
| :--- | :--- | :--- |
| `inspect_site` | `schema:read` | Returns `milaguVersion`, active theme, `theme.json` tokens, block schemas, collections |
| `list_content` | `content:read` | Lists entries with filters (`collection`, `status`, `updatedAfter`) |
| `get_content` | `content:read` | Reads entry metadata, Markdown/blocks, and revision history |
| `upsert_draft` | `draft:write` | Schema-validates and saves a draft revision (never alters live directly unless scoped) |
| `set_tokens` | `tokens:write` | Updates draft brand token overrides (colors, fonts, sizes) |
| `preview_url` | `theme:preview` | Returns a short-lived signed preview URL for human review |
| `publish` | `publish:approve` | Atomically promotes a draft revision and regenerates static HTML cache |
| `rollback` | `rollback:run` | Restores any previous content revision or release pointer |

### Two-Tier Agent Lanes (Freedom Without RCE Risk)
Milagu separates live operational changes from code/design authoring so agents get maximum power without exposing production PHP execution:

| Lane | Transport | What the Agent Controls | Safety Model |
| :--- | :--- | :--- | :--- |
| **Lane A — Live Ops & Content** | Production HTTP REST + MCP (`/.well-known/milagu-mcp.json`) | Pages, posts, blocks, presets, menus, SEO, media, brand tokens, settings, and module records (products, courses, invoices, videos) | Scoped bearer keys, revisions, signed preview URLs, rollback. **Never writes or executes raw `.php` on production.** |
| **Lane B — Design & App Builder** | Git + PPHLX CI + Signed `/_milagu/deploy` (or validated Theme Pack ZIP) | Full site design (`.pphx` layouts, CSS/JS/SVG, custom blocks) and custom modules (`themes/<slug>/`, `modules/<slug>/`) | Never edits `core/`. Compiled ahead-of-time, signed, previewable, atomically swapped with 1-click rollback. |

### Template Editing Without Runtime Overhead
- **Content/token edits** save directly and regenerate static HTML cache in pure PHP (milliseconds).
- **Layout/CSS/`.pphx`/`.mdhx` edits** happen locally (`git clone`), via the Web Portal editor, or via an Agent — always compiled ahead-of-time via CI (with optional in-browser `pphlx.wasm` live preview) and deployed through `/_milagu/deploy`.

---

## 6. Portable Export & Migration Bundle

1-click export produces a self-contained, human-readable `.zip`:

```text
milagu-export-YYYYMMDD.zip
├── manifest.json       # milaguVersion, activeTheme, modules, SHA-256 checksums
├── content/            # Portable .md / .mdhx files with YAML frontmatter
├── data/               # Versioned JSON / SQL export (schema + rows)
└── media/              # Copy of site/uploads/
```

Importing on a new host verifies checksums, restores content/media/data, and rewrites base URLs cleanly.

---

## 7. Security Baseline

- **Pre-flight PHP security gate:** Both `/install` and `/_milagu/deploy` enforce supported PHP branches (`8.3+` — `8.1` is EOL and `8.2` security support ends Dec 31, 2026) and warn/block unpatched point releases below `8.3.38`, `8.4.29`, `8.5.14`, or `8.6.1` (protecting against the late-2026 critical RCE vulnerabilities, e.g., `CVE-2026-109618` / `CVE-2026-109619`; distro backports may be explicitly acknowledged by an admin).
- **Database portability:** Production defaults to **MySQL / MariaDB** (standard across shared hosting). **PostgreSQL** and **cloud/managed databases** (RDS, Neon, Supabase, TiDB, PlanetScale, etc.) are first-class via PDO DSN + TLS (`sslmode` / `MYSQL_ATTR_SSL_CA`). Local development defaults to **SQLite** for zero-setup workflows.
- **PDO prepared statements only** (zero string-concatenated SQL).
- **Argon2id** password hashing (`PASSWORD_ARGON2ID` with `PASSWORD_BCRYPT` fallback).
- **CSRF tokens** on all state-changing browser routes.
- **Timing-safe HMAC verification** + replay protection on `/_milagu/deploy` and preview links.
- **Strict upload allowlist** (MIME + extension + size check, no script execution inside `site/uploads/`).
- **Security headers** (`Content-Security-Policy`, `X-Content-Type-Options`, `X-Frame-Options`, `Referrer-Policy`).
- **Rate limiting** on login, installer, deploy webhook, and API endpoints.

---

## 8. Module Roadmap & Delivery Phases

### Vertical Application Modules
1. **`cms` (v1 proving ground):** Pages, posts, collections, menus, SEO, `.md`/`.mdhx` + validated blocks, static HTML cache, theme switcher, 2 reference themes to prove 1-click zero-breakage switching.
2. **`commerce`:** Products, variants, inventory, cart, checkout, orders, tax/shipping, payment adapter hooks.
3. **`lms`:** Courses, sections, lessons, enrollments, quizzes, progress tracking, certificates.
4. **`billing`:** Clients, plans, recurring invoices, cron runner, tickets, provisioning hooks (WHMCS replacement).
5. **`streaming` / `media`:** Video/audio libraries, signed expiring playback URLs, paywalls, external HLS/CDN storage adapters (R2/S3/Bunny/Cloudflare Stream — no FFmpeg transcoding on shared hosting).

### Delivery Phases
- **Phase 0 — Lock Blueprint:** `SPEC.md`, `module.schema.json`, `theme.schema.json` v1.1.
- **Phase 1 — Module Contract v1 & 3-Layer DB Foundation:** `DatabaseRegistry`, per-module `Migrator`, `EventBus`/outbox, `ModuleLoader`, refactor `cms` to run 100% through `module.json`.
- **Phase 2 — Theme Contract v1.1 & Update Boundary:** In-place theme updates, dry-run preview-before-activate, composable landing/category layouts, `DeployReceiver` separation for `core/` vs. site-owned `themes/` and `modules/`.
- **Phase 3 — Flagship `milagu-org` Theme (Lane B Dogfooding):** Dedicated `.pphx` platform showcase deployed via signed webhook on `Managed` `core/`.
- **Phase 4 — Category Modules:** Build `commerce`, `lms`, `billing`, and `streaming` running simultaneously on 1 DB (with optional per-module DSN split verified).
- **Phase 5 — Signed Patch & Ecosystem Distribution:** PQC `ML-DSA-65` signed update feed, 1-click Admin updater with backup/health-check/auto-rollback, optional `site/overrides/` child-theme layer.
