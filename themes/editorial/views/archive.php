<?php declare(strict_types=1); /** @var \Milagu\Core\Contract\ViewContext $ctx */ ?>
<section class="ed-archive-head">
  <span class="ed-eyebrow">Journal &amp; Updates</span>
  <h1><?= $ctx->e($ctx->page['title'] ?? 'Blog') ?></h1>
  <p class="ed-muted">Latest stories, release notes, and engineering guides.</p>
</section>
<div class="ed-post-list">
  <?php foreach ($ctx->items as $item): ?>
    <a class="ed-post-card" href="/blog/<?= $ctx->e($item['slug']) ?>">
      <div>
        <h2><?= $ctx->e($item['title']) ?></h2>
        <p class="ed-muted"><?= $ctx->e(gmdate('M j, Y', strtotime((string) ($item['published_at'] ?? $item['updated_at'] ?? 'now')) ?: time())) ?></p>
      </div>
      <span class="ed-arrow" aria-hidden="true">&rarr;</span>
    </a>
  <?php endforeach; ?>
</div>
