<?php declare(strict_types=1); /** @var \Milagu\Core\Contract\ViewContext $ctx */ /** @var string $blocksHtml */ ?>
<article class="mg-doc-wrap">
  <a class="mg-back" href="<?= $ctx->e($ctx->routes['blog'] ?? '/blog') ?>">&larr; Back to Engineering Blog</a>
  <h1><?= $ctx->e($ctx->page['title'] ?? '') ?></h1>
  <?php if (!empty($ctx->page['published_at'])): ?>
    <div class="mg-meta">Published <?= $ctx->e(substr((string) $ctx->page['published_at'], 0, 10)) ?></div>
  <?php endif; ?>
  <?= $blocksHtml ?>
  <div class="mg-prose"><?= (string) ($ctx->page['html'] ?? '') ?></div>
</article>
