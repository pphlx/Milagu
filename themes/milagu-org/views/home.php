<?php declare(strict_types=1); /** @var \Milagu\Core\Contract\ViewContext $ctx */ /** @var string $blocksHtml */ ?>

<section class="mg-hero">
  <div class="mg-container">
    <div class="mg-hero-grid">
      <div>
        <span class="mg-eyebrow">PHP 8.3+ · Modular Application Platform</span>
        <h1 class="mg-h1">One clean core for every web app you ship.</h1>
        <p class="mg-lead">
          Build publishing sites, online stores, learning platforms, billing portals, and streaming libraries on one fast, agent-ready PHP platform — with zero Node.js server and zero fragile plugins.
        </p>
        <div class="mg-hero-cta">
          <a class="mg-btn mg-btn-primary" href="/docs">Get Started &rarr;</a>
          <?php if (!str_contains(strtolower((string) ($ctx->site['url'] ?? '')), 'try.milagu.org')): ?>
            <a class="mg-btn mg-btn-highlight" href="https://try.milagu.org/" target="_blank" rel="noopener noreferrer">Try Live &#8599;</a>
          <?php endif; ?>
          <a class="mg-btn mg-btn-secondary" href="https://github.com/pphlx/Milagu" target="_blank" rel="noopener noreferrer">View on GitHub</a>
        </div>
        <div class="mg-hero-meta">
          <span><i class="mg-dot-ok" aria-hidden="true"></i> Shared hosting to Docker &amp; Traefik</span>
          <span><i class="mg-dot-ok" aria-hidden="true"></i> PQC-signed Managed Core</span>
          <span><i class="mg-dot-ok" aria-hidden="true"></i> MySQL · PostgreSQL · SQLite</span>
        </div>
      </div>

      <div class="mg-console" aria-label="Milagu architecture stack">
        <div class="mg-console-bar">
          <span class="mg-window-dots" aria-hidden="true"><i></i><i></i><i></i></span>
          <span>milagu.org · runtime stack</span>
        </div>
        <div class="mg-console-body">
          <div class="mg-layer-row">
            <span class="mg-layer-name">core/</span>
            <span class="mg-layer-desc">Auth, RBAC, EventBus, Deploy, PQC</span>
            <span class="mg-chip mg-chip-emerald">Managed</span>
          </div>
          <div class="mg-layer-row">
            <span class="mg-layer-name">modules/cms</span>
            <span class="mg-layer-desc">Pages, posts, menus, SEO, cache</span>
            <span class="mg-chip mg-chip-emerald">v1.0 Live</span>
          </div>
          <div class="mg-layer-row">
            <span class="mg-layer-name">modules/*</span>
            <span class="mg-layer-desc">Commerce, LMS, Billing, Streaming</span>
            <span class="mg-chip mg-chip-emerald">v1.0 Live</span>
          </div>
          <div class="mg-layer-row">
            <span class="mg-layer-name">themes/*</span>
            <span class="mg-layer-desc">Zero SQL · swappable Contract v1.1</span>
            <span class="mg-chip mg-chip-slate">Custom OK</span>
          </div>
          <div class="mg-layer-row">
            <span class="mg-layer-name">site/</span>
            <span class="mg-layer-desc">.env, uploads, backups, overrides</span>
            <span class="mg-chip mg-chip-slate">Isolated</span>
          </div>
        </div>
      </div>
    </div>
  </div>
</section>

<div class="mg-strip">
  <div class="mg-container">
    <div class="mg-strip-inner">
      <span class="mg-strip-label">Runs Everywhere PHP Runs</span>
      <div class="mg-strip-items">
        <span>DirectAdmin &amp; cPanel</span>
        <span>Nginx + PHP-FPM</span>
        <span>Docker Compose</span>
        <span>Traefik v3 (Auto HTTPS)</span>
        <span>MySQL 8.4 · MariaDB · PostgreSQL 16</span>
      </div>
    </div>
  </div>
</div>

<section class="mg-section mg-section-muted" id="categories">
  <div class="mg-container">
    <span class="mg-eyebrow">One Platform · Five App Categories</span>
    <h2 class="mg-h2">Run one category — or run all five together.</h2>
    <p class="mg-lead">
      Every capability lives in an isolated Contract v1 module with its own table prefix, migrations, permissions, and Agent MCP tools. No plugin soup, no conflicting updates.
    </p>

    <div class="mg-tabs" role="tablist" aria-label="Application categories">
      <button class="mg-tab is-active" type="button" role="tab" aria-selected="true" data-mg-tab="cms">CMS &amp; Publishing</button>
      <button class="mg-tab" type="button" role="tab" aria-selected="false" data-mg-tab="commerce">Commerce &amp; Shop</button>
      <button class="mg-tab" type="button" role="tab" aria-selected="false" data-mg-tab="lms">LMS &amp; Courses</button>
      <button class="mg-tab" type="button" role="tab" aria-selected="false" data-mg-tab="billing">Billing &amp; Client Portal</button>
      <button class="mg-tab" type="button" role="tab" aria-selected="false" data-mg-tab="streaming">Video Streaming</button>
    </div>

    <div class="mg-tab-panel is-active" data-mg-panel="cms" role="tabpanel">
      <div>
        <span class="mg-badge-live">Live in v1.0</span>
        <h3 class="mg-h2" style="margin-top:0;font-size:1.75rem">CMS, docs, and editorial publishing</h3>
        <p style="margin:0;color:var(--mg-ink-soft)">
          Pages, posts, revision history, drag-and-drop menus, media library, full-text search, SEO metadata, and 2-level static HTML caching designed to stay fast past 500k+ pages.
        </p>
        <ul class="mg-list">
          <li>Markdown + JSON Schema validated blocks</li>
          <li>Instant theme switching with zero DB migrations</li>
          <li>Full Agent REST/MCP parity for content, SEO, menus &amp; media</li>
        </ul>
      </div>
      <div class="mg-code-card">
        <div class="mg-code-head">
          <span>modules/cms/module.json</span>
          <button class="mg-copy-btn" type="button" data-mg-copy="cms_">Copy prefix</button>
        </div>
        <pre><code>{
  "slug": "cms",
  "category": "cms",
  "origin": "official",
  "database": {
    "tablePrefix": "cms_",
    "envDsnKey": "DB_CMS_DSN"
  },
  "events": {
    "emits": ["cms.content.published", "cms.theme.switched"]
  }
}</code></pre>
      </div>
    </div>

    <div class="mg-tab-panel" data-mg-panel="commerce" role="tabpanel">
      <div>
        <span class="mg-badge-live">Live in v1.0</span>
        <h3 class="mg-h2" style="margin-top:0;font-size:1.75rem">Merchants, products, cart &amp; orders</h3>
        <p style="margin:0;color:var(--mg-ink-soft)">
          Sell digital or physical goods directly alongside your blog, courses, or client portal — without bolting on heavy third-party store plugins that degrade every request.
        </p>
        <ul class="mg-list">
          <li>Catalog, variants, inventory, cart, checkout &amp; order tracking</li>
          <li>Tax, shipping &amp; pluggable payment gateway adapters</li>
          <li>Emits <code>commerce.order.paid</code> over the Core EventBus</li>
        </ul>
      </div>
      <div class="mg-code-card">
        <div class="mg-code-head">
          <span>events · zero cross-module SQL</span>
        </div>
        <pre><code>commerce.order.paid
  ├─► billing: issue receipt &amp; invoice
  ├─► lms: unlock bundled course access
  └─► streaming: grant media entitlement

// Works identically on 1 DB or split DBs</code></pre>
      </div>
    </div>

    <div class="mg-tab-panel" data-mg-panel="lms" role="tabpanel">
      <div>
        <span class="mg-badge-live">Live in v1.0</span>
        <h3 class="mg-h2" style="margin-top:0;font-size:1.75rem">Courses, cohorts, quizzes &amp; certificates</h3>
        <p style="margin:0;color:var(--mg-ink-soft)">
          Run a full academy or paid training site inside the same Milagu installation that hosts your marketing pages, blog, and video delivery.
        </p>
        <ul class="mg-list">
          <li>Courses, sections, lessons, enrollments &amp; progress tracking</li>
          <li>Listens to <code>billing.invoice.paid</code> for instant enrollment</li>
          <li>Dedicated <code>course</code> &amp; <code>lesson</code> Contract v1.1 theme slots</li>
        </ul>
      </div>
      <div class="mg-code-card">
        <div class="mg-code-head">
          <span>modules/lms · isolated schema</span>
        </div>
        <pre><code>Prefix:     lms_
PG Schema:  lms.*
Override:   DB_LMS_DSN (optional)
Theme Slot: layouts.course, layouts.lesson</code></pre>
      </div>
    </div>

    <div class="mg-tab-panel" data-mg-panel="billing" role="tabpanel">
      <div>
        <span class="mg-badge-live">Live in v1.0</span>
        <h3 class="mg-h2" style="margin-top:0;font-size:1.75rem">Subscriptions, invoices, tickets &amp; provisioning</h3>
        <p style="margin:0;color:var(--mg-ink-soft)">
          A clean, modern replacement for legacy hosting/SaaS billing panels — with strict RBAC, audit logs, and optional dedicated database isolation for compliance.
        </p>
        <ul class="mg-list">
          <li>Clients, plans, recurring billing cron &amp; invoice PDFs</li>
          <li>Support tickets &amp; provisioning webhook hooks</li>
          <li>Optional <code>DB_BILLING_DSN</code> dedicated server split</li>
        </ul>
      </div>
      <div class="mg-code-card">
        <div class="mg-code-head">
          <span>site/.env · optional compliance split</span>
        </div>
        <pre><code>DB_DSN=mysql:host=localhost;dbname=my_site
# Split billing onto its own server anytime:
DB_BILLING_DSN=mysql:host=billing-db;dbname=billing</code></pre>
      </div>
    </div>

    <div class="mg-tab-panel" data-mg-panel="streaming" role="tabpanel">
      <div>
        <span class="mg-badge-live">Live in v1.0</span>
        <h3 class="mg-h2" style="margin-top:0;font-size:1.75rem">Video &amp; audio streaming with signed paywalls</h3>
        <p style="margin:0;color:var(--mg-ink-soft)">
          Milagu runs the catalog, access control, paywalls, and expiring signed playback URLs — offloading heavy transcoding and egress natively to object storage and HLS CDNs.
        </p>
        <ul class="mg-list">
          <li>Channels, series, playlists &amp; subscriber entitlements</li>
          <li>Native adapters for S3, R2, Bunny &amp; Cloudflare Stream</li>
          <li>No FFmpeg bloat or runaway egress on shared hosting</li>
        </ul>
      </div>
      <div class="mg-code-card">
        <div class="mg-code-head">
          <span>modules/streaming · playback flow</span>
        </div>
        <pre><code>1. User requests /watch/{slug}
2. Core checks Auth + entitlement grant
3. Module signs short-lived HLS CDN URL
4. Video streams straight from edge CDN</code></pre>
      </div>
    </div>
  </div>
</section>

<section class="mg-section mg-section-dark" id="agents">
  <div class="mg-container">
    <span class="mg-eyebrow">Agent-First Architecture</span>
    <h2 class="mg-h2">Give AI agents real power — without risking your server.</h2>
    <p class="mg-lead">
      Every site separates live operational edits from full design and code changes so agents can work freely while your Managed Core stays patch-safe.
    </p>

    <div class="mg-grid-2">
      <div class="mg-card-dark">
        <span class="mg-card-num">LANE A · HTTP REST + MCP</span>
        <h3 class="mg-h3" style="color:#ffffff">Live Content, Menus, SEO &amp; Ops</h3>
        <p>
          Connect Claude, GPT, Gemini, Cursor, or any CLI via <code>/.well-known/milagu-mcp.json</code>. Draft pages, edit SEO, arrange menus, upload media, update tokens, and manage module records with scoped bearer keys, signed previews, and 1-click rollback.
        </p>
        <p style="margin-top:14px;font-family:var(--mg-mono);font-size:12px;color:#6ee7b7">
          Zero remote PHP writes &rarr; zero RCE surface
        </p>
      </div>

      <div class="mg-card-dark">
        <span class="mg-card-num">LANE B · GIT + PPHLX CI + SIGNED DEPLOY</span>
        <h3 class="mg-h3" style="color:#ffffff">Full Site Design &amp; Custom Modules</h3>
        <p>
          Want a completely bespoke storefront, landing page, or domain workflow? Agents build inside <code>themes/&lt;slug&gt;/</code> and <code>modules/&lt;slug&gt;/</code>, compile ahead-of-time via CI, and ship via signed HTTPS webhook to <code>/_milagu/deploy</code>.
        </p>
        <p style="margin-top:14px;font-family:var(--mg-mono);font-size:12px;color:#fdba74">
          Never touches core/ &rarr; every security patch still lands
        </p>
      </div>
    </div>
  </div>
</section>

<section class="mg-section" id="isolation">
  <div class="mg-container">
    <span class="mg-eyebrow">Built for Production Scale</span>
    <h2 class="mg-h2">Simple on day one. Isolated at any scale.</h2>
    <p class="mg-lead">
      Start with a single MySQL database on affordable shared hosting. Grow into multi-module, multi-database clusters without rewriting your application.
    </p>

    <div class="mg-grid-3">
      <div class="mg-card">
        <span class="mg-card-num">01 · MANAGED CORE</span>
        <h3 class="mg-h3">PQC-Signed Patch Updates</h3>
        <p>Core releases verify NIST FIPS 204 ML-DSA-65 manifest signatures. Custom themes and modules stay preserved across every security patch deploy.</p>
      </div>

      <div class="mg-card">
        <span class="mg-card-num">02 · 3-LAYER DB ISOLATION</span>
        <h3 class="mg-h3">1 DB Default, Split When Needed</h3>
        <p>Strict prefixes and per-module migration tracks keep data clean on 1 DB. Add <code>DB_BILLING_DSN</code> in <code>.env</code> anytime to isolate heavy workloads.</p>
      </div>

      <div class="mg-card">
        <span class="mg-card-num">03 · ATOMIC DEPLOYS</span>
        <h3 class="mg-h3">Zero-cPanel Webhook &amp; Rollback</h3>
        <p>Push to GitHub, run pre-flight migrations safely before swapping <code>active.php</code>, flush cache automatically, and roll back in one click.</p>
      </div>

      <div class="mg-card">
        <span class="mg-card-num">04 · CONTRACT V1.1 THEMES</span>
        <h3 class="mg-h3">Zero SQL, Preview Before Switch</h3>
        <p>Themes validate compatibility with active modules, support in-place updates with auto-rollback, and switch with zero database migrations.</p>
      </div>

      <div class="mg-card">
        <span class="mg-card-num">05 · ZERO NODE RUNTIME</span>
        <h3 class="mg-h3">Ahead-of-Time Compiled UI</h3>
        <p>PPHLX compiles Admin views ahead of time into lean PHP with strict CSP (<code>script-src 'self'</code>), Argon2id auth, and hardened security headers.</p>
      </div>

      <div class="mg-card">
        <span class="mg-card-num">06 · PORTABLE OWNERSHIP</span>
        <h3 class="mg-h3">Export &amp; Move Anytime</h3>
        <p>Full checksum-verified backup archives package your content, data, and media cleanly. Move from shared hosting to Docker or VPS in minutes.</p>
      </div>
    </div>
  </div>
</section>

<section class="mg-section mg-section-muted" style="padding:64px 0">
  <div class="mg-container">
    <div class="mg-cta-band">
      <div>
        <h2>Ready to build on a cleaner PHP core?</h2>
        <p>Deploy Milagu v1.0 on shared hosting, Docker, Traefik v3, or Nginx + PHP-FPM in under five minutes.</p>
      </div>
      <div style="display:flex;flex-wrap:wrap;gap:12px">
        <a class="mg-btn mg-btn-highlight" href="/docs">Read Quick Start &rarr;</a>
        <?php if (!str_contains(strtolower((string) ($ctx->site['url'] ?? '')), 'try.milagu.org')): ?>
          <a class="mg-btn mg-btn-primary" href="https://try.milagu.org/" target="_blank" rel="noopener noreferrer">Try Live Sandbox &#8599;</a>
        <?php endif; ?>
        <a class="mg-btn mg-btn-secondary" href="/security">Security Architecture</a>
      </div>
    </div>
  </div>
</section>
