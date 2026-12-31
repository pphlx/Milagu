<?php declare(strict_types=1); /** @var \Milagu\Core\Contract\ViewContext $ctx */ /** @var string $contentHtml */ ?>
<!doctype html>
<html lang="en">
<head>
  <meta charset="utf-8">
  <meta name="viewport" content="width=device-width,initial-scale=1">
  <title><?= $ctx->e($ctx->page['title'] ?? $ctx->site['name']) ?> — <?= $ctx->e($ctx->site['name']) ?></title>
  <link rel="icon" type="image/svg+xml" href="/favicon.svg" data-active-icon="/favicon.svg" data-inactive-icon="/favicon-inactive.svg">
  <script src="/favicon-sync.js" defer></script>
  <?php if (!empty($ctx->page['meta_description'])): ?>
    <meta name="description" content="<?= $ctx->e($ctx->page['meta_description']) ?>">
  <?php elseif (!empty($ctx->site['tagline'])): ?>
    <meta name="description" content="<?= $ctx->e($ctx->site['tagline']) ?>">
  <?php endif; ?>
  <style>:root{--accent:<?= $ctx->e($ctx->token('accentColor')) ?>;--bg:<?= $ctx->e($ctx->token('surfaceColor')) ?>;--ink:<?= $ctx->e($ctx->token('inkColor')) ?>}</style>
  <?php foreach ($ctx->assets['css'] as $href): ?>
    <link rel="stylesheet" href="<?= $ctx->e($href) ?>">
  <?php endforeach; ?>
</head>
<body>
  <header class="ed-header">
    <div class="ed-header-inner">
      <a class="ed-brand" href="<?= $ctx->e($ctx->routes['home']) ?>">
        <span class="ed-mark" aria-hidden="true">
          <svg width="24" height="24" viewBox="0 0 24 24" fill="none">
            <rect width="24" height="24" rx="7" fill="var(--accent)"/>
            <circle cx="12" cy="12" r="4.2" fill="#fff" fill-opacity="0.25"/>
            <circle cx="12" cy="12" r="2.7" fill="#fff"/>
          </svg>
        </span>
        <span><?= $ctx->e($ctx->site['name']) ?></span>
      </a>
      <nav class="ed-nav">
        <?php foreach ($ctx->menu('header') as $item): ?>
          <a href="<?= $ctx->safeUrl($item['url']) ?>"><?= $ctx->e($item['label']) ?></a>
        <?php endforeach; ?>
        <form class="ed-search" action="/search" method="get" role="search">
          <input type="search" name="q" placeholder="Search…" aria-label="Search site">
        </form>
      </nav>
    </div>
  </header>
  <main class="ed-main"><?= $contentHtml ?></main>
  <footer class="ed-footer">
    <div class="ed-footer-inner">
      <div class="ed-footer-brand">
        <strong><?= $ctx->e($ctx->site['name']) ?></strong>
        <span class="ed-muted"><?= $ctx->e($ctx->site['tagline'] ?? '') ?></span>
      </div>
      <div class="ed-footer-meta">
        <span class="ed-pill">Editorial Theme</span>
        <span class="ed-muted">Powered by Milagu</span>
      </div>
    </div>
  </footer>
</body>
</html>
