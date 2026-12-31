<!doctype html>
<html lang="en">
<head>
  <meta charset="utf-8">
  <meta name="viewport" content="width=device-width,initial-scale=1">
  <title><?php echo htmlspecialchars($pageTitle ?? 'Admin — Milagu', ENT_QUOTES, 'UTF-8'); ?></title>
  <link rel="stylesheet" href="/admin-assets/admin.css">
  
</head>
<body>
  <div class="mlg-shell">
    <aside class="mlg-sidebar">
      <a class="mlg-brand" href="/admin">
        <span class="mlg-mark" aria-hidden="true">
  <svg width="24" height="24" viewBox="0 0 24 24" fill="none">
    <rect width="24" height="24" rx="7" fill="url(#mlgGrad)"/>
    <circle cx="12" cy="12" r="4.5" fill="#082f49" fill-opacity="0.35"/>
    <circle cx="12" cy="12" r="3" fill="#ffffff"/>
    <circle cx="10.8" cy="10.8" r="1" fill="#7dd3fc"/>
    <defs>
      <linearGradient id="mlgGrad" x1="0" y1="0" x2="24" y2="24" gradientUnits="userSpaceOnUse">
        <stop stop-color="#38bdf8"/>
        <stop offset="1" stop-color="#0284c7"/>
      </linearGradient>
    </defs>
  </svg>
</span>

        <span>Milagu</span>
        <span class="mlg-brand-sub">v1.0</span>
      </a>

      <div class="mlg-nav-groups">
        <div class="mlg-nav-group">
          <div class="mlg-nav-label">Overview</div>
          <a class="mlg-nav-item <?php echo ($activeNav ?? '') === 'dashboard' ? 'active' : ''; ?>" href="/admin">
            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><rect x="3" y="3" width="7" height="9" rx="1.5"/><rect x="14" y="3" width="7" height="5" rx="1.5"/><rect x="14" y="12" width="7" height="9" rx="1.5"/><rect x="3" y="16" width="7" height="5" rx="1.5"/></svg>
            <span>Dashboard</span>
          </a>
        </div>

        <div class="mlg-nav-group">
          <div class="mlg-nav-label">Content</div>
          <a class="mlg-nav-item <?php echo ($activeNav ?? '') === 'content' ? 'active' : ''; ?>" href="/admin/content">
            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M14 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V8z"/><polyline points="14 2 14 8 20 8"/><line x1="16" y1="13" x2="8" y2="13"/><line x1="16" y1="17" x2="8" y2="17"/></svg>
            <span>Content</span>
          </a>
          <a class="mlg-nav-item <?php echo ($activeNav ?? '') === 'menus' ? 'active' : ''; ?>" href="/admin/menus">
            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><line x1="4" y1="6" x2="20" y2="6"/><line x1="4" y1="12" x2="14" y2="12"/><line x1="4" y1="18" x2="18" y2="18"/></svg>
            <span>Menus</span>
          </a>
          <a class="mlg-nav-item <?php echo ($activeNav ?? '') === 'media' ? 'active' : ''; ?>" href="/admin/media">
            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><rect x="3" y="3" width="18" height="18" rx="2"/><circle cx="9" cy="9" r="2"/><path d="m21 15-3.086-3.086a2 2 0 0 0-2.828 0L6 21"/></svg>
            <span>Media</span>
          </a>
        </div>

        <div class="mlg-nav-group">
          <div class="mlg-nav-label">Platform</div>
          <a class="mlg-nav-item <?php echo ($activeNav ?? '') === 'themes' ? 'active' : ''; ?>" href="/admin/themes">
            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><circle cx="13.5" cy="6.5" r=".5" fill="currentColor"/><circle cx="17.5" cy="10.5" r=".5" fill="currentColor"/><circle cx="8.5" cy="7.5" r=".5" fill="currentColor"/><circle cx="6.5" cy="12.5" r=".5" fill="currentColor"/><path d="M12 2C6.5 2 2 6.5 2 12s4.5 10 10 10c.926 0 1.648-.746 1.648-1.688 0-.437-.18-.835-.437-1.125-.29-.289-.438-.652-.438-1.125a1.64 1.64 0 0 1 1.668-1.668h1.996c3.051 0 5.555-2.503 5.555-5.554C21.965 6.012 17.461 2 12 2z"/></svg>
            <span>Themes</span>
          </a>
          <a class="mlg-nav-item <?php echo ($activeNav ?? '') === 'releases' ? 'active' : ''; ?>" href="/admin/releases">
            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><line x1="6" y1="3" x2="6" y2="15"/><circle cx="18" cy="6" r="3"/><circle cx="6" cy="18" r="3"/><path d="M18 9a9 9 0 0 1-9 9"/></svg>
            <span>Releases</span>
          </a>
          <a class="mlg-nav-item <?php echo ($activeNav ?? '') === 'agents' ? 'active' : ''; ?>" href="/admin/agents">
            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M12 8V4H8"/><rect width="16" height="12" x="4" y="8" rx="2"/><path d="M2 14h2"/><path d="M20 14h2"/><path d="M15 13v2"/><path d="M9 13v2"/></svg>
            <span>Agents</span>
          </a>
          <a class="mlg-nav-item <?php echo ($activeNav ?? '') === 'users' ? 'active' : ''; ?>" href="/admin/users">
            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M16 21v-2a4 4 0 0 0-4-4H6a4 4 0 0 0-4 4v2"/><circle cx="9" cy="7" r="4"/><path d="M22 21v-2a4 4 0 0 0-3-3.87"/><path d="M16 3.13a4 4 0 0 1 0 7.75"/></svg>
            <span>Users</span>
          </a>
          <a class="mlg-nav-item <?php echo ($activeNav ?? '') === 'settings' ? 'active' : ''; ?>" href="/admin/settings">
            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><circle cx="12" cy="12" r="3"/><path d="M19.4 15a1.65 1.65 0 0 0 .33 1.82l.06.06a2 2 0 0 1-2.83 2.83l-.06-.06a1.65 1.65 0 0 0-1.82-.33 1.65 1.65 0 0 0-1 1.51V21a2 2 0 0 1-4 0v-.09A1.65 1.65 0 0 0 9 19.4a1.65 1.65 0 0 0-1.82.33l-.06.06a2 2 0 0 1-2.83-2.83l.06-.06a1.65 1.65 0 0 0 .33-1.82 1.65 1.65 0 0 0-1.51-1H3a2 2 0 0 1 0-4h.09A1.65 1.65 0 0 0 4.6 9a1.65 1.65 0 0 0-.33-1.82l-.06-.06a2 2 0 0 1 2.83-2.83l.06.06a1.65 1.65 0 0 0 1.82.33H9a1.65 1.65 0 0 0 1-1.51V3a2 2 0 0 1 4 0v.09a1.65 1.65 0 0 0 1 1.51 1.65 1.65 0 0 0 1.82-.33l.06-.06a2 2 0 0 1 2.83 2.83l-.06.06a1.65 1.65 0 0 0-.33 1.82V9a1.65 1.65 0 0 0 1.51 1H21a2 2 0 0 1 0 4h-.09a1.65 1.65 0 0 0-1.51 1z"/></svg>
            <span>Settings</span>
          </a>
        </div>
      </div>

      <div class="mlg-sidebar-footer">
        <div class="mlg-user-card">
          <div class="mlg-avatar"><?php echo htmlspecialchars(strtoupper(substr((string)($user['name'] ?? $user['email'] ?? 'A'), 0, 1)), ENT_QUOTES, 'UTF-8'); ?></div>
          <div class="mlg-user-meta">
            <div class="mlg-user-name"><?php echo htmlspecialchars((string)($user['name'] ?? 'Admin'), ENT_QUOTES, 'UTF-8'); ?></div>
            <div class="mlg-user-email"><?php echo htmlspecialchars((string)($user['email'] ?? ''), ENT_QUOTES, 'UTF-8'); ?></div>
          </div>
        </div>
        <div class="mlg-footer-actions">
          <a href="/" target="_blank" rel="noopener">View Site &nearr;</a>
          <form method="post" action="/admin/logout" style="flex:1;display:flex">
            <input type="hidden" name="_csrf" value="<?php echo htmlspecialchars((string)$csrf, ENT_QUOTES, 'UTF-8'); ?>">
            <button type="submit">Sign Out</button>
          </form>
        </div>
      </div>
    </aside>

    <div class="mlg-main-col">
      <header class="mlg-topbar">
        <div class="mlg-breadcrumb">
          <span class="mlg-breadcrumb-root">Milagu</span>
          <span class="mlg-breadcrumb-sep">/</span>
          <span class="mlg-breadcrumb-cur"><?php echo htmlspecialchars((string)($crumb ?? 'Dashboard'), ENT_QUOTES, 'UTF-8'); ?></span>
        </div>
        <div class="mlg-topbar-right">
          <span class="mlg-badge emerald">PHP <?php echo htmlspecialchars(PHP_VERSION, ENT_QUOTES, 'UTF-8'); ?></span>
          <a class="mlg-btn mlg-btn-secondary mlg-btn-sm" href="/" target="_blank" rel="noopener">Live Site &nearr;</a>
        </div>
      </header>
      <main class="mlg-content">
        <?php if (!empty($flash) && is_array($flash)): ?>
          <div class="mlg-flash <?php echo htmlspecialchars((string)($flash['type'] ?? 'info'), ENT_QUOTES, 'UTF-8'); ?>" role="status">
            <span><?php echo htmlspecialchars((string)($flash['message'] ?? ''), ENT_QUOTES, 'UTF-8'); ?></span>
            <button class="mlg-flash-close" type="button" onclick="this.parentElement.remove()" aria-label="Dismiss">&times;</button>
          </div>
        <?php endif; ?>
        
  <div class="mlg-page-head">
    <div>
      <h1 class="mlg-page-title">Dashboard</h1>
      <p class="mlg-page-desc">System health, active theme, deployments, and recent activity.</p>
    </div>
    <a class="mlg-btn mlg-btn-primary" href="/admin/content">
      <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round"><line x1="12" y1="5" x2="12" y2="19"/><line x1="5" y1="12" x2="19" y2="12"/></svg>
      <span>New Draft</span>
    </a>
  </div>

  <div class="mlg-kpi-grid">
    <div class="mlg-card mlg-kpi">
      <div class="mlg-kpi-head">
        <span class="mlg-kpi-label">PHP Security</span>
        <span class="mlg-icon-tile <?php echo !empty($phpCheck['ok']) ? 'emerald' : 'amber'; ?>">
          <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M12 22s8-4 8-10V5l-8-3-8 3v7c0 6 8 10 8 10z"/><path d="m9 12 2 2 4-4"/></svg>
        </span>
      </div>
      <div class="mlg-kpi-value">
        <span><?php echo htmlspecialchars((string)($phpCheck['current'] ?? PHP_VERSION), ENT_QUOTES, 'UTF-8'); ?></span>
        <span class="mlg-badge <?php echo !empty($phpCheck['ok']) ? 'emerald' : 'amber'; ?>"><?php echo !empty($phpCheck['ok']) ? 'Patched' : 'Check'; ?></span>
      </div>
      <div class="mlg-kpi-foot"><?php echo htmlspecialchars((string)($phpCheck['message'] ?? ''), ENT_QUOTES, 'UTF-8'); ?></div>
    </div>

    <div class="mlg-card mlg-kpi">
      <div class="mlg-kpi-head">
        <span class="mlg-kpi-label">Core Mode</span>
        <span class="mlg-icon-tile <?php echo ($integrity['mode'] ?? '') === 'managed' ? 'emerald' : 'amber'; ?>">
          <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><rect x="3" y="11" width="18" height="11" rx="2"/><path d="M7 11V7a5 5 0 0 1 10 0v4"/></svg>
        </span>
      </div>
      <div class="mlg-kpi-value">
        <span class="mlg-badge <?php echo ($integrity['mode'] ?? '') === 'managed' ? 'emerald' : 'amber'; ?>">
          <?php echo ($integrity['mode'] ?? '') === 'managed' ? 'Managed' : 'Ejected'; ?>
        </span>
      </div>
      <div class="mlg-kpi-foot"><?php echo htmlspecialchars((string)($integrity['message'] ?? ''), ENT_QUOTES, 'UTF-8'); ?></div>
    </div>

    <div class="mlg-card mlg-kpi">
      <div class="mlg-kpi-head">
        <span class="mlg-kpi-label">Active Theme</span>
        <span class="mlg-icon-tile sky">
          <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><circle cx="13.5" cy="6.5" r=".5" fill="currentColor"/><circle cx="17.5" cy="10.5" r=".5" fill="currentColor"/><path d="M12 2C6.5 2 2 6.5 2 12s4.5 10 10 10c.9 0 1.6-.7 1.6-1.7 0-.4-.2-.8-.4-1.1-.3-.3-.4-.7-.4-1.1a1.6 1.6 0 0 1 1.7-1.7h2c3 0 5.5-2.5 5.5-5.6C22 6 17.5 2 12 2z"/></svg>
        </span>
      </div>
      <div class="mlg-kpi-value"><?php echo htmlspecialchars(ucfirst((string)$activeTheme), ENT_QUOTES, 'UTF-8'); ?></div>
      <a class="mlg-kpi-link" href="/admin/themes">Switch theme &rarr;</a>
    </div>

    <div class="mlg-card mlg-kpi">
      <div class="mlg-kpi-head">
        <span class="mlg-kpi-label">Active Release</span>
        <span class="mlg-icon-tile">
          <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><line x1="6" y1="3" x2="6" y2="15"/><circle cx="18" cy="6" r="3"/><circle cx="6" cy="18" r="3"/><path d="M18 9a9 9 0 0 1-9 9"/></svg>
        </span>
      </div>
      <div class="mlg-kpi-value" style="font-size:16px"><?php echo $activeRelease !== null ? htmlspecialchars((string)$activeRelease, ENT_QUOTES, 'UTF-8') : 'Direct checkout'; ?></div>
      <div class="mlg-kpi-foot">Stored releases: <?php echo count($releases ?? []); ?> &middot; <a href="/admin/releases">Manage &rarr;</a></div>
    </div>
  </div>

  <div class="mlg-card">
    <div class="mlg-card-head">
      <div>
        <h2 class="mlg-card-title">Portable Export &amp; Migrate</h2>
        <p class="mlg-card-sub">Export clean Markdown, media, and settings — or verify &amp; import a migration bundle.</p>
      </div>
    </div>
    <div class="mlg-grid-2">
      <div class="mlg-export-box">
        <div>
          <div style="font-weight:600;margin-bottom:4px">Export Site Archive</div>
          <div class="mlg-muted">Includes <code class="inline">content/*.md</code>, <code class="inline">data/cms.json</code>, <code class="inline">media/</code>, and SHA-256 <code class="inline">manifest.json</code>.</div>
        </div>
        <form method="post" action="/admin/export">
          <input type="hidden" name="_csrf" value="<?php echo htmlspecialchars((string)$csrf, ENT_QUOTES, 'UTF-8'); ?>">
          <button class="mlg-btn mlg-btn-primary" type="submit">
            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M21 15v4a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2v-4"/><polyline points="7 10 12 15 17 10"/><line x1="12" y1="15" x2="12" y2="3"/></svg>
            <span>Download Site Export (.zip)</span>
          </button>
        </form>
      </div>

      <form class="mlg-export-box" method="post" action="/admin/import" enctype="multipart/form-data">
        <input type="hidden" name="_csrf" value="<?php echo htmlspecialchars((string)$csrf, ENT_QUOTES, 'UTF-8'); ?>">
        <div>
          <div style="font-weight:600;margin-bottom:4px">Import &amp; Verify Bundle</div>
          <div class="mlg-muted">Validates every SHA-256 checksum before restoring any content or media.</div>
        </div>
        <div class="mlg-dropzone">
          <input type="file" name="export_zip" accept=".zip" required>
          <button class="mlg-btn mlg-btn-secondary mlg-btn-sm" type="submit">Import</button>
        </div>
      </form>
    </div>
  </div>

  <div class="mlg-card">
    <div class="mlg-card-head">
      <div>
        <h2 class="mlg-card-title">Recent Audit Log</h2>
        <p class="mlg-card-sub">Every auth, content, theme, deploy, and AI agent mutation.</p>
      </div>
      <span class="mlg-badge plain slate"><?php echo count($recentAudit ?? []); ?> events</span>
    </div>
    <div class="mlg-table-wrap">
      <table class="mlg-table">
        <thead>
          <tr><th>Time</th><th>Actor</th><th>Action</th><th>Target</th></tr>
        </thead>
        <tbody>
          <?php if (empty($recentAudit)): ?>
            <tr><td colspan="4" class="mlg-empty">No events recorded yet.</td></tr>
          <?php else: ?>
            <?php foreach ($recentAudit as $entry): ?>
              <tr>
                <td class="mono mlg-muted"><?php echo htmlspecialchars(gmdate('Y-m-d H:i:s', strtotime((string)($entry['ts'] ?? 'now')) ?: time()) . ' UTC', ENT_QUOTES, 'UTF-8'); ?></td>
                <td class="mlg-table-primary"><?php echo htmlspecialchars((string)($entry['actor'] ?? ''), ENT_QUOTES, 'UTF-8'); ?></td>
                <td><code class="inline"><?php echo htmlspecialchars((string)($entry['action'] ?? ''), ENT_QUOTES, 'UTF-8'); ?></code></td>
                <td><?php echo !empty($entry['target']) ? '<span class="mlg-badge plain sky">' . htmlspecialchars((string)$entry['target'], ENT_QUOTES, 'UTF-8') . '</span>' : '<span class="mlg-muted">&mdash;</span>'; ?></td>
              </tr>
            <?php endforeach; ?>
          <?php endif; ?>
        </tbody>
      </table>
    </div>
  </div>

      </main>
    </div>
  </div>
  <script src="/assets/js/bundle.js"></script>
</body>
</html>

