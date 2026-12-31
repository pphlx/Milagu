<?php declare(strict_types=1); /** @var \Milagu\Core\Contract\ViewContext $ctx */ /** @var string $contentHtml */ ?>
<!doctype html>
<html lang="en">
<head>
  <meta charset="utf-8">
  <meta name="viewport" content="width=device-width,initial-scale=1">
  <title><?= $ctx->e($ctx->page['title'] ?? $ctx->site['name']) ?> · <?= $ctx->e($ctx->site['name']) ?></title>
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
  <div class="mn-glow" aria-hidden="true"></div>
  <header class="mn-header">
    <div class="mn-header-inner">
      <a class="mn-logo" href="<?= $ctx->e($ctx->routes['home']) ?>">
        <span class="mn-prompt">&gt;_</span>
        <span><?= $ctx->e($ctx->site['name']) ?></span>
      </a>
      <nav class="mn-nav">
        <?php foreach ($ctx->menu('header') as $item): ?>
          <a href="<?= $ctx->safeUrl($item['url']) ?>"><?= $ctx->e($item['label']) ?></a>
        <?php endforeach; ?>
        <form class="mn-search" action="/search" method="get" role="search">
          <input type="search" name="q" placeholder="Search…" aria-label="Search site">
        </form>
      </nav>
    </div>
  </header>
  <main class="mn-main"><?= $contentHtml ?></main>
  <footer class="mn-footer">
    <div class="mn-footer-inner">
      <span class="mn-muted"><?= $ctx->e($ctx->site['name']) ?></span>
      <div class="mn-footer-meta">
        <span class="mn-pill">Minimal Theme</span>
        <span class="mn-muted">Built on Milagu</span>
      </div>
    </div>
  </footer>
</body>
</html>
