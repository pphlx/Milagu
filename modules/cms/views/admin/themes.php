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
      <h1 class="mlg-page-title">Themes</h1>
      <p class="mlg-page-desc">Zero-breakage Contract v1 themes. Preview or swap instantly with zero content loss.</p>
    </div>
  </div>

  <div class="mlg-grid-3" style="margin-bottom:20px">
    <?php foreach (($themes ?? []) as $t): ?>
      <div class="mlg-card mlg-theme-card">
        <div class="mlg-theme-swatch" style="background:<?php echo ($t['slug'] ?? '') === 'minimal' ? '#090d16' : '#fafaf9'; ?>;color:<?php echo ($t['slug'] ?? '') === 'minimal' ? '#e2e8f0' : '#1c1917'; ?>">
          <div class="mlg-swatch-bar" style="background:<?php echo ($t['slug'] ?? '') === 'minimal' ? '#38bdf8' : '#b45309'; ?>"></div>
          <div class="mlg-swatch-lines">
            <span class="mlg-swatch-line" style="width:30%"></span>
            <span class="mlg-swatch-line" style="width:45%"></span>
            <span class="mlg-swatch-line" style="width:18%"></span>
          </div>
        </div>
        <div>
          <div style="display:flex;align-items:center;justify-content:space-between;gap:8px">
            <h3 style="margin:0;font-size:15px"><?php echo htmlspecialchars((string)$t['name'], ENT_QUOTES, 'UTF-8'); ?></h3>
            <span class="mlg-badge plain slate">v<?php echo htmlspecialchars((string)$t['version'], ENT_QUOTES, 'UTF-8'); ?></span>
          </div>
          <p class="mlg-muted" style="margin:6px 0 0"><?php echo htmlspecialchars((string)($t['description'] ?? ''), ENT_QUOTES, 'UTF-8'); ?></p>
        </div>
        <div class="mlg-theme-actions">
          <?php if (($t['slug'] ?? '') === $activeTheme): ?>
            <span class="mlg-badge emerald">Active</span>
          <?php else: ?>
            <form method="post" action="/admin/themes/activate" style="display:inline">
              <input type="hidden" name="_csrf" value="<?php echo htmlspecialchars((string)$csrf, ENT_QUOTES, 'UTF-8'); ?>">
              <input type="hidden" name="slug" value="<?php echo htmlspecialchars((string)$t['slug'], ENT_QUOTES, 'UTF-8'); ?>">
              <button class="mlg-btn mlg-btn-primary mlg-btn-sm" type="submit">Activate</button>
            </form>
          <?php endif; ?>
          <?php if (isset($previewUrls[$t['slug']])): ?>
            <a class="mlg-btn mlg-btn-secondary mlg-btn-sm" href="<?php echo htmlspecialchars((string)$previewUrls[$t['slug']], ENT_QUOTES, 'UTF-8'); ?>" target="_blank" rel="noopener">Preview &nearr;</a>
          <?php endif; ?>
        </div>
      </div>
    <?php endforeach; ?>
  </div>

  <div class="mlg-grid-2">
    <?php if (!empty($tokenDefs)): ?>
      <div class="mlg-card">
        <div class="mlg-card-head">
          <div>
            <h2 class="mlg-card-title">Brand Tokens</h2>
            <p class="mlg-card-sub">Live overrides for <strong><?php echo htmlspecialchars((string)$activeTheme, ENT_QUOTES, 'UTF-8'); ?></strong>.</p>
          </div>
        </div>
        <form method="post" action="/admin/themes/tokens">
          <input type="hidden" name="_csrf" value="<?php echo htmlspecialchars((string)$csrf, ENT_QUOTES, 'UTF-8'); ?>">
          <div class="mlg-grid-3" style="margin-bottom:14px">
            <?php foreach ($tokenDefs as $key => $def): ?>
              <label class="mlg-field" style="margin:0">
                <span class="mlg-field-label"><?php echo htmlspecialchars((string)($def['label'] ?? $key), ENT_QUOTES, 'UTF-8'); ?></span>
                <input class="<?php echo ($def['type'] ?? '') === 'color' ? 'mlg-color' : 'mlg-input'; ?>" type="<?php echo ($def['type'] ?? '') === 'color' ? 'color' : 'text'; ?>" name="token_<?php echo htmlspecialchars((string)$key, ENT_QUOTES, 'UTF-8'); ?>" value="<?php echo htmlspecialchars((string)($resolvedTokens[$key] ?? ($def['default'] ?? '')), ENT_QUOTES, 'UTF-8'); ?>">
              </label>
            <?php endforeach; ?>
          </div>
          <button class="mlg-btn mlg-btn-primary" type="submit">Save Tokens</button>
        </form>
      </div>
    <?php endif; ?>

    <div class="mlg-card">
      <div class="mlg-card-head">
        <div>
          <h2 class="mlg-card-title">Install Theme Pack (.zip)</h2>
          <p class="mlg-card-sub">Validates <code class="inline">theme.json</code> against Contract v1 before installing.</p>
        </div>
      </div>
      <form method="post" action="/admin/themes/upload" enctype="multipart/form-data">
        <input type="hidden" name="_csrf" value="<?php echo htmlspecialchars((string)$csrf, ENT_QUOTES, 'UTF-8'); ?>">
        <div class="mlg-dropzone">
          <input type="file" name="theme_zip" accept=".zip" required>
          <button class="mlg-btn mlg-btn-primary" type="submit">Install</button>
        </div>
      </form>
    </div>
  </div>

      </main>
    </div>
  </div>
  <script src="/assets/js/bundle.js"></script>
</body>
</html>

