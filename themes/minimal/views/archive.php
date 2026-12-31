<?php declare(strict_types=1); /** @var \Milagu\Core\Contract\ViewContext $ctx */ ?>
<h1><?= $ctx->e($ctx->page['title'] ?? 'Blog') ?></h1>
<ul class="index">
  <?php foreach ($ctx->items as $item): ?>
    <li>
      <a href="/blog/<?= $ctx->e($item['slug']) ?>"><?= $ctx->e($item['title']) ?></a>
      <span><?= $ctx->e($item['published_at'] ?? $item['updated_at'] ?? '') ?></span>
    </li>
  <?php endforeach; ?>
</ul>
