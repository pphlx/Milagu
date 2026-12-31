<?php declare(strict_types=1); /** @var \Milagu\Core\Contract\ViewContext $ctx */ /** @var string $contentHtml */ ?>
<!doctype html>
<html lang="en">
<head>
  <meta charset="utf-8">
  <meta name="viewport" content="width=device-width,initial-scale=1">
  <title><?= $ctx->e($ctx->page['title'] ?? $ctx->site['name']) ?> · <?= $ctx->e($ctx->site['name']) ?></title>
  <style>:root{--accent:<?= $ctx->e($ctx->token('accentColor')) ?>;--bg:<?= $ctx->e($ctx->token('surfaceColor')) ?>;--ink:<?= $ctx->e($ctx->token('inkColor')) ?>}</style>
  <?php foreach ($ctx->assets['css'] as $href): ?>
    <link rel="stylesheet" href="<?= $ctx->e($href) ?>">
  <?php endforeach; ?>
</head>
<body>
  <header class="bar">
    <a class="logo" href="<?= $ctx->e($ctx->routes['home']) ?>">&gt;_ <?= $ctx->e($ctx->site['name']) ?></a>
    <nav>
      <?php foreach ($ctx->menu('header') as $item): ?>
        <a href="<?= $ctx->e($item['url']) ?>"><?= $ctx->e($item['label']) ?></a>
      <?php endforeach; ?>
    </nav>
  </header>
  <main class="wrap"><?= $contentHtml ?></main>
  <footer class="foot">
    <span>Theme: Minimal</span>
    <span>Built on Milagu</span>
  </footer>
</body>
</html>
