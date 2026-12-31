<?php declare(strict_types=1); /** @var \Milagu\Core\Contract\ViewContext $ctx */ ?>
<h1><?= $ctx->e($ctx->page['title'] ?? 'Blog') ?></h1>
<div class="post-list">
  <?php foreach ($ctx->items as $item): ?>
    <article class="post-card">
      <h2><a href="/blog/<?= $ctx->e($item['slug']) ?>"><?= $ctx->e($item['title']) ?></a></h2>
      <p class="muted"><?= $ctx->e($item['published_at'] ?? $item['updated_at'] ?? '') ?></p>
    </article>
  <?php endforeach; ?>
</div>
