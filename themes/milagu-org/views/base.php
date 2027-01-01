<?php declare(strict_types=1); /** @var \Milagu\Core\Contract\ViewContext $ctx */ /** @var string $contentHtml */ ?>
<!doctype html>
<html lang="en">
<head>
  <meta charset="utf-8">
  <meta name="viewport" content="width=device-width,initial-scale=1">
  <?php
  $seoTitle = trim((string) ($ctx->page['title'] ?? $ctx->site['name'] ?? 'Milagu'));
  $seoDesc = trim((string) ($ctx->page['meta_description'] ?? ''));
  if ($seoDesc === '') {
      $seoDesc = trim((string) ($ctx->page['excerpt'] ?? ''));
  }
  if ($seoDesc === '') {
      $seoDesc = trim((string) ($ctx->site['tagline'] ?? ''));
  }
  if ($seoDesc === '') {
      $seoDesc = 'Milagu is a modular PHP web application platform for CMS, Commerce, LMS, Billing, and Video Streaming with zero Node.js runtime.';
  }
  $seoCanonical = trim((string) ($ctx->page['canonical_url'] ?? ''));
  $seoIsPost = ($ctx->page['collection'] ?? '') === 'post';
  ?>
  <title><?= $ctx->e($seoTitle) ?> · <?= $ctx->e($ctx->site['name']) ?></title>
  <meta name="description" content="<?= $ctx->e($seoDesc) ?>">
  <meta name="robots" content="index, follow">
  <?php if ($seoCanonical !== ''): ?>
    <link rel="canonical" href="<?= $ctx->safeUrl($seoCanonical) ?>">
    <meta property="og:url" content="<?= $ctx->safeUrl($seoCanonical) ?>">
  <?php endif; ?>
  <meta property="og:type" content="<?= $seoIsPost ? 'article' : 'website' ?>">
  <meta property="og:site_name" content="<?= $ctx->e($ctx->site['name']) ?>">
  <meta property="og:title" content="<?= $ctx->e($seoTitle) ?>">
  <meta property="og:description" content="<?= $ctx->e($seoDesc) ?>">
  <meta name="twitter:card" content="summary_large_image">
  <meta name="twitter:title" content="<?= $ctx->e($seoTitle) ?>">
  <meta name="twitter:description" content="<?= $ctx->e($seoDesc) ?>">
  <link rel="icon" type="image/svg+xml" href="/favicon.svg" data-active-icon="/favicon.svg" data-inactive-icon="/favicon-inactive.svg">
  <script src="/favicon-sync.js" defer></script>
  <style>:root{--mg-accent:<?= $ctx->e($ctx->token('accentColor')) ?>;--mg-highlight:<?= $ctx->e($ctx->token('highlightColor')) ?>;--mg-bg:<?= $ctx->e($ctx->token('surfaceColor')) ?>;--mg-ink:<?= $ctx->e($ctx->token('inkColor')) ?>}</style>
  <?php foreach ($ctx->assets['css'] ?? [] as $href): ?>
    <link rel="stylesheet" href="<?= $ctx->e($href) ?>">
  <?php endforeach; ?>
  <?php foreach ($ctx->assets['js'] ?? [] as $src): ?>
    <script src="<?= $ctx->e($src) ?>" defer></script>
  <?php endforeach; ?>
</head>
<body>
  <div class="mg-topbar">
    Milagu <?= $ctx->e($ctx->site['version'] ?? '1.0.0') ?> is live — Module Contract v1 &amp; Theme Contract v1.1 are now shipping. <a href="/docs">Read the docs &rarr;</a>
  </div>

  <header class="mg-header">
    <div class="mg-header-inner">
      <a class="mg-brand" href="<?= $ctx->e($ctx->routes['home'] ?? '/') ?>">
        <span class="mg-mark" aria-hidden="true"><span class="mg-mark-dot"></span></span>
        <span><?= $ctx->e($ctx->site['name']) ?></span>
      </a>

      <nav class="mg-nav" data-mg-nav aria-label="Primary navigation">
        <?php foreach ($ctx->menu('header') as $item): ?>
          <a href="<?= $ctx->safeUrl($item['url']) ?>"><?= $ctx->e($item['label']) ?></a>
        <?php endforeach; ?>
        <form class="mg-search" action="/search" method="get" role="search">
          <input type="search" name="q" placeholder="Search docs &amp; blog…" aria-label="Search site">
        </form>
      </nav>

      <div class="mg-nav-actions">
        <?php if (!str_contains(strtolower((string) ($ctx->site['url'] ?? '')), 'try.milagu.org')): ?>
          <a class="mg-btn mg-btn-secondary mg-btn-sm mg-nav-cta" href="https://try.milagu.org/" target="_blank" rel="noopener noreferrer">Try Live</a>
        <?php endif; ?>
        <a class="mg-btn mg-btn-primary mg-btn-sm mg-nav-cta" href="/docs">Get Milagu</a>
        <button class="mg-menu-toggle" type="button" data-mg-menu-toggle aria-expanded="false" aria-label="Toggle navigation">Menu</button>
      </div>
    </div>
  </header>

  <main><?= $contentHtml ?></main>

  <?php if (empty($ctx->page['hideFooter'])): ?>
  <footer class="mg-footer">
    <div class="mg-container">
      <div class="mg-footer-grid">
        <div>
          <a class="mg-brand" href="<?= $ctx->e($ctx->routes['home'] ?? '/') ?>">
            <span class="mg-mark" aria-hidden="true"><span class="mg-mark-dot"></span></span>
            <span><?= $ctx->e($ctx->site['name']) ?></span>
          </a>
          <p style="margin:14px 0 0;font-size:14px;color:var(--mg-ink-soft);max-width:300px">
            The modular PHP application platform for CMS, Commerce, LMS, Billing, and Video Streaming — zero Node.js runtime in production.
          </p>
        </div>

        <div>
          <h4>Platform</h4>
          <ul>
            <?php if (!str_contains(strtolower((string) ($ctx->site['url'] ?? '')), 'try.milagu.org')): ?>
              <li><a href="https://try.milagu.org/" target="_blank" rel="noopener noreferrer">Try Live Sandbox</a></li>
            <?php endif; ?>
            <li><a href="/#categories">Modules &amp; Categories</a></li>
            <li><a href="/#agents">Two-Tier Agents</a></li>
            <li><a href="/#isolation">3-Layer DB Isolation</a></li>
            <li><a href="/themes">Themes (Contract v1.1)</a></li>
          </ul>
        </div>

        <div>
          <h4>Developers</h4>
          <ul>
            <li><a href="/docs">Documentation</a></li>
            <li><a href="/security">Security Architecture</a></li>
            <li><a href="/blog">Engineering Blog</a></li>
            <li><a href="/.well-known/milagu-mcp.json">MCP Descriptor</a></li>
          </ul>
        </div>

        <div>
          <h4>Community</h4>
          <ul>
            <li><a href="https://github.com/pphlx/Milagu" target="_blank" rel="noopener noreferrer">GitHub</a></li>
            <li><a href="https://github.com/pphlx/Milagu/releases" target="_blank" rel="noopener noreferrer">Releases</a></li>
            <li><a href="https://github.com/pphlx/Milagu/issues" target="_blank" rel="noopener noreferrer">Issues</a></li>
            <?php foreach ($ctx->menu('footer') as $item): ?>
              <li><a href="<?= $ctx->safeUrl($item['url']) ?>"><?= $ctx->e($item['label']) ?></a></li>
            <?php endforeach; ?>
          </ul>
        </div>
      </div>

      <div class="mg-footer-bottom">
        <span>&copy; <?= gmdate('Y') ?> <?= $ctx->e($ctx->site['name']) ?> · Powered by <a href="https://pphlx.org" target="_blank" rel="noopener noreferrer">PPHLX</a></span>
        <span>Theme: Milagu v1.0.0 · Managed Core</span>
      </div>
    </div>
  </footer>
  <?php endif; ?>
</body>
</html>
