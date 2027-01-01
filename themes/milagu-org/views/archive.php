<?php declare(strict_types=1); /** @var \Milagu\Core\Contract\ViewContext $ctx */ ?>
<section class="mg-doc-wrap" style="max-width:920px">
  <span class="mg-eyebrow">Engineering Blog</span>
  <h1 style="margin-top:14px">Updates, architecture &amp; release notes</h1>
  <p class="mg-lead">How we design and run Milagu as a clean, scalable PHP application platform.</p>

  <div class="mg-archive-list">
    <?php foreach ($ctx->items as $item): ?>
      <a class="mg-archive-card" href="/blog/<?= $ctx->e($item['slug'] ?? '') ?>">
        <?php if (!empty($item['published_at'])): ?>
          <span class="mg-meta" style="display:block;margin-bottom:4px"><?= $ctx->e(substr((string) $item['published_at'], 0, 10)) ?></span>
        <?php endif; ?>
        <h2><?= $ctx->e($item['title'] ?? '') ?></h2>
        <?php if (!empty($item['excerpt'])): ?>
          <p><?= $ctx->e($item['excerpt']) ?></p>
        <?php endif; ?>
      </a>
    <?php endforeach; ?>
    <?php if (empty($ctx->items)): ?>
      <p style="color:var(--mg-ink-muted)">No published articles yet.</p>
    <?php endif; ?>
  </div>
</section>
