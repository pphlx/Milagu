<?php declare(strict_types=1); /** @var \Milagu\Core\Contract\ViewContext $ctx */ ?>
<section class="mn-archive-head">
  <span class="mn-chip">Changelog &amp; Notes</span>
  <h1><?= $ctx->e($ctx->page['title'] ?? 'Blog') ?></h1>
</section>
<ul class="mn-index">
  <?php foreach ($ctx->items as $item): ?>
    <li>
      <a href="/blog/<?= $ctx->e($item['slug']) ?>">
        <span class="mn-index-title"><?= $ctx->e($item['title']) ?></span>
        <span class="mn-index-meta"><?= $ctx->e(gmdate('Y-m-d', strtotime((string) ($item['published_at'] ?? $item['updated_at'] ?? 'now')) ?: time())) ?> &rarr;</span>
      </a>
    </li>
  <?php endforeach; ?>
</ul>
