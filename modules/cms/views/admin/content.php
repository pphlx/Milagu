<!doctype html>
<html lang="en">
<head>
  <meta charset="utf-8">
  <meta name="viewport" content="width=device-width,initial-scale=1">
  <title><?php echo htmlspecialchars($pageTitle ?? 'Admin — Milagu', ENT_QUOTES, 'UTF-8'); ?></title>
  <link rel="icon" type="image/svg+xml" href="/admin-assets/favicon.svg" data-active-icon="/admin-assets/favicon.svg" data-inactive-icon="/admin-assets/favicon-inactive.svg">
  <script src="/admin-assets/theme-init.js" is:inline></script>
  <script src="/favicon-sync.js" defer is:inline></script>
  <link rel="preconnect" href="https://fonts.googleapis.com">
  <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
  <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700&display=swap" rel="stylesheet">
  <link rel="stylesheet" href="/admin-assets/admin.css">
  
</head>
<body>
  <div class="mlg-shell">
    <aside class="mlg-sidebar">
      <a class="mlg-brand" href="/admin">
        <span class="mlg-mark" aria-hidden="true" style="display:inline-flex">
  <svg width="24" height="24" viewBox="0 0 24 24" fill="none">
    <rect width="24" height="24" rx="6" fill="var(--primary)"/>
    <circle cx="12" cy="12" r="4.2" fill="var(--primary-ink)" fill-opacity="0.24"/>
    <circle cx="12" cy="12" r="2.6" fill="var(--primary-ink)"/>
  </svg>
</span>

        <span>Milagu</span>
        <span class="mlg-brand-sub">1.0</span>
      </a>

      <div class="mlg-nav-groups">
        <div class="mlg-nav-group">
          <div class="mlg-nav-label">Workspace</div>
          <a class="mlg-nav-item <?php echo ($activeNav ?? '') === 'dashboard' ? 'active' : ''; ?>" href="/admin">
            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.9" stroke-linecap="round" stroke-linejoin="round"><path d="m3 9 9-7 9 7v11a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2z"/><polyline points="9 22 9 12 15 12 15 22"/></svg>
            <span>Dashboard</span>
          </a>
        </div>

        <div class="mlg-nav-group">
          <div class="mlg-nav-label">Publishing</div>
          <a class="mlg-nav-item <?php echo ($activeNav ?? '') === 'content' ? 'active' : ''; ?>" href="/admin/content">
            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.9" stroke-linecap="round" stroke-linejoin="round"><path d="M14 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V8z"/><polyline points="14 2 14 8 20 8"/><line x1="16" y1="13" x2="8" y2="13"/><line x1="16" y1="17" x2="8" y2="17"/></svg>
            <span>Content</span>
          </a>
          <a class="mlg-nav-item <?php echo ($activeNav ?? '') === 'media' ? 'active' : ''; ?>" href="/admin/media">
            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.9" stroke-linecap="round" stroke-linejoin="round"><rect x="3" y="3" width="18" height="18" rx="2"/><circle cx="9" cy="9" r="2"/><path d="m21 15-3.086-3.086a2 2 0 0 0-2.828 0L6 21"/></svg>
            <span>Media</span>
          </a>
          <a class="mlg-nav-item <?php echo ($activeNav ?? '') === 'menus' ? 'active' : ''; ?>" href="/admin/menus">
            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.9" stroke-linecap="round" stroke-linejoin="round"><line x1="4" y1="6" x2="20" y2="6"/><line x1="4" y1="12" x2="14" y2="12"/><line x1="4" y1="18" x2="18" y2="18"/></svg>
            <span>Navigation</span>
          </a>
          <a class="mlg-nav-item <?php echo ($activeNav ?? '') === 'themes' ? 'active' : ''; ?>" href="/admin/themes">
            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.9" stroke-linecap="round" stroke-linejoin="round"><circle cx="13.5" cy="6.5" r=".5" fill="currentColor"/><circle cx="17.5" cy="10.5" r=".5" fill="currentColor"/><circle cx="8.5" cy="7.5" r=".5" fill="currentColor"/><circle cx="6.5" cy="12.5" r=".5" fill="currentColor"/><path d="M12 2C6.5 2 2 6.5 2 12s4.5 10 10 10c.9 0 1.6-.7 1.6-1.7 0-.4-.2-.8-.4-1.1-.3-.3-.4-.7-.4-1.1a1.6 1.6 0 0 1 1.7-1.7h2c3 0 5.5-2.5 5.5-5.6C22 6 17.5 2 12 2z"/></svg>
            <span>Themes</span>
          </a>
        </div>

        <div class="mlg-nav-group">
          <div class="mlg-nav-label">Apps</div>
          <a class="mlg-nav-item" href="/admin/commerce">
            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.9" stroke-linecap="round" stroke-linejoin="round"><circle cx="9" cy="21" r="1"/><circle cx="20" cy="21" r="1"/><path d="M1 1h4l2.68 13.39a2 2 0 0 0 2 1.61h9.72a2 2 0 0 0 2-1.61L23 6H6"/></svg>
            <span>Commerce</span>
          </a>
          <a class="mlg-nav-item" href="/admin/lms">
            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.9" stroke-linecap="round" stroke-linejoin="round"><path d="M22 10v6M2 10l10-5 10 5-10 5z"/><path d="M6 12v5c3 3 9 3 12 0v-5"/></svg>
            <span>Courses (LMS)</span>
          </a>
          <a class="mlg-nav-item" href="/admin/billing">
            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.9" stroke-linecap="round" stroke-linejoin="round"><rect x="2" y="5" width="20" height="14" rx="2"/><line x1="2" y1="10" x2="22" y2="10"/></svg>
            <span>Billing</span>
          </a>
          <a class="mlg-nav-item" href="/admin/streaming">
            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.9" stroke-linecap="round" stroke-linejoin="round"><polygon points="23 7 16 12 23 17 23 7"/><rect x="1" y="5" width="15" height="14" rx="2"/></svg>
            <span>Streaming</span>
          </a>
        </div>

        <div class="mlg-nav-group">
          <div class="mlg-nav-label">Management</div>
          <a class="mlg-nav-item <?php echo ($activeNav ?? '') === 'users' ? 'active' : ''; ?>" href="/admin/users">
            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.9" stroke-linecap="round" stroke-linejoin="round"><path d="M16 21v-2a4 4 0 0 0-4-4H6a4 4 0 0 0-4 4v2"/><circle cx="9" cy="7" r="4"/><path d="M22 21v-2a4 4 0 0 0-3-3.87"/><path d="M16 3.13a4 4 0 0 1 0 7.75"/></svg>
            <span>Users</span>
          </a>
          <a class="mlg-nav-item <?php echo ($activeNav ?? '') === 'agents' ? 'active' : ''; ?>" href="/admin/agents">
            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.9" stroke-linecap="round" stroke-linejoin="round"><path d="M12 8V4H8"/><rect width="16" height="12" x="4" y="8" rx="2"/><path d="M2 14h2"/><path d="M20 14h2"/><path d="M15 13v2"/><path d="M9 13v2"/></svg>
            <span>AI Agents</span>
          </a>
          <a class="mlg-nav-item <?php echo ($activeNav ?? '') === 'releases' ? 'active' : ''; ?>" href="/admin/releases">
            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.9" stroke-linecap="round" stroke-linejoin="round"><line x1="6" y1="3" x2="6" y2="15"/><circle cx="18" cy="6" r="3"/><circle cx="6" cy="18" r="3"/><path d="M18 9a9 9 0 0 1-9 9"/></svg>
            <span>Deployments</span>
          </a>
          <a class="mlg-nav-item <?php echo ($activeNav ?? '') === 'settings' ? 'active' : ''; ?>" href="/admin/settings">
            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.9" stroke-linecap="round" stroke-linejoin="round"><circle cx="12" cy="12" r="3"/><path d="M19.4 15a1.65 1.65 0 0 0 .33 1.82l.06.06a2 2 0 0 1-2.83 2.83l-.06-.06a1.65 1.65 0 0 0-1.82-.33 1.65 1.65 0 0 0-1 1.51V21a2 2 0 0 1-4 0v-.09A1.65 1.65 0 0 0 9 19.4a1.65 1.65 0 0 0-1.82.33l-.06.06a2 2 0 0 1-2.83-2.83l.06-.06a1.65 1.65 0 0 0 .33-1.82 1.65 1.65 0 0 0-1.51-1H3a2 2 0 0 1 0-4h.09A1.65 1.65 0 0 0 4.6 9a1.65 1.65 0 0 0-.33-1.82l-.06-.06a2 2 0 0 1 2.83-2.83l.06.06a1.65 1.65 0 0 0 1.82.33H9a1.65 1.65 0 0 0 1-1.51V3a2 2 0 0 1 4 0v.09a1.65 1.65 0 0 0 1 1.51 1.65 1.65 0 0 0 1.82-.33l.06-.06a2 2 0 0 1 2.83 2.83l-.06.06a1.65 1.65 0 0 0-.33 1.82V9a1.65 1.65 0 0 0 1.51 1H21a2 2 0 0 1 0 4h-.09a1.65 1.65 0 0 0-1.51 1z"/></svg>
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
            <button type="submit">Sign out</button>
          </form>
        </div>
      </div>
    </aside>

    <div class="mlg-main-col">
      <header class="mlg-topbar">
        <div class="mlg-breadcrumb">
          <span class="mlg-breadcrumb-root">Workspace</span>
          <span class="mlg-breadcrumb-sep">/</span>
          <span class="mlg-breadcrumb-cur"><?php echo htmlspecialchars((string)($crumb ?? 'Dashboard'), ENT_QUOTES, 'UTF-8'); ?></span>
        </div>
        <div class="mlg-topbar-right">
          <button class="mlg-cmd-btn" type="button" id="mlg-cmd-open">
            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><circle cx="11" cy="11" r="8"/><path d="m21 21-4.3-4.3"/></svg>
            <span>Quick jump...</span>
            <kbd class="mlg-kbd">Ctrl K</kbd>
          </button>
          <button class="mlg-icon-btn" type="button" id="mlg-theme-toggle" title="Toggle light / dark theme" aria-label="Toggle theme">
            <svg class="mlg-icon-moon" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M21 12.79A9 9 0 1 1 11.21 3 7 7 0 0 0 21 12.79z"/></svg>
            <svg class="mlg-icon-sun" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><circle cx="12" cy="12" r="4"/><path d="M12 2v2M12 20v2M4.93 4.93l1.41 1.41M17.66 17.66l1.41 1.41M2 12h2M20 12h2M6.34 17.66l-1.41 1.41M19.07 4.93l-1.41 1.41"/></svg>
          </button>
          <a class="mlg-btn mlg-btn-secondary mlg-btn-sm" href="/" target="_blank" rel="noopener">View Site &nearr;</a>
        </div>
      </header>
      <main class="mlg-content">
        <?php if (!empty($flash) && is_array($flash)): ?>
          <div class="mlg-flash <?php echo htmlspecialchars((string)($flash['type'] ?? 'info'), ENT_QUOTES, 'UTF-8'); ?>" role="status">
            <span><?php echo htmlspecialchars((string)($flash['message'] ?? ''), ENT_QUOTES, 'UTF-8'); ?></span>
            <button class="mlg-flash-close" type="button" data-dismiss="flash" aria-label="Dismiss">&times;</button>
          </div>
        <?php endif; ?>
        
  <div class="mlg-page-head">
    <div>
      <h1 class="mlg-page-title">Content</h1>
      <p class="mlg-page-desc">Search, filter, publish, unpublish, and manage revisions.</p>
    </div>
  </div>

  <div class="mlg-card">
    <div class="mlg-card-head">
      <div>
        <h2 class="mlg-card-title">New Page or Post</h2>
        <p class="mlg-card-sub">Save as a draft revision or publish live immediately.</p>
      </div>
    </div>
    <form method="post" action="/admin/content/save">
      <input type="hidden" name="_csrf" value="<?php echo htmlspecialchars((string)$csrf, ENT_QUOTES, 'UTF-8'); ?>">
      <div class="mlg-form-row-3">
        <label class="mlg-field">
          <span class="mlg-field-label">Title</span>
          <input class="mlg-input" type="text" id="content-add-title" name="title" placeholder="Introducing Our Release" required>
        </label>
        <label class="mlg-field">
          <span class="mlg-field-label">Slug</span>
          <input class="mlg-input mono" type="text" id="content-add-slug" name="slug" placeholder="my-page" required>
        </label>
        <label class="mlg-field">
          <span class="mlg-field-label">Collection</span>
          <select class="mlg-select" name="collection">
            <option value="page">page</option>
            <option value="post">post</option>
          </select>
        </label>
      </div>
      <label class="mlg-field">
        <span class="mlg-field-label">Markdown Body</span>
        <textarea class="mlg-textarea" name="body_md" rows="4" placeholder="# Heading&#10;&#10;Write clean Markdown..."></textarea>
      </label>
      <div style="display:flex;gap:10px;flex-wrap:wrap">
        <button class="mlg-btn mlg-btn-secondary" type="submit" name="publish_now" value="0">Save Draft</button>
        <button class="mlg-btn mlg-btn-primary" type="submit" name="publish_now" value="1">Save &amp; Publish</button>
      </div>
    </form>
  </div>

  <div class="mlg-card">
    <div class="mlg-card-head">
      <h2 class="mlg-card-title">All Entries</h2>
      <span class="mlg-badge plain slate"><?php echo count($items ?? []); ?> items</span>
    </div>

    <form class="mlg-filter-bar" method="get" action="/admin/content">
      <input class="mlg-input" type="search" name="q" value="<?php echo htmlspecialchars((string)($filters['q'] ?? ''), ENT_QUOTES, 'UTF-8'); ?>" placeholder="Search title or slug...">
      <div class="mlg-filter-pills">
        <a class="mlg-filter-pill <?php echo empty($filters['status']) && empty($filters['collection']) ? 'active' : ''; ?>" href="/admin/content">All</a>
        <a class="mlg-filter-pill <?php echo ($filters['status'] ?? '') === 'published' ? 'active' : ''; ?>" href="/admin/content?status=published">Published</a>
        <a class="mlg-filter-pill <?php echo ($filters['status'] ?? '') === 'draft' ? 'active' : ''; ?>" href="/admin/content?status=draft">Drafts</a>
        <a class="mlg-filter-pill <?php echo ($filters['collection'] ?? '') === 'page' ? 'active' : ''; ?>" href="/admin/content?collection=page">Pages</a>
        <a class="mlg-filter-pill <?php echo ($filters['collection'] ?? '') === 'post' ? 'active' : ''; ?>" href="/admin/content?collection=post">Posts</a>
      </div>
      <button class="mlg-btn mlg-btn-secondary mlg-btn-sm" type="submit">Search</button>
    </form>

    <div class="mlg-table-wrap">
      <table class="mlg-table">
        <thead><tr><th>Title</th><th>Slug</th><th>Type</th><th>Status</th><th style="text-align:right">Actions</th></tr></thead>
        <tbody>
          <?php if (empty($items)): ?>
            <tr><td colspan="5" class="mlg-empty">No matching content entries.</td></tr>
          <?php else: ?>
            <?php foreach ($items as $item): ?>
              <tr>
                <td><a class="mlg-table-primary" href="/admin/content/edit?slug=<?php echo urlencode((string)$item['slug']); ?>"><?php echo htmlspecialchars((string)$item['title'], ENT_QUOTES, 'UTF-8'); ?></a></td>
                <td><code class="inline"><?php echo htmlspecialchars((string)$item['slug'], ENT_QUOTES, 'UTF-8'); ?></code></td>
                <td><span class="mlg-badge plain slate"><?php echo htmlspecialchars((string)$item['collection'], ENT_QUOTES, 'UTF-8'); ?></span></td>
                <td>
                  <?php if (($item['status'] ?? '') === 'published'): ?>
                    <span class="mlg-badge emerald">Published</span>
                  <?php else: ?>
                    <span class="mlg-badge amber">Draft</span>
                  <?php endif; ?>
                </td>
                <td style="text-align:right">
                  <div class="mlg-row-actions">
                    <a class="mlg-btn mlg-btn-secondary mlg-btn-sm" href="/admin/content/edit?slug=<?php echo urlencode((string)$item['slug']); ?>">Edit</a>
                    <?php if (($item['status'] ?? '') !== 'published'): ?>
                      <form method="post" action="/admin/content/publish" style="display:inline">
                        <input type="hidden" name="_csrf" value="<?php echo htmlspecialchars((string)$csrf, ENT_QUOTES, 'UTF-8'); ?>">
                        <input type="hidden" name="slug" value="<?php echo htmlspecialchars((string)$item['slug'], ENT_QUOTES, 'UTF-8'); ?>">
                        <button class="mlg-btn mlg-btn-primary mlg-btn-sm" type="submit">Publish</button>
                      </form>
                    <?php else: ?>
                      <form method="post" action="/admin/content/unpublish" style="display:inline">
                        <input type="hidden" name="_csrf" value="<?php echo htmlspecialchars((string)$csrf, ENT_QUOTES, 'UTF-8'); ?>">
                        <input type="hidden" name="slug" value="<?php echo htmlspecialchars((string)$item['slug'], ENT_QUOTES, 'UTF-8'); ?>">
                        <button class="mlg-btn mlg-btn-secondary mlg-btn-sm" type="submit">Unpublish</button>
                      </form>
                    <?php endif; ?>
                    <?php if (($item['slug'] ?? '') !== 'home'): ?>
                      <form method="post" action="/admin/content/delete" style="display:inline" data-confirm="Delete this entry and all revisions?">
                        <input type="hidden" name="_csrf" value="<?php echo htmlspecialchars((string)$csrf, ENT_QUOTES, 'UTF-8'); ?>">
                        <input type="hidden" name="slug" value="<?php echo htmlspecialchars((string)$item['slug'], ENT_QUOTES, 'UTF-8'); ?>">
                        <button class="mlg-btn mlg-btn-danger mlg-btn-sm" type="submit">Delete</button>
                      </form>
                    <?php endif; ?>
                  </div>
                </td>
              </tr>
            <?php endforeach; ?>
          <?php endif; ?>
        </tbody>
      </table>
    </div>
    <?php if (!empty($nextCursor)): ?>
      <div style="display:flex;justify-content:flex-end;margin-top:16px">
        <a class="mlg-btn mlg-btn-secondary mlg-btn-sm" href="/admin/content?cursor=<?php echo urlencode((string)$nextCursor); ?><?php echo !empty($filters['collection']) ? '&collection=' . urlencode((string)$filters['collection']) : ''; ?><?php echo !empty($filters['status']) ? '&status=' . urlencode((string)$filters['status']) : ''; ?><?php echo !empty($filters['q']) ? '&q=' . urlencode((string)$filters['q']) : ''; ?>">Next Page &rarr;</a>
      </div>
    <?php endif; ?>
  </div>
  <script src="/admin-assets/slug-autofill.js" defer is:inline></script>

      </main>
    </div>
  </div>

  <!-- Quick Jump Command Palette (Ctrl+K) -->
  <div class="mlg-cmd-backdrop" id="mlg-cmd-backdrop" role="dialog" aria-modal="true" aria-label="Quick Jump">
    <div class="mlg-cmd-dialog">
      <input class="mlg-cmd-input" id="mlg-cmd-input" type="text" placeholder="Jump to page, tool, or action..." autocomplete="off">
      <div class="mlg-cmd-list" id="mlg-cmd-list">
        <a class="mlg-cmd-item" href="/admin">Dashboard <span>Overview</span></a>
        <a class="mlg-cmd-item" href="/admin/content">Content <span>Pages &amp; Posts</span></a>
        <a class="mlg-cmd-item" href="/admin/media">Media Library <span>Uploads</span></a>
        <a class="mlg-cmd-item" href="/admin/menus">Navigation <span>Menus</span></a>
        <a class="mlg-cmd-item" href="/admin/themes">Themes <span>Appearance &amp; Tokens</span></a>
        <a class="mlg-cmd-item" href="/admin/users">Users <span>Team &amp; Roles</span></a>
        <a class="mlg-cmd-item" href="/admin/agents">AI Agents <span>API Keys &amp; MCP</span></a>
        <a class="mlg-cmd-item" href="/admin/releases">Deployments <span>Releases &amp; Rollback</span></a>
        <a class="mlg-cmd-item" href="/admin/settings">Settings <span>Identity &amp; Mail</span></a>
        <a class="mlg-cmd-item" href="/admin/commerce">Commerce <span>Shop &amp; Orders</span></a>
        <a class="mlg-cmd-item" href="/admin/lms">Courses (LMS) <span>Lessons &amp; Certificates</span></a>
        <a class="mlg-cmd-item" href="/admin/billing">Billing <span>Plans, Invoices &amp; Tickets</span></a>
        <a class="mlg-cmd-item" href="/admin/streaming">Streaming <span>Video &amp; Audio</span></a>
        <a class="mlg-cmd-item" href="/sitemap.xml" target="_blank">Sitemap XML <span>SEO</span></a>
      </div>
    </div>
  </div>

  
  <script src="/assets/js/bundle.js"></script>
</body>
</html>

